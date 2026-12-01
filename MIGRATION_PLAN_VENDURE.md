# Rencana Migrasi Data Vendure → Karima Laravel

Dokumen ini adalah hasil **audit langsung** terhadap dump production
`Agents/Database/2026-11-29T00_00_00.423Z.sql` (PostgreSQL custom format v1.16, dibuat oleh
PostgreSQL 18.6) dan implementasi ETL-nya di `app/Services/VendureMigrationService.php`.

---

## 1. Profil Data Sumber (hasil restore & hitung)

| Tabel Vendure                     |    Baris | Catatan untuk migrasi                                                                                      |
| :-------------------------------- | -------: | :--------------------------------------------------------------------------------------------------------- |
| `product`                         |       21 | 16 aktif, 5 soft-deleted                                                                                   |
| `product_variant`                 |      305 | 265 aktif, 40 soft-deleted; SKU sumber duplikat/kosong → **SKU dibuat ulang** dari slug produk + kode opsi |
| `product_variant_price`           |      305 | harga minor-unit (Rupiah × 100)                                                                            |
| `stock_level`                     |      305 | 1 baris per varian (belum dijumlah multi-lokasi)                                                           |
| `product_translation`             |       42 | **21 baris `en` berisi, 21 baris `id` KOSONG**                                                             |
| `product_variant_translation`     |      305 | hanya `en`                                                                                                 |
| `product_option_group` / `option` | 40 / 155 | warna (`#hex`), ukuran (`s/m/l/xl`)                                                                        |
| `product_asset`                   |       74 | galeri produk                                                                                              |
| `collection`                      |        8 | termasuk `__root_collection__` (harus dibuang)                                                             |
| `collection_translation`          |       15 | hanya `en`                                                                                                 |
| `collection_product_variants_*`   |      739 | pivot varian → produk per koleksi                                                                          |
| `facet` / `facet_value`           |   8 / 36 | 4 facet promo internal (dipakai plugin, bukan katalog)                                                     |
| `asset`                           |       99 | path R2 (`source/…`, `preview/…`)                                                                          |
| `customer`                        |       96 | **46 aktif, 50 soft-deleted**                                                                              |
| `user` / `authentication_method`  |  46 / 46 | hash bcrypt `$2b$12$` (Node/bcryptjs)                                                                      |
| `address`                         |       64 | 49 milik customer soft-deleted                                                                             |
| `order`                           |      152 | **26 bukan draft**, 126 `AddingItems` (keranjang)                                                          |
| `order_line`                      |      158 | 131 baris milik draft cart                                                                                 |
| `payment` / `fulfillment`         |  13 / 17 | status bayar & kirim                                                                                       |
| `promotion`                       |       23 | plugin promo; **di-skip** (tidak dimigrasi ke `promotions`)                                                |
| `article`                         |        1 | `abaya-pavilion`                                                                                           |
| `page`                            |        0 | kosong                                                                                                     |
| `hero_banner` / `popup_banner`    |    1 / 2 | `hero_banner` memakai kolom `videoUrl`, `imageUrl` kosong                                                  |
| `promo_banner`                    |        0 | kosong                                                                                                     |
| `featured_collection`             |        4 |                                                                                                            |
| `product_review`                  |        0 | kosong                                                                                                     |
| `wishlist_item`                   |        3 | 2 milik customer soft-deleted                                                                              |
| `newsletter_subscription`         |        0 | kosong                                                                                                     |
| `site_settings`                   |        1 | `underConstruction = false`                                                                                |

Nilai uang: `order.subTotalWithTax` = `89900000` untuk pesanan ~Rp 899.000 → **dibagi 100**.

---

## 2. Pemetaan Tabel

