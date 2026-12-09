<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for all product variant inventory mutations.
 * Guarantees row-level locking, non-negative stock invariants, and immutable StockMovement audit entries.
 */
class InventoryService
{
    /**
     * Deduct stock for an order item on an already-locked variant inside a DB transaction.
     */
    public function deductForOrder(ProductVariant $lockedVariant, int $quantity, Order $order): ?StockMovement
    {
        if ($quantity < 1) {
            throw new DomainException('Deduction quantity must be at least 1.');
        }

        if (! $lockedVariant->track_inventory) {
            return null;
        }

        $before = $lockedVariant->stock_on_hand;
        if ($before < $quantity) {
            throw new DomainException("Insufficient stock for {$lockedVariant->sku}.");
        }

        $after = $before - $quantity;
        $lockedVariant->update(['stock_on_hand' => $after]);

        return StockMovement::query()->create([
            'product_variant_id' => $lockedVariant->id,
            'type' => StockMovementType::OrderPlaced,
            'quantity_delta' => -$quantity,
            'stock_before' => $before,
            'stock_after' => $after,
            'reference_type' => Order::class,
            'reference_id' => $order->id,
            'reason' => "Pesanan #{$order->code}",
            'user_id' => $order->user_id,
            'created_at' => now(),
        ]);
    }

    /**
     * Restore stock for a cancelled or expired order item on an already-locked variant inside a DB transaction.
     */
    public function restoreForOrder(
        ProductVariant $lockedVariant,
        int $quantity,
        Order $order,
        StockMovementType $type = StockMovementType::OrderCancelled,
        ?string $reason = null,
        ?User $actor = null,
    ): ?StockMovement {
        if ($quantity < 1 || ! $lockedVariant->track_inventory) {
            return null;
        }

        $totalDeducted = (int) abs((int) StockMovement::query()
            ->where('product_variant_id', $lockedVariant->id)
            ->where('reference_type', Order::class)
            ->where('reference_id', $order->id)
            ->where('type', StockMovementType::OrderPlaced)
            ->sum('quantity_delta'));

        $alreadyRestored = (int) StockMovement::query()
            ->where('product_variant_id', $lockedVariant->id)
            ->where('reference_type', Order::class)
            ->where('reference_id', $order->id)
            ->whereIn('type', [StockMovementType::OrderCancelled, StockMovementType::OrderExpired])
            ->sum('quantity_delta');

        if ($totalDeducted > 0) {
            $remainingRestorable = max(0, $totalDeducted - $alreadyRestored);
            if ($remainingRestorable === 0) {
                return null;
            }

            $effectiveQuantity = min($quantity, $remainingRestorable);
        } elseif ($alreadyRestored > 0) {
            return null;
        } else {
            $effectiveQuantity = $quantity;
        }

        $before = $lockedVariant->stock_on_hand;
        $after = $before + $effectiveQuantity;
        $lockedVariant->update(['stock_on_hand' => $after]);

        return StockMovement::query()->create([
            'product_variant_id' => $lockedVariant->id,
            'type' => $type,
            'quantity_delta' => $effectiveQuantity,
            'stock_before' => $before,
            'stock_after' => $after,
            'reference_type' => Order::class,
            'reference_id' => $order->id,
            'reason' => $reason ?: "Pembatalan pesanan #{$order->code}",
            'user_id' => $this->resolveActorId($actor),
            'created_at' => now(),
        ]);
    }

    /**
     * Apply a signed delta (+N restock / -N shrinkage) atomically with row lock and audit log.
     */
    public function adjust(
        ProductVariant $variant,
        int $delta,
        StockMovementType $type = StockMovementType::Adjustment,
        string $reason = 'Penyesuaian stok',
        ?User $actor = null,
    ): ?StockMovement {
        if ($delta === 0) {
            return null;
        }

        return DB::transaction(function () use ($variant, $delta, $type, $reason, $actor): StockMovement {
            /** @var ProductVariant $locked */
            $locked = ProductVariant::query()
                ->whereKey($variant->id)
                ->lockForUpdate()
                ->firstOrFail();

            $before = $locked->stock_on_hand;
            $after = $before + $delta;

            if ($after < 0) {
                throw new DomainException("Stok untuk SKU {$locked->sku} tidak mencukupi (saat ini {$before}, pengurangan ".abs($delta).').');
            }

            $locked->update(['stock_on_hand' => $after]);

            return StockMovement::query()->create([
                'product_variant_id' => $locked->id,
                'type' => $type,
                'quantity_delta' => $delta,
                'stock_before' => $before,
                'stock_after' => $after,
                'reason' => $reason,
                'user_id' => $this->resolveActorId($actor),
                'created_at' => now(),
            ]);
        });
    }

    /**
     * Set absolute stock count (stock opname / manual override) atomically and log the computed delta.
     */
    public function setStock(
        ProductVariant $variant,
        int $targetStock,
        string $reason = 'Stock opname',
        ?User $actor = null,
        StockMovementType $type = StockMovementType::Adjustment,
    ): ?StockMovement {
        $safeTarget = max(0, $targetStock);

        return DB::transaction(function () use ($variant, $safeTarget, $reason, $actor, $type): ?StockMovement {
            /** @var ProductVariant $locked */
            $locked = ProductVariant::query()
                ->whereKey($variant->id)
                ->lockForUpdate()
                ->firstOrFail();

            $before = $locked->stock_on_hand;
            $delta = $safeTarget - $before;

            if ($delta === 0) {
                return null;
            }

            $locked->update(['stock_on_hand' => $safeTarget]);

            return StockMovement::query()->create([
                'product_variant_id' => $locked->id,
                'type' => $type,
                'quantity_delta' => $delta,
                'stock_before' => $before,
                'stock_after' => $safeTarget,
                'reason' => $reason,
                'user_id' => $this->resolveActorId($actor),
                'created_at' => now(),
            ]);
        });
    }

    /**
     * Record initial opening stock when a new variant is created.
     */
    public function recordInitial(ProductVariant $variant, int $initialStock, ?User $actor = null): ?StockMovement
    {
        if ($initialStock <= 0 || ! $variant->track_inventory) {
            return null;
        }

        return StockMovement::query()->create([
            'product_variant_id' => $variant->id,
            'type' => StockMovementType::Initial,
            'quantity_delta' => $initialStock,
            'stock_before' => 0,
            'stock_after' => $initialStock,
            'reason' => 'Stok awal produk',
            'user_id' => $this->resolveActorId($actor),
            'created_at' => now(),
        ]);
    }

    private function resolveActorId(?User $actor): ?int
    {
        if ($actor !== null) {
            return $actor->id;
        }

        $id = Auth::id();

        return is_int($id) ? $id : (is_numeric($id) ? (int) $id : null);
    }
}
