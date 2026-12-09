<?php

namespace App\Services;

use App\Enums\OrderState;
use App\Enums\StockMovementType;
use App\Events\OrderCancelled;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\User;
use Closure;
use DomainException;
use Illuminate\Support\Facades\DB;

class CancelOrderAction
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly OrderTransitionService $transitionService,
    ) {}

    /**
     * Cancel an order initiated by a customer, admin, or scheduled expiry job.
     * - Locks the Order row inside a transaction first to prevent double-cancellation / double-restock race conditions.
     * - Enforces finite-state machine rules (blocks shipped/delivered/already-cancelled/refunded orders).
     * - Locks variants in deterministic ID order to avoid deadlocks and restores tracked inventory via InventoryService.
     *
     * @param  (Closure(Order): void)|null  $lockedGuard
     */
    public function execute(
        Order $order,
        ?User $actor = null,
        ?string $sessionId = null,
        string $reason = 'Cancelled by customer',
        bool $byAdmin = false,
        StockMovementType $movementType = StockMovementType::OrderCancelled,
        ?Closure $lockedGuard = null,
    ): Order {
        $trimmedReason = trim($reason) !== '' ? trim($reason) : 'Cancelled by customer';

        $cancelled = DB::transaction(function () use ($order, $actor, $sessionId, $trimmedReason, $byAdmin, $movementType, $lockedGuard): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedGuard !== null) {
                $lockedGuard($lockedOrder);
            }

            if (! $byAdmin) {
                if (! $lockedOrder->isOwnedBy($actor, $sessionId)) {
                    throw new DomainException('Not authorized to cancel this order.');
                }

                if (! $lockedOrder->state->canBeCancelledByCustomer()) {
                    throw new DomainException("Order cannot be cancelled in state: {$lockedOrder->state->value}");
                }
            } elseif (! $lockedOrder->state->canBeCancelledByAdmin()) {
                throw new DomainException("Order cannot be cancelled in state: {$lockedOrder->state->value}");
            }

            if (! $lockedOrder->state->canTransitionTo(OrderState::Cancelled)) {
                throw new DomainException("Order cannot be cancelled in state: {$lockedOrder->state->value}");
            }

            $previousState = $lockedOrder->state;
            $lockedOrder->load('items', 'appliedPromotions');

            $variantIds = $lockedOrder->items
                ->pluck('product_variant_id')
                ->filter()
                ->unique()
                ->sort()
                ->values()
                ->all();

            $lockedVariants = $variantIds !== []
                ? ProductVariant::query()
                    ->whereIn('id', $variantIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id')
                : collect();

            foreach ($lockedOrder->items as $item) {
                if ($item->product_variant_id === null) {
                    continue;
                }

                $variant = $lockedVariants->get($item->product_variant_id);
                if ($variant instanceof ProductVariant) {
                    $this->inventoryService->restoreForOrder(
                        lockedVariant: $variant,
                        quantity: $item->quantity,
                        order: $lockedOrder,
                        type: $movementType,
                        reason: $trimmedReason,
                        actor: $actor,
                    );
                }
            }

            $promoIdsToRestore = $lockedOrder->appliedPromotions
                ->pluck('promotion_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            if ($promoIdsToRestore === [] && $lockedOrder->promotion_id !== null) {
                $promoIdsToRestore = [$lockedOrder->promotion_id];
            }

            if ($promoIdsToRestore !== []) {
                $lockedPromotions = Promotion::query()
                    ->whereIn('id', $promoIdsToRestore)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($lockedPromotions as $lockedPromotion) {
                    if ($lockedPromotion->usage_count > 0) {
                        $lockedPromotion->decrement('usage_count');
                    }
                }
            }

            DB::table('promotion_usages')->where('order_id', $lockedOrder->id)->delete();

            $lockedOrder->update([
                'state' => OrderState::Cancelled,
                'cancelled_at' => now(),
                'cancel_reason' => $trimmedReason,
            ]);

            $actorType = $movementType === StockMovementType::OrderExpired
                ? 'system'
                : ($byAdmin ? 'admin' : 'customer');

            $this->transitionService->recordHistory(
                order: $lockedOrder,
                fromState: $previousState,
                toState: OrderState::Cancelled,
                actor: $actor,
                actorType: $actorType,
                note: $trimmedReason,
                metadata: $lockedOrder->paid_at !== null ? ['needs_refund' => true] : null,
            );

            return $lockedOrder->refresh();
        });

        OrderCancelled::dispatch($cancelled);

        return $cancelled;
    }
}
