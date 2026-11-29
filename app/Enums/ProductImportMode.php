<?php

namespace App\Enums;

enum ProductImportMode: string
{
    case Upsert = 'upsert';
    case CreateOnly = 'create_only';
    case UpdateOnly = 'update_only';

    public function label(): string
    {
        return match ($this) {
            self::Upsert => 'Buat Baru & Perbarui (Upsert)',
            self::CreateOnly => 'Hanya Tambah Produk/Varian Baru',
            self::UpdateOnly => 'Hanya Perbarui Produk/Varian Existing',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Upsert => 'Produk/SKU baru dibuat, yang sudah ada diperbarui tanpa menghapus varian lain.',
            self::CreateOnly => 'Menolak baris yang product_slug atau variant_sku-nya sudah terdaftar.',
            self::UpdateOnly => 'Aman untuk mass update harga, nama, atau status tanpa risiko membuat duplikat.',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
