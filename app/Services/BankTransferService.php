<?php

namespace App\Services;

use App\Enums\OrderState;
use App\Events\OrderPaid;
use App\Events\PaymentReceiptUploaded;
use App\Models\Order;
use App\Models\User;
use App\Support\MediaHelper;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class BankTransferService
{
    private const int MAX_RECEIPT_UPLOADS_PER_ORDER = 3;

    /** @var array<string, string> */
    private const array ALLOWED_RECEIPT_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public function __construct(
        private readonly OrderTransitionService $transitionService,
    ) {}

    /**
     * Store customer bank transfer receipt and transition order to PaymentSubmitted atomically.
     */
    public function uploadReceipt(Order $order, UploadedFile $file, ?string $disk = null, ?User $actor = null): Order
    {
        if (! $order->state->canUploadReceipt()) {
            throw new DomainException("Payment receipt cannot be uploaded when order state is {$order->state->value}.");
        }

        if ($order->isPaymentExpired(graceMinutes: Order::PAYMENT_GRACE_MINUTES)) {
            throw new DomainException(
                $order->locale === 'en'
                    ? 'Payment deadline has passed. Please place a new order.'
                    : 'Batas waktu pembayaran telah berakhir. Silakan buat pesanan baru.',
            );
        }

        $mime = strtolower((string) $file->getMimeType());
        $extension = self::ALLOWED_RECEIPT_MIMES[$mime] ?? null;

        if ($extension === null) {
            throw new DomainException(
                $order->locale === 'en'
                    ? 'Invalid payment receipt file format.'
                    : 'Format file bukti pembayaran tidak diizinkan.',
            );
        }

        $targetDisk = $disk ?? MediaHelper::receiptDisk();
        $filename = "{$order->code}-".now()->format('YmdHis').'-'.Str::lower(Str::random(12)).".{$extension}";
        $storedPath = $file->storeAs('payment-receipts', $filename, $targetDisk);

        if ($storedPath === false) {
            throw new DomainException('Failed to store payment receipt.');
        }

        $previousReceiptPath = null;
        $previousReceiptDisk = null;

        try {
            /** @var Order $freshOrder */
            $freshOrder = DB::transaction(function () use (
                $order,
                $storedPath,
                $targetDisk,
                $actor,
                &$previousReceiptPath,
                &$previousReceiptDisk,
            ): Order {
                /** @var Order $lockedOrder */
                $lockedOrder = Order::query()
                    ->whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $lockedOrder->state->canUploadReceipt()) {
                    throw new DomainException("Payment receipt cannot be uploaded when order state is {$lockedOrder->state->value}.");
                }

                if ($lockedOrder->isPaymentExpired(graceMinutes: Order::PAYMENT_GRACE_MINUTES)) {
                    throw new DomainException(
                        $lockedOrder->locale === 'en'
                            ? 'Payment deadline has passed. Please place a new order.'
                            : 'Batas waktu pembayaran telah berakhir. Silakan buat pesanan baru.',
                    );
                }

                $receiptUploadCount = $lockedOrder->statusHistories()
                    ->where('to_state', OrderState::PaymentSubmitted->value)
                    ->where('actor_type', 'customer')
                    ->count();

                if ($receiptUploadCount >= self::MAX_RECEIPT_UPLOADS_PER_ORDER) {
                    throw new DomainException(
                        $lockedOrder->locale === 'en'
                            ? 'Maximum payment proof upload limit (3 attempts) for this order has been reached. Please contact support for assistance.'
                            : 'Batas maksimal unggah bukti transfer (3 kali) untuk pesanan ini telah tercapai. Hubungi admin jika membutuhkan bantuan.',
                    );
                }

                $previousState = $lockedOrder->state;
                $previousReceiptPath = $lockedOrder->payment_receipt_path;
                $previousReceiptDisk = $lockedOrder->payment_receipt_disk;

                $lockedOrder->update([
                    'state' => OrderState::PaymentSubmitted,
                    'payment_receipt_path' => $storedPath,
                    'payment_receipt_disk' => $targetDisk,
                    'payment_receipt_uploaded_at' => now(),
                    'payment_rejection_reason' => null,
                ]);

                $this->transitionService->recordHistory(
                    order: $lockedOrder,
                    fromState: $previousState,
                    toState: OrderState::PaymentSubmitted,
                    actor: $actor,
                    actorType: 'customer',
                    note: 'Pelanggan mengunggah bukti transfer',
                );

                return $lockedOrder->refresh();
            });
        } catch (Throwable $e) {
            Storage::disk($targetDisk)->delete($storedPath);

            throw $e;
        }

        // Delete previous receipt only after DB transaction commits safely
        if (
            $previousReceiptPath !== null
            && $previousReceiptPath !== ''
            && $previousReceiptDisk !== null
            && $previousReceiptPath !== $storedPath
        ) {
            Storage::disk($previousReceiptDisk)->delete($previousReceiptPath);
        }

        PaymentReceiptUploaded::dispatch($freshOrder);

        return $freshOrder;
    }

    /**
     * Admin verifies the bank transfer and marks order as Paid atomically.
     */
    public function verifyPayment(Order $order, ?User $actor = null, ?string $note = null): Order
    {
        /** @var Order $freshOrder */
        $freshOrder = DB::transaction(function () use ($order, $actor, $note): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedOrder->state->canVerifyPayment() || ! $lockedOrder->state->canTransitionTo(OrderState::Paid)) {
                throw new DomainException("Order cannot be verified in state {$lockedOrder->state->value}.");
            }

            if ($lockedOrder->state === OrderState::AwaitingPayment
                && $lockedOrder->isPaymentExpired(graceMinutes: Order::PAYMENT_GRACE_MINUTES)) {
                throw new DomainException('Batas waktu pembayaran telah berakhir. Perpanjang batas bayar sebelum memverifikasi pesanan ini.');
            }

            $previousState = $lockedOrder->state;

            $lockedOrder->update([
                'state' => OrderState::Paid,
                'paid_at' => now(),
                'payment_rejection_reason' => null,
            ]);

            $this->transitionService->recordHistory(
                order: $lockedOrder,
                fromState: $previousState,
                toState: OrderState::Paid,
                actor: $actor,
                actorType: 'admin',
                note: $note !== null && trim($note) !== '' ? trim($note) : 'Pembayaran transfer bank diverifikasi lunas',
            );

            return $lockedOrder->refresh();
        });

        OrderPaid::dispatch($freshOrder);

        return $freshOrder;
    }
}
