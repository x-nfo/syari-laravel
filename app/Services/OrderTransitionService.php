<?php

namespace App\Services;

use App\Enums\OrderState;
use App\Events\OrderDelivered;
use App\Events\OrderRefunded;
use App\Events\OrderShipped;
use App\Events\PaymentReceiptRejected;
use App\Models\Concerns\Auditable;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\AuditRegistry;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class OrderTransitionService
{
    /**
     * Record an immutable order status history row.
     *
     * @param  array<string, mixed>|null  $metadata
     */
    public function recordHistory(
        Order $order,
        ?OrderState $fromState,
        OrderState $toState,
        ?User $actor = null,
        string $actorType = 'system',
        ?string $note = null,
        ?array $metadata = null,
    ): OrderStatusHistory {
        $history = OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'from_state' => $fromState,
            'to_state' => $toState,
            'actor_id' => $actor?->id,
            'actor_type' => $actorType,
            'note' => $note,
            'metadata' => $metadata,
            'created_at' => now(),
        ]);

        $this->recordAuditActivity($order, $fromState, $toState, $actor, $actorType, $note);

        return $history;
    }

    /**
     * Mirror an order state transition into the central audit log.
     *
     * Lifecycle events (created/updated) are already captured by the
     * {@see Auditable} trait, so only explicit
     * status transitions are written here.
     */
    protected function recordAuditActivity(
        Order $order,
        ?OrderState $fromState,
        OrderState $toState,
        ?User $actor,
        string $actorType,
        ?string $note,
    ): void {
        if ($fromState === $toState) {
            return;
        }

        $fromLabel = $fromState?->label() ?? 'Baru';

        activity(AuditRegistry::ORDER_LOG)
            ->performedOn($order)
            ->causedBy($actor)
            ->event($toState->value)
            ->withProperties([
                'actor_type' => $actorType,
                'from_state' => $fromState?->value,
                'to_state' => $toState->value,
                'note' => $note,
            ])
            ->log("Status pesanan {$order->code}: {$fromLabel} → {$toState->label()}");
    }

    /**
     * Default grace extension (in hours) granted when an uploaded receipt is rejected.
     */
    public static function defaultRejectionExtensionHours(): int
    {
        $configured = max(1, SiteSetting::current()->payment_expiry_hours ?: 24);

        return min(24, max(6, $configured));
    }

    /**
     * Reject an uploaded bank-transfer receipt and return order to AwaitingPayment so the customer can re-upload.
     * Automatically extends payment_expires_at so the order cannot be immediately auto-expired after admin review.
     */
    public function rejectPaymentReceipt(
        Order $order,
        string $reason,
        ?User $actor = null,
        ?int $extensionHours = null,
    ): Order {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new DomainException('Alasan penolakan bukti transfer wajib diisi.');
        }

        $resolvedExtensionHours = $extensionHours !== null && $extensionHours >= 1
            ? min(168, $extensionHours)
            : self::defaultRejectionExtensionHours();

        $oldReceiptPath = null;
        $oldReceiptDisk = null;

        /** @var Order $updated */
        $updated = DB::transaction(function () use ($order, $trimmedReason, $actor, $resolvedExtensionHours, &$oldReceiptPath, &$oldReceiptDisk): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedOrder->state->canRejectReceipt() || ! $lockedOrder->state->canTransitionTo(OrderState::AwaitingPayment)) {
                throw new DomainException("Payment receipt cannot be rejected in state: {$lockedOrder->state->value}");
            }

            $previousState = $lockedOrder->state;
            $previousExpiresAt = $lockedOrder->payment_expires_at;
            $oldReceiptPath = $lockedOrder->payment_receipt_path;
            $oldReceiptDisk = $lockedOrder->payment_receipt_disk;

            $candidateDeadline = CarbonImmutable::now()->addHours($resolvedExtensionHours);
            $newDeadline = $previousExpiresAt !== null && $previousExpiresAt->greaterThan($candidateDeadline)
                ? $previousExpiresAt
                : $candidateDeadline;

            $lockedOrder->update([
                'state' => OrderState::AwaitingPayment,
                'payment_receipt_path' => null,
                'payment_receipt_uploaded_at' => null,
                'payment_rejection_reason' => $trimmedReason,
                'payment_expires_at' => $newDeadline,
                'payment_reminder_sent_at' => null,
            ]);

            $formattedDeadline = $newDeadline->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB';

            $this->recordHistory(
                order: $lockedOrder,
                fromState: $previousState,
                toState: OrderState::AwaitingPayment,
                actor: $actor,
                actorType: 'admin',
                note: "Bukti transfer ditolak: {$trimmedReason} (batas unggah ulang diperpanjang s.d. {$formattedDeadline})",
                metadata: [
                    'previous_payment_expires_at' => $previousExpiresAt?->toIso8601String(),
                    'new_payment_expires_at' => $newDeadline->toIso8601String(),
                    'extension_hours' => $resolvedExtensionHours,
                ],
            );

            return $lockedOrder->refresh();
        });

        if ($oldReceiptPath !== null && $oldReceiptPath !== '' && $oldReceiptDisk !== null) {
            Storage::disk($oldReceiptDisk)->delete($oldReceiptPath);
        }

        PaymentReceiptRejected::dispatch($updated, $trimmedReason);

        return $updated;
    }

    /**
     * Extend payment_expires_at for an AwaitingPayment order and record an immutable audit trail entry.
     */
    public function extendPaymentDeadline(
        Order $order,
        int $additionalHours,
        ?User $actor = null,
        ?string $note = null,
    ): Order {
        if ($additionalHours < 1 || $additionalHours > 168) {
            throw new DomainException('Perpanjangan batas waktu pembayaran harus antara 1 hingga 168 jam.');
        }

        return DB::transaction(function () use ($order, $additionalHours, $actor, $note): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedOrder->canExtendPaymentDeadline()) {
                throw new DomainException("Payment deadline cannot be extended in state: {$lockedOrder->state->value}");
            }

            $now = CarbonImmutable::now();
            $previousDeadline = $lockedOrder->effectivePaymentExpiresAt();
            $base = $previousDeadline !== null && $previousDeadline->greaterThan($now)
                ? $previousDeadline
                : $now;
            $newDeadline = $base->addHours($additionalHours);

            $lockedOrder->update([
                'payment_expires_at' => $newDeadline,
                'payment_reminder_sent_at' => null,
            ]);

            $formattedDeadline = $newDeadline->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB';
            $defaultNote = "Batas waktu pembayaran diperpanjang +{$additionalHours} jam (s.d. {$formattedDeadline})";
            $trimmedNote = $note !== null && trim($note) !== ''
                ? trim($note)." — s.d. {$formattedDeadline}"
                : $defaultNote;

            $this->recordHistory(
                order: $lockedOrder,
                fromState: OrderState::AwaitingPayment,
                toState: OrderState::AwaitingPayment,
                actor: $actor,
                actorType: 'admin',
                note: $trimmedNote,
                metadata: [
                    'previous_payment_expires_at' => $previousDeadline?->toIso8601String(),
                    'new_payment_expires_at' => $newDeadline->toIso8601String(),
                    'extended_hours' => $additionalHours,
                ],
            );

            return $lockedOrder->refresh();
        });
    }

    /**
     * Move a verified Paid order into Processing (packing/fulfillment).
     */
    public function markProcessing(Order $order, ?User $actor = null, ?string $note = null): Order
    {
        return DB::transaction(function () use ($order, $actor, $note): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedOrder->state->canStartProcessing() || ! $lockedOrder->state->canTransitionTo(OrderState::Processing)) {
                throw new DomainException("Order cannot transition to processing from state: {$lockedOrder->state->value}");
            }

            $previousState = $lockedOrder->state;

            $lockedOrder->update([
                'state' => OrderState::Processing,
                'processing_at' => now(),
            ]);

            $this->recordHistory(
                order: $lockedOrder,
                fromState: $previousState,
                toState: OrderState::Processing,
                actor: $actor,
                actorType: 'admin',
                note: $note !== null && trim($note) !== '' ? trim($note) : 'Pesanan mulai diproses / dikemas',
            );

            return $lockedOrder->refresh();
        });
    }

    /**
     * Mark a Processing order as Shipped with a required tracking number.
     */
    public function markShipped(
        Order $order,
        string $trackingNumber,
        ?string $courier = null,
        ?string $service = null,
        ?User $actor = null,
        ?string $note = null,
    ): Order {
        $trimmedTracking = trim($trackingNumber);
        if ($trimmedTracking === '') {
            throw new DomainException('Nomor resi pengiriman wajib diisi.');
        }

        /** @var Order $shipped */
        $shipped = DB::transaction(function () use ($order, $trimmedTracking, $courier, $service, $actor, $note): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedOrder->state->canShip() || ! $lockedOrder->state->canTransitionTo(OrderState::Shipped)) {
                throw new DomainException("Order cannot transition to shipped from state: {$lockedOrder->state->value}");
            }

            $previousState = $lockedOrder->state;
            $resolvedCourier = $courier !== null && trim($courier) !== '' ? trim($courier) : $lockedOrder->shipping_courier;
            $resolvedService = $service !== null && trim($service) !== '' ? trim($service) : $lockedOrder->shipping_service;

            $lockedOrder->update([
                'state' => OrderState::Shipped,
                'shipping_tracking_number' => $trimmedTracking,
                'shipping_courier' => $resolvedCourier,
                'shipping_service' => $resolvedService,
                'shipped_at' => now(),
            ]);

            $this->recordHistory(
                order: $lockedOrder,
                fromState: $previousState,
                toState: OrderState::Shipped,
                actor: $actor,
                actorType: 'admin',
                note: $note !== null && trim($note) !== '' ? trim($note) : "Pesanan dikirim dengan resi {$trimmedTracking}",
                metadata: [
                    'tracking_number' => $trimmedTracking,
                    'courier' => $resolvedCourier,
                    'service' => $resolvedService,
                ],
            );

            return $lockedOrder->refresh();
        });

        OrderShipped::dispatch($shipped);

        return $shipped;
    }

    /**
     * Mark a Shipped order as Delivered (confirmed by admin or owning customer).
     */
    public function markDelivered(
        Order $order,
        ?User $actor = null,
        ?string $sessionId = null,
        bool $byAdmin = false,
        ?string $note = null,
    ): Order {
        /** @var Order $delivered */
        $delivered = DB::transaction(function () use ($order, $actor, $sessionId, $byAdmin, $note): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $byAdmin && ! $lockedOrder->isOwnedBy($actor, $sessionId)) {
                throw new DomainException('Not authorized to confirm delivery for this order.');
            }

            if (! $lockedOrder->state->canMarkDelivered() || ! $lockedOrder->state->canTransitionTo(OrderState::Delivered)) {
                throw new DomainException("Order cannot transition to delivered from state: {$lockedOrder->state->value}");
            }

            $previousState = $lockedOrder->state;

            $lockedOrder->update([
                'state' => OrderState::Delivered,
                'delivered_at' => now(),
            ]);

            $defaultNote = $byAdmin
                ? 'Pesanan ditandai selesai oleh admin'
                : 'Pesanan dikonfirmasi diterima oleh pelanggan';

            $this->recordHistory(
                order: $lockedOrder,
                fromState: $previousState,
                toState: OrderState::Delivered,
                actor: $actor,
                actorType: $byAdmin ? 'admin' : 'customer',
                note: $note !== null && trim($note) !== '' ? trim($note) : $defaultNote,
            );

            return $lockedOrder->refresh();
        });

        OrderDelivered::dispatch($delivered);

        return $delivered;
    }

    /**
     * Mark a previously paid Cancelled order as Refunded after bank refund is settled.
     */
    public function markRefunded(Order $order, ?User $actor = null, ?string $note = null): Order
    {
        /** @var Order $refunded */
        $refunded = DB::transaction(function () use ($order, $actor, $note): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedOrder->canBeRefunded() || ! $lockedOrder->state->canTransitionTo(OrderState::Refunded)) {
                throw new DomainException("Order cannot be marked refunded in state: {$lockedOrder->state->value}");
            }

            $previousState = $lockedOrder->state;

            $lockedOrder->update([
                'state' => OrderState::Refunded,
                'refunded_at' => now(),
            ]);

            $this->recordHistory(
                order: $lockedOrder,
                fromState: $previousState,
                toState: OrderState::Refunded,
                actor: $actor,
                actorType: 'admin',
                note: $note !== null && trim($note) !== '' ? trim($note) : 'Dana pesanan telah dikembalikan ke pelanggan',
            );

            return $lockedOrder->refresh();
        });

        OrderRefunded::dispatch($refunded);

        return $refunded;
    }
}
