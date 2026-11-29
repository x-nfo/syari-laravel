<?php

namespace App\Enums;

enum ProductImportStockPolicy: string
{
    case IgnoreExisting = 'ignore_existing';
    case OverwriteWithAudit = 'overwrite_with_audit';
    case AddDelta = 'add_delta';

    public function label(): string
    {
        return match ($this) {
            self::IgnoreExisting => 'Jangan Timpa Stok Varian Existing (Aman)',
            self::OverwriteWithAudit => 'Timpa Stok Varian Existing (Catat Opname)',
            self::AddDelta => 'Tambahkan ke Stok Existing (Restock)',
        };
    }

    public function requiresInventoryAdjustPermission(): bool
    {
        return $this !== self::IgnoreExisting;
    }

    /**
     * @return array<string, string>
     */
    public static function options(bool $canAdjustInventory): array
    {
        $options = [
            self::IgnoreExisting->value => self::IgnoreExisting->label(),
        ];

        if ($canAdjustInventory) {
            $options[self::OverwriteWithAudit->value] = self::OverwriteWithAudit->label();
            $options[self::AddDelta->value] = self::AddDelta->label();
        }

        return $options;
    }
}
