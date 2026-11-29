<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Initial = 'initial';
    case OrderPlaced = 'order_placed';
    case OrderCancelled = 'order_cancelled';
    case OrderExpired = 'order_expired';
    case Restock = 'restock';
    case Adjustment = 'adjustment';
    case Return = 'return';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Stok Awal',
            self::OrderPlaced => 'Pesanan Masuk',
            self::OrderCancelled => 'Pesanan Dibatalkan',
            self::OrderExpired => 'Pesanan Kedaluwarsa',
            self::Restock => 'Restock Gudang',
            self::Adjustment => 'Penyesuaian / Opname',
            self::Return => 'Retur Pelanggan',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Initial => 'gray',
            self::OrderPlaced => 'danger',
            self::OrderCancelled, self::OrderExpired => 'warning',
            self::Restock, self::Return => 'success',
            self::Adjustment => 'info',
        };
    }
}