| Vendure                                         | Laravel (Karima)                                                                   |
| :---------------------------------------------- | :--------------------------------------------------------------------------------- |
| `asset`                                         | `assets` (`vendure_id`, `source_path`, `preview_path`, `disk=r2`)                  |
| `product` + `product_translation`               | `products` (`name`/`description` JSON id+en, soft-delete dipetakan)                |
| `product_variant` + `_price` + `stock_level`    | `product_variants` (`price`, `stock_on_hand`, `track_inventory`)                   |
| `product_variant_translation`                   | `product_variants.name` (JSON)                                                     |
| `product_option_group` / `product_option`       | `option_groups` / `option_values` (+ `color_hex` dari kode `#hex`)                 |
| `product_variant_options_product_option`        | `option_value_product_variant`                                                     |
| `product_asset`                                 | `product_assets` (`sort_order` dari `position`)                                    |
| `collection` + `_translation`                   | `collections` (+ `parent_id` dari `parentId`)                                      |
| `collection_product_variants_product_variant`   | `collection_product`                                                               |
| `facet` / `facet_value` (+ pivot product)       | `facets` / `facet_values` / `facet_value_product`                                  |
| `customer` + `user` + `authentication_method`   | `users` (hash `$2b$`→`$2y$`, `has_password`, `vendure_customer_id`)                |
| `address`                                       | `addresses`                                                                        |
| `order` (state ≠ AddingItems)                   | `orders` + `order_items` (state → `OrderState`, timestamp lifecycle)               |
| `order` (state = AddingItems)                   | `carts` + `cart_items` (keranjang draft 14 hari terakhir)                          |
| `promotion`                                     | **Tidak dimigrasi** (promosi plugin lama di-skip; didefinisikan ulang di Filament) |
| `article` / `page`                              | `articles` / `pages`                                                               |
| `hero_banner` / `promo_banner` / `popup_banner` | tabel banner senama                                                                |
| `featured_collection`                           | `featured_collections`                                                             |
| `product_review`                                | `product_reviews`                                                                  |
| `wishlist_item`                                 | `wishlist_items`                                                                   |
| `newsletter_subscription`                       | `newsletter_subscriptions`                                                         |
| `site_settings`                                 | `site_settings`                                                                    |

---

## 3. Keputusan Normalisasi (masalah nyata di dump & cara menanganinya)

Implementasi ETL memperbaiki hal-hal berikut yang membuat migrasi naif gagal:

1. **Nama kosong di locale `id`.** Semua `product_translation`/`product_variant_translation`/
   `collection_translation` versi `id` kosong. Storefront memakai locale `id` lebih dulu →
   ETL menyalin nilai `en` ke **kedua** locale agar tidak tampil blank.
2. **Slug duplikat.** Produk `id=17` & `id=19` sama-sama `najma-abaya`. ETL memberi suffix
   `-2` dan mencatat di log.
3. **SKU duplikat / kosong.** `hwa-llc-l` (varian 131 & 133), `hwa-dncct-m` (136 & 137),
   dan 10 SKU kosong. ETL **membuat ulang seluruh SKU** mengikuti format Karima
   `{SLUG-PRODUK}-{KODE-OPSI}` (mis. `HAWA-LILAC-L`). Kode opsi berupa hex warna diubah
   memakai nama warna yang terbaca (mis. `#a688a4` → `LILAC`). Jika ada tabrakan,
   suffix `-2`, `-3` dipakai. Semua 305 varian kini unik tanpa `-DUP`/`SKU-LEGACY`.
4. **Soft-deleted rows.** Customer/varian/produk yang `deletedAt` terisi tetap dimigrasi
   dengan `deleted_at` diisi, **kecuali customer** — customer soft-deleted dilewati
   (tidak boleh memiliki order/address/wishlist). Varian soft-deleted tetap ada agar
   `order_items` historis punya FK valid.
5. **Order draft vs order nyata.** 126 baris `AddingItems` bukan pesanan; dimigrasi ke
   `carts`/`cart_items` (hanya yang `updatedAt` ≤ 14 hari) agar tidak mengotori laporan omzet.
6. **Timestamp lifecycle.** `paid_at`/`shipped_at`/`delivered_at`/`cancelled_at` diisi
   berdasarkan state (`PaymentSettled`→paid, `Delivered`→delivered, `Cancelled`→cancelled).
7. **`orderPlacedAt` null pada 13 order.** Fallback ke `createdAt`.
8. **Root collection.** `__root_collection__` dibuang.
9. **Hash password.** Prefix `$2a$`/`$2b$` (bcryptjs) dinormalisasi ke `$2y$`; prefix lain
   dibiarkan. Password user lama **tetap bisa login** tanpa reset.
10. **Hero banner hanya punya video.** `imageUrl` kosong; nilai apa adanya disimpan.
    **Catatan perbaikan lanjutan:** hero banner harus mendukung **video dan image**
    sekaligus (tambahkan field/asset video + fallback gambar di komponen storefront).
11. **Promosi.** Seluruh `promotion` plugin Vendure **di-skip** dan akan didefinisikan
    ulang manual di Filament.

---

## 4. Perintah & Alur Eksekusi

### 4.1 Persiapan

```bash
# 1. Restore dump ke PostgreSQL sementara (butuh pg_restore versi >= 18)
createdb -h 127.0.0.1 -U <user> vendure_legacy
pg_restore -h 127.0.0.1 -U <user> -d vendure_legacy --no-owner --no-privileges \
  "Agents/Database/2026-11-29T00_00_00.423Z.sql"
# Catatan: error `unrecognized configuration parameter "transaction_timeout"`
# aman diabaikan bila server masih PostgreSQL 16/17.

# 2. Isi koneksi sumber di .env (read-only)
VENDURE_DB_HOST=127.0.0.1
VENDURE_DB_PORT=5432
VENDURE_DB_DATABASE=vendure_legacy
VENDURE_DB_USERNAME=postgres
VENDURE_DB_PASSWORD=...
```

### 4.2 Migrasi

```bash
php artisan migrate --force                       # schema Laravel
php artisan karima:migrate-vendure --dry-run      # uji, rollback otomatis
php artisan karima:migrate-vendure                # eksekusi (idempotent)
php artisan karima:verify-migration               # parity 100%
```

Opsi: `--connection=` (default `vendure_legacy`), `--no-minor-units` (jika harga sudah Rupiah
utuh), `--no-transaction` (untuk target SQLite).

Migrasi **idempotent**: setiap entitas memakai `vendure_id` sebagai kunci `updateOrCreate`,
`order_items` hanya dibuat bila belum ada, jadi aman dijalankan ulang untuk sinkronisasi akhir
sebelum cutover.

### 4.3 Alternatif Seeder

Jika ingin menjadikan data production sebagai _seed_ environment baru, gunakan connection
`vendure_legacy` yang menunjuk ke hasil restore dump lalu jalankan:

```bash
php artisan db:seed --class="Database\\Seeders\\LegacyVendureSeeder"
# atau langsung
php artisan karima:migrate-vendure
```

Seeder hanyalah pembungkus tipis `VendureMigrationService`, sehingga **tidak** menduplikasi
logika ETL dan tetap idempotent. Untuk data uji lokal (bukan production) gunakan factory /
`DatabaseSeeder` yang sudah ada.

---

## 5. Verifikasi

`karima:verify-migration` membandingkan jumlah baris sumber vs target **dengan aturan yang
sama** dengan ETL (mengabaikan customer soft-deleted, root collection, dan address
duplikat) plus parity total omzet IDR. Target yang harus tercapai pada dump ini:

```
assets 99 · collections 7 · facet_values 36 · products 21 · variants 305
customers 46 · addresses 7 · articles 1 · pages 0 · reviews 0 · newsletter 0
orders 26 · orders_revenue_idr 20.759.900
```

Uji otomatis: `tests/Feature/Migration/VendureMigrationTest.php` dan
`tests/Feature/Console/VendureMigrationServiceTest.php` (fixture Vendure + skenario
regenerasi SKU/soft-delete/cart/idempotensi).

Smoke test staging setelah migrasi:

- [ ] Login storefront dengan akun customer lama (hash `$2b$` terbukti jalan).
- [ ] Cek 3 produk unggulan: nama/deskripsi tampil di `id` & `en`, galeri + varian warna/ukuran.
- [ ] Buka halaman koleksi (`/abaya`, `/abaya-denim`, …) → produk muncul.
- [ ] Cek admin: daftar order 26 pesanan dengan status & bukti transfer benar.
- [ ] Cek total omzet dashboard = Rp 20.759.900.

---

## 6. Tindak Lanjut Manual (setelah migrasi)

| Item                     | Tindakan                                                                                                                                                          |
| :----------------------- | :---------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| SKU otomatis             | SKU dibuat ulang (`SLUG-KODE-OPSI`). Tinjau varian dengan kombinasi opsi yang tidak lazim (mis. varian 131 yang opsi ukurannya tidak cocok dengan nama SKU lama). |
| 50 customer soft-deleted | Tidak dimigrasi. Data order historis tetap utuh karena customer-nya aktif.                                                                                        |
| Facet promo internal     | 4 facet (`promo-*`) tidak dipakai storefront; boleh dibiarkan atau dibersihkan.                                                                                   |
| `imageUrl` hero kosong   | **Perbaikan lanjutan:** hero banner harus mendukung video _dan_ image (field video asset + fallback gambar), bukan hanya salah satu.                              |
| Bukti transfer           | File `source/…` sudah tersedia di bucket R2 production (dikonfirmasi).                                                                                            |
| Promosi                  | 23 promosi plugin **tidak dimigrasi**; definisikan ulang aturan diskon di Filament.                                                                               |
| Admin user               | Disetujui: buat/verifikasi akun admin sesuai `DEPLOYMENT_AND_CUTOVER.md` §2 langkah 5.                                                                            |

---

## 7. Rollback

- **Staging:** `php artisan migrate:fresh` lalu jalankan ulang ETL.
- **Production:** ETL berjalan dalam satu transaksi (`migrateAtomically`) — kegagalan
  otomatis rollback. Untuk rollback penuh setelah sukses, restore snapshot PostgreSQL
  target yang dibuat tepat sebelum cutover.
- Sistem lama (Vendure) tetap read-only hingga smoke test production selesai, sehingga
  cutover bisa dibatalkan dengan mengarahkan traffic kembali.
