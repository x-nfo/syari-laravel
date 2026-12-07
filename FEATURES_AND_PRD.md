# Karima Syari — Product Requirements Document (PRD) & Spesifikasi Fitur

Dokumen ini adalah **sumber kebenaran produk** untuk aplikasi Karima Syari di `/home/sandi/projects/karima-laravel`. Seluruh pernyataan fitur diturunkan dari kode pada commit yang tercantum. Fitur yang belum lengkap diberi label `[WIP / Partial]`. Tidak ada fitur yang dicatat sebagai "sudah ada" tanpa bukti implementasi.

Dokumen pendamping: `FEATURES_AND_ERD.md` (detail ERD & riwayat arsitektur), `DEPLOYMENT_AND_CUTOVER.md` (runbook produksi), `VERIFICATION_HARNESS.md` (gerbang verifikasi), `MIGRATION_PLAN_VENDURE.md` (ETL Vendure).

---

## 1. Document Metadata & Changelog

### 1.1 Metadata

| Atribut | Nilai |
| :--- | :--- |
| Nama dokumen | Karima Syari — PRD & Feature Specification |
| Versi | 1.0 |
| Tanggal | 2026-12-06 |
| Status | Living document |
| Basis kode | `9d4cbf1` (HEAD saat audit) |
| Lingkup | Monolith Laravel: storefront, admin panel, worker, scheduler |
| Pemilik | Product & Engineering |
| Bahasa produk | Indonesia (`id`) & Inggris (`en`) |
| Zona waktu operasional | `Asia/Jakarta` (WIB) |

### 1.2 Changelog

| Versi | Tanggal | Perubahan |
| :--- | :--- | :--- |
| 1.0 | 2026-12-06 | Audit ulang menyeluruh terhadap kode. Menambahkan RBAC 7 role, pemisahan realm staf/pelanggan, ledger stok, pajak, stacking promosi, siklus pembayaran (expiry/reminder/grace), import-export katalog, media library guard, content builder, laporan penjualan, notifikasi WhatsApp, dan hardening keamanan. Menggantikan narasi fitur pada `FEATURES_AND_ERD.md`; ERD lama tetap dipakai sebagai lampiran. |

### 1.3 Legenda status

| Label | Arti |
| :--- | :--- |
| **Implemented** | Perilaku lengkap ada di kode dan route/panel aktif. |
| **[WIP / Partial]** | Sebagian alur ada, tetapi satu atau lebih bagian belum tersambung. |
| **Out of scope** | Tidak diimplementasikan dan tidak diklaim. |

---

## 2. Product Overview & Scope

### 2.1 Ringkasan produk

Karima Syari adalah toko busana syari D2C berbasis Laravel yang menjual katalog bervarian (warna, ukuran), menerima **transfer bank manual**, dan mengelola operasi lewat panel Filament. Storefront berbahasa ganda (`/id`, `/en`), sedangkan panel admin memakai RBAC staf.

Model bisnis yang tercermin di kode:

1. Pelanggan memilih varian, mengisi keranjang, memilih ongkir RajaOngkir, lalu checkout sebagai tamu atau member.
2. Checkout mengunci stok, menghitung promosi berlapis dan pajak, lalu membuat pesanan `awaiting_payment` dengan tenggat bayar per pesanan.
3. Pelanggan mengunggah bukti transfer; admin memverifikasi atau menolak; pesanan berjalan sampai `delivered` atau `cancelled` → `refunded`.
4. Staf mengelola katalog, stok, konten, promosi, pelanggan, dan laporan sesuai izin masing-masing.

### 2.2 Aktor

| Aktor | Realm autentikasi | Ringkasan hak |
| :--- | :--- | :--- |
| Pengunjung (guest) | Tanpa login | Melihat katalog, keranjang, checkout tamu, kirim kontak/newsletter |
| Pelanggan (`customer`) | Guard `customer` | Akun, riwayat pesanan, alamat, wishlist, ulasan terverifikasi |
| Staf (`web`) | Guard `web` | Panel `/admin` sesuai role & permission |
| Sistem | Scheduler/queue | Expiry pesanan, reminder, sinkron promosi, cleanup, job katalog |

### 2.3 In-Scope (Implemented)

| Modul | Status | Ringkasan |
| :--- | :--- | :--- |
| Storefront i18n & SEO | Implemented | Routing `/{lang}`, redirect 301 legacy, sitemap XML, meta default, OG image |
| Katalog & koleksi | Implemented | Produk/varian, facet filter, color swatch, size guide, pencarian |
| Keranjang | Implemented | Guest/member, merge saat login, validasi stok, kupon, ongkir |
| Pengiriman | Implemented | RajaOngkir Komerce v1, 9 kurir, cache, kalkulasi berat |
| Promosi | Implemented | 5 tipe, kupon, flash sale, stacking 3 bucket, limit per pelanggan |
| Pajak | Implemented | PPN inklusif/eksklusif, snapshot per pesanan |
| Checkout & pembayaran | Implemented | Transfer bank, idempotency, expiry, grace, bukti transfer privat |
| Siklus pesanan | Implemented | FSM 8 status, histori status, auto-expire, reminder, refund |
| Inventori | Implemented | Ledger mutasi stok, restock, opname, low stock |
| Import/export katalog | Implemented | CSV/XLSX background job, mode & kebijakan stok, error report |
| Media library | Implemented | Aset terpusat, preview, alt text, guard referensi, cleanup orphan |
| CMS & homepage | Implemented | Artikel (content builder), halaman, hero/promo/popup banner |
| Ulasan & engagement | Implemented | Ulasan terverifikasi, moderasi, wishlist, newsletter, kontak |
| RBAC & audit | Implemented | 7 role sistem, 87 permission, activity log |
| Laporan & dashboard | Implemented | KPI omzet, tren, top produk, export CSV |
| Notifikasi | Implemented | Email transaksional, notifikasi database Filament, WhatsApp admin |
| Scheduler & worker | Implemented | 7 tugas terjadwal, queue database + cron |

### 2.4 Out-of-Scope

| Area | Keterangan |
| :--- | :--- |
| Payment gateway otomatis | Hanya transfer bank manual; tidak ada Midtrans/Xendit/VA otomatis |
| Label & pickup kurir | Tidak ada integrasi label/resi otomatis; resi diinput manual |
| Multi-gudang | Stok tunggal per varian (`stock_on_hand`) |
| Multi-mata uang | Hanya IDR |
| Sinkron marketplace | Tidak ada integrasi Shopee/Tokopedia; hanya tautan URL |
| Loyalty/poin | Tidak ada |
| RMA/retur terstruktur | Hanya pembatalan & refund administratif, tanpa alur retur barang |
| Aplikasi mobile/POS | Tidak ada |
| SSR produksi | Inertia CSR; SSR tidak dipakai di cPanel |
| Double opt-in newsletter | `[WIP / Partial]`: langganan tersimpan, verifikasi email belum dikirim |

---

## 3. User Roles & Permissions

### 3.1 Pemisahan realm autentikasi

| Aspek | Pelanggan | Staf |
| :--- | :--- | :--- |
| Guard default | `customer` | `web` |
| Provider | `App\Models\Customer` | `App\Models\Staff` |
| Tabel fisik | `users` (shared) | `users` (shared) |
| Global scope | `role = customer` | `role = admin` |
| Password broker | `customers` | `staff` |
| RBAC Spatie | Tidak dipakai | Dipakai (`guard_name = web`) |
| Panel Filament | Ditolak | Diizinkan bila punya `panel.access` |

Aturan tambahan:

- Akun legacy dengan `role = admin` **tanpa** role Spatie diperlakukan sebagai Super Admin (kompatibilitas).
- Login panel memakai rate limit **5 percobaan/menit**; akun staf dengan 2FA aktif diarahkan ke tantangan 2FA sebelum sesi panel dibuat.
- `SuperAdmin` bersifat `isProtected()`: tidak boleh dihapus dari pengelolaan role.
- Permission default per role disinkronkan oleh `RbacService`; role kustom dapat dibuat lewat `RoleResource` dengan checklist permission.

### 3.2 Role sistem

| Role | Label | Fokus operasional |
| :--- | :--- | :--- |
| `super_admin` | Super Admin | Akses penuh, RBAC, pengguna, Horizon, audit |
| `store_manager` | Store Manager | Operasional toko menyeluruh tanpa ubah RBAC |
| `order_fulfillment` | Operasional & Pengiriman | Proses, kirim, selesai, lihat stok |
| `finance` | Keuangan | Verifikasi/tolak bukti, batal, refund, laporan |
| `catalog_inventory` | Katalog & Gudang | Produk, varian, koleksi, swatch, size guide, stok |
| `content_marketing` | Konten & Marketing | Promosi, artikel, halaman, banner, newsletter, media |
| `customer_support` | Layanan Pelanggan | Pantau pesanan/katalog/stok, moderasi ulasan, pelanggan |

### 3.3 Matriks permission (default)

Legenda kolom: **SA** Super Admin, **SM** Store Manager, **OF** Order Fulfillment, **FN** Finance, **CI** Catalog & Inventory, **CM** Content Marketing, **CS** Customer Support.

| Permission                                                  |  SA |     SM     |  OF |  FN |  CI |  CM |     CS     |
| :---------------------------------------------------------- | :-: | :--------: | :-: | :-: | :-: | :-: | :--------: |
| **Panel & Monitoring**                                      |     |            |     |     |     |     |            |
| Akses Panel Admin (`panel.access`)                          |  ✓  |     ✓      |  ✓  |  ✓  |  ✓  |  ✓  |     ✓      |
| Lihat Omzet di Dashboard (`dashboard.view_revenue`)         |  ✓  |     ✓      |  —  |  ✓  |  —  |  —  |     —      |
| Lihat Ringkasan Operasional (`dashboard.view_operations`)   |  ✓  |     ✓      |  ✓  |  ✓  |  ✓  |  —  |     ✓      |
| Akses Horizon (`horizon.view`)                              |  ✓  |     —      |  —  |  —  |  —  |  —  |     —      |
| Lihat Audit Log (`activity_log.view`)                       |  ✓  |     ✓      |  —  |  —  |  —  |  —  |     —      |
| **Pesanan**                                                 |     |            |     |     |     |     |            |
| Lihat Pesanan (`orders.view`)                               |  ✓  |     ✓      |  ✓  |  ✓  |  —  |  —  |     ✓      |
| Ubah Detail Pesanan (`orders.update`)                       |  ✓  |     ✓      |  ✓  |  —  |  —  |  —  |     —      |
| Verifikasi Pembayaran (`orders.verify_payment`)             |  ✓  |     ✓      |  —  |  ✓  |  —  |  —  |     —      |
| Tolak Bukti Transfer (`orders.reject_receipt`)              |  ✓  |     ✓      |  —  |  ✓  |  —  |  —  |     —      |
| Proses Pesanan (`orders.process`)                           |  ✓  |     ✓      |  ✓  |  —  |  —  |  —  |     —      |
| Kirim & Input Resi (`orders.ship`)                          |  ✓  |     ✓      |  ✓  |  —  |  —  |  —  |     —      |
| Tandai Selesai (`orders.deliver`)                           |  ✓  |     ✓      |  ✓  |  —  |  —  |  —  |     —      |
| Batalkan Pesanan (`orders.cancel`)                          |  ✓  |     ✓      |  —  |  ✓  |  —  |  —  |     —      |
| Refund (`orders.refund`)                                    |  ✓  |     ✓      |  —  |  ✓  |  —  |  —  |     —      |
| Export Pesanan (`orders.export`)                            |  ✓  |     ✓      |  ✓  |  ✓  |  —  |  —  |     —      |
| **Promosi & Kupon**                                         |     |            |     |     |     |     |            |
| Lihat (`promotions.view`)                                   |  ✓  |     ✓      |  —  |  ✓  |  —  |  ✓  |     —      |
| Buat (`promotions.create`)                                  |  ✓  |     ✓      |  —  |  —  |  —  |  ✓  |     —      |
| Ubah (`promotions.update`)                                  |  ✓  |     ✓      |  —  |  —  |  —  |  ✓  |     —      |
| Hapus (`promotions.delete`)                                 |  ✓  |     ✓      |  —  |  —  |  —  |  ✓  |     —      |
| **Katalog**                                                 |     |            |     |     |     |     |            |
| Lihat Produk (`products.view`)                              |  ✓  |     ✓      |  ✓  |  —  |  ✓  |  —  |     ✓      |
| Tambah/Ubah/Hapus Produk (`products.*`)                     |  ✓  |     ✓      |  —  |  —  |  ✓  |  —  |     —      |
| Export/Import Produk (`products.export`, `products.import`) |  ✓  |     ✓      |  —  |  —  |  ✓  |  —  |     —      |
| Koleksi (`collections.*`)                                   |  ✓  |     ✓      |  —  |  —  |  ✓  |  —  |     —      |
| Color Swatch (`color_swatches.*`)                           |  ✓  |     ✓      |  —  |  —  |  ✓  |  —  |     —      |
| Size Guide (`size_guides.*`)                                |  ✓  |     ✓      |  —  |  —  |  ✓  |  —  |     —      |
| Media Library (`media_assets.*`)                            |  ✓  |     ✓      |  —  |  —  |  —  |  ✓  |     —      |
| **Inventori & Stok**                                        |     |            |     |     |     |     |            |
| Lihat Stok (`inventory.view`)                               |  ✓  |     ✓      |  ✓  |  —  |  ✓  |  —  |     ✓      |
| Restock/Opname (`inventory.adjust`)                         |  ✓  |     ✓      |  —  |  —  |  ✓  |  —  |     —      |
| Kartu Stok (`stock_movements.view`)                         |  ✓  |     ✓      |  ✓  |  —  |  ✓  |  —  |     —      |
| **Pelanggan & Interaksi**                                   |     |            |     |     |     |     |            |
| Ulasan (`reviews.view`)                                     |  ✓  |     ✓      |  —  |  —  |  —  |  —  |     ✓      |
| Moderasi Ulasan (`reviews.moderate`)                        |  ✓  |     ✓      |  —  |  —  |  —  |  —  |     ✓      |
| Ubah Ulasan (`reviews.update`)                              |  ✓  |     ✓      |  —  |  —  |  —  |  —  |     ✓      |
| Tambah/Hapus Ulasan (`reviews.create`, `reviews.delete`)    |  ✓  |     ✓      |  —  |  —  |  —  |  —  |     —      |
| Lihat Pelanggan (`customers.view`)                          |  ✓  |     ✓      |  —  |  —  |  —  |  —  |     ✓      |
| Newsletter (`newsletter.*`)                                 |  ✓  |     ✓      |  —  |  —  |  —  |  ✓  | Lihat saja |
| **Tampilan & Konten**                                       |     |            |     |     |     |     |            |
| Artikel (`articles.*`)                                      |  ✓  |     ✓      |  —  |  —  |  —  |  ✓  |     —      |
| Halaman (`pages.*`)                                         |  ✓  |     ✓      |  —  |  —  |  —  |  ✓  |     —      |
| Hero/Promo/Popup Banner (`*_banners.*`)                     |  ✓  |     ✓      |  —  |  —  |  —  |  ✓  |     —      |
| **Pengaturan & Pengiriman**                                 |     |            |     |     |     |     |            |
| Lihat Pengaturan (`settings.view`)                          |  ✓  |     ✓      |  —  |  —  |  —  |  —  |     —      |
| Ubah Pengaturan (`settings.update`)                         |  ✓  |     —      |  —  |  —  |  —  |  —  |     —      |
| Lihat Pengiriman (`shipping.view`)                          |  ✓  |     ✓      |  ✓  |  —  |  —  |  —  |     —      |
| Ubah Kurir (`shipping.update`)                              |  ✓  |     ✓      |  —  |  —  |  —  |  —  |     —      |
| **Akses & Keamanan**                                        |     |            |     |     |     |     |            |
| Pengguna (`users.*`)                                        |  ✓  | Lihat saja |  —  |  —  |  —  |  —  |     —      |
| Role & Permission (`roles.*`)                               |  ✓  |     —      |  —  |  —  |  —  |  —  |     —      |

Catatan matriks: seluruh permission `users.create/update/delete/assign_roles` dan `roles.*` hanya dimiliki Super Admin. `store_manager` memiliki `settings.view` tetapi **bukan** `settings.update`.

---

## 4. Core Features & Business Logic

### 4.1 Autentikasi & Akun

| Fitur | Implementasi |
| :--- | :--- |
| Registrasi pelanggan | Fortify `Features::registration()`, rate limit 5/menit per IP |
| Login | Fortify + guard `customer`, throttle 5/menit per email+IP |
| Verifikasi email | Fortify `emailVerification`, signed URL, throttle 6/menit |
| Reset password | Broker `customers` & `staff`, token 60 menit, throttle 3/menit per email+IP |
| 2FA | TOTP dengan konfirmasi password; challenge rate limit 5/menit |
| Passkeys | Fortify passkeys, konfirmasi password, rate limit 10/menit |
| Login panel | `AdminLogin` menolak akun tanpa akses panel, mendukung 2FA |
| Profil pelanggan | Ubah profil, email, password, alamat; throttle `account-write` 15/menit |
| Alamat | CRUD alamat, satu default shipping & billing per pengguna |

Aturan penting:

- Checkout tamu dengan email baru membuat akun `has_password = false` dan menerbitkan token aktivasi; email konfirmasi memuat tautan atur password.
- Checkout tamu dengan email yang sudah terdaftar **tidak** membuat akun baru dan tidak menautkan pesanan ke akun tersebut.
- Login pelanggan menggabungkan keranjang guest ke keranjang akun (`mergeGuestCartIntoUser`).

### 4.2 Storefront, i18n, SEO

| Fitur | Perilaku |
| :--- | :--- |
| Routing bahasa | `/id`, `/en`; `/` redirect ke `/id`; middleware menetapkan locale & default URL |
| Redirect legacy | `/products/{slug}`, `/collections/{slug}`, `/blog/{slug}`, `/flash-sale` → 301 ke `/id/...` |
| Sitemap | `/sitemap.xml` mencakup halaman statis, koleksi aktif, produk aktif, artikel terbit, dua bahasa |
| Under construction | Middleware mengalihkan pengunjung non-staf ke `/{lang}/under-construction`; staf tetap bisa preview |
| Meta SEO | Title, description, OG image dari `SiteSetting`; analytics/pixel hanya dimuat di storefront publik |
| Halaman statis | `about`, `faq`, `how-to-buy`, `privacy`, `shipping`, `terms`, `returns`, `community`, `size-guide` |

Edge case: route `/{lang}` dibatasi `where(['lang' => 'id|en'])`; nilai lain tidak match dan menghasilkan 404.

### 4.3 Homepage & CMS

| Entitas | Perilaku |
| :--- | :--- |
| Hero Banner | Desktop/mobile image, desktop/mobile video + poster, headline/subtitle/CTA, urutan, aktif |
| Promo Banner | Terjadwal `start_date`–`end_date`, judul/deskripsi/link, urutan |
| Popup Banner | Terjadwal, frekuensi `once_per_session` / `once_per_day` / `always`, delay detik |
| Featured Collection | Koleksi unggulan berurutan |
| Artikel | Slug unik, bilingual, excerpt, body, featured image, publish + `published_at`, **content builder** |
| Halaman | Slug unik, bilingual, body, publish |

Content builder artikel menyimpan array blok `{type, data}`. Tipe blok yang didukung: `heading`, `rich_text`, `image`, `two_columns`, `callout`, `quote`. Renderer storefront menangani tipe yang sama; tipe tak dikenal diabaikan.

### 4.4 Katalog

| Fitur | Aturan |
| :--- | :--- |
| Produk | Slug unik global, nama/deskripsi translatable, berat & dimensi, `is_enabled`, `is_featured`, soft delete |
| Varian | SKU unik, harga IDR, `compare_at_price`, stok, `track_inventory`, `low_stock_threshold`, berat override, soft delete |
| Opsi varian | Option group → option value; matriks varian Cartesian, kombinasi existing dipertahankan |
| Color swatch | Warna tunggal/ganda, display mode, dipakai untuk filter warna |
| Size guide | Konten panduan ukuran; dipilih per produk atau fallback halaman `size-guide` |
| Galeri | `product_assets` dengan `sort_order`; aset media atau path langsung |
| Koleksi | Hierarkis (parent/child), slug unik, aktif, featured |
| Facet | Facet & facet value untuk filter kategori/tag |
| Pencarian | `/{lang}/search?q=` mencocokkan nama produk (id/en), slug, dan SKU varian |
| Filter koleksi | `sort` = `latest` / `price_asc` / `price_desc`; `min_price`, `max_price`; filter warna & ukuran |
| Harga katalog | Harga varian + promo otomatis yang valid; badge flash sale & harga coret |

Aturan filter:

- `sort` di luar whitelist jatuh ke `latest`.
- Batas harga non-numerik diabaikan.
- Kecocokan filter warna/ukuran/harga dievaluasi pada level **varian**, bukan hanya produk.
- Produk tanpa varian aktif tidak tampil sebagai tersedia.

### 4.5 Keranjang

| Aksi | Aturan |
| :--- | :--- |
| Identifikasi keranjang | User login → cart milik user; guest → token sesi stabil `karima_cart_token` |
| Tambah item | Kuantitas ≥ 1; varian harus `is_enabled`; total kuantitas ≤ stok tersedia |
| Ubah kuantitas | ≤ 0 menghapus item; melebihi stok ditolak `DomainException` |
| Hapus item | Hanya item milik keranjang tersebut |
| Kupon | Divalidasi terhadap subtotal, periode, kuota, minimum belanja, dan limit pelanggan |
| Ongkir | Menyimpan destinasi, kurir, layanan, biaya, ETD setelah validasi |
| Merge guest → user | Item digabung; kuantitas akhir dibatasi stok |

Stok dicek terhadap `hasStockFor()` yang menghormati `track_inventory` (varian non-track dianggap tersedia tanpa batas).

### 4.6 Pengiriman (RajaOngkir Komerce API v1)

| Aspek | Nilai |
| :--- | :--- |
| Base URL | `https://rajaongkir.komerce.id/api/v1` |
| Origin | `RAJAONGKIR_ORIGIN_ID` (default `6186`) |
| Kurir | `jne`, `jnt`, `sicepat`, `pos`, `tiki`, `anteraja`, `ninja`, `lion`, `idexpress` (dapat diaktifkan/nonaktifkan di panel) |
| Pencarian destinasi | Minimal 3 karakter, `GET /api/rajaongkir/destinations` |
| Kalkulasi biaya | `POST /api/rajaongkir/cost`, hasil diurutkan termurah |
| Cache destinasi | 24 jam untuk hasil terisi; 5 menit untuk hasil kosong |
| Cache biaya | 30 menit |
| Retry HTTP | 2 kali, timeout 8 detik, hanya untuk kegagalan yang layak |
| Berat | `variant.weight` jika > 0, else `product.weight`, fallback 1000 g |
| Rate limit | 30 permintaan/menit per user/IP |

Edge case:

- Respons 429/5xx/koneksi gagal **tidak** di-cache.
- Checkout menolak layanan yang tidak lagi ada atau tarif yang berubah.
- Bila origin/biaya belum dikonfigurasi, checkout gagal dengan pesan konfigurasi.

### 4.7 Promosi, Kupon & Pajak

#### 4.7.1 Tipe promosi

| Tipe | Bucket | Efek |
| :--- | :--- | :--- |
| `percentage_order` | order | Persentase dari subtotal setelah diskon produk |
| `fixed_order` | order | Potongan nominal pesanan |
| `specific_products_percentage` | product | Persentase untuk produk/koleksi/facet target |
| `specific_products_fixed_item` | product | Potongan nominal per item target |
| `shipping_discount` | shipping | Potongan/gratis ongkir |

#### 4.7.2 Atribut & aturan

| Atribut | Aturan |
| :--- | :--- |
| `code` | Unik bila diisi (kupon); kosong = promosi otomatis |
| `starts_at` / `ends_at` | Promosi hanya valid di dalam rentang |
| `min_order_amount` | Subtotal minimum |
| `usage_limit` | Kuota total pemakaian |
| `per_customer_limit` | Batas pemakaian per pelanggan (berbasis identitas kanonik) |
| `max_discount_amount` | Plafon diskon nominal |
| `target_product_ids` / `target_collection_ids` / `target_facet_value_ids` | Sasaran produk |
| `combine_with_product_discounts` | Izinkan digabung dengan bucket produk |
| `combine_with_order_discounts` | Izinkan digabung dengan bucket pesanan |
| `combine_with_shipping_discounts` | Izinkan digabung dengan bucket ongkir |
| `exclude_sale_items` | Lewati varian yang sedang diskon |
| `is_flash_sale` / `flash_sale_badge` | Badge & tampilan flash sale |
| `usage_count` | Dinaikkan atomik saat pesanan dibuat |

#### 4.7.3 Stacking

- Maksimal **satu promosi per bucket**.
- Urutan waterfall: **product → order → shipping**.
- Diskon order dihitung dari subtotal setelah diskon produk.
- Diskon ongkir dihitung terpisah dan tidak menambah diskon barang.
- Kupon eksplisit harus menghasilkan diskon > 0, jika tidak checkout ditolak.
- Promosi otomatis dipilih berdasarkan nilai diskon terbaik per bucket.
- Pencatatan pemakaian disimpan di `order_promotions` dan `promotion_usages`; kuota & limit pelanggan divalidasi ulang **di dalam transaksi** dengan row lock.

#### 4.7.4 Pajak

| Atribut | Perilaku |
| :--- | :--- |
| `tax_enabled` | Nonaktif = tanpa komponen pajak |
| `tax_name` | Label pajak (mis. `PPN`) |
| `tax_rate` | Persen 0–100, dua desimal |
| `tax_inclusive` | Harga katalog sudah termasuk pajak; DPP & PPN dirinci |
| `tax_on_shipping` | Apakah ongkir ikut dikenai pajak |
| `tax_id_number` | NPWP perusahaan, tampil bila diisi |
| Snapshot pesanan | `tax_enabled`, `tax_name`, `tax_rate`, `tax_inclusive`, `tax_on_shipping`, `taxable_amount`, `tax_total` disimpan per pesanan |

Perubahan tarif di `SiteSetting` **tidak** mengubah pesanan lama karena snapshot disimpan saat checkout.

### 4.8 Checkout & Pembayaran

#### 4.8.1 Validasi input checkout

| Field | Aturan |
| :--- | :--- |
| `customer_name` | Wajib, maks 120 |
| `customer_email` | Wajib, email, maks 150; untuk member selalu memakai email akun |
| `customer_phone` | Wajib, maks 32 |
| `street_line1` | Wajib, maks 255 |
| `street_line2` | Opsional, maks 255 |
| `city` | Wajib, maks 120 |
| `province` | Opsional, maks 120 |
| `postal_code` | Wajib, maks 20 |
| `rajaongkir_destination_id` | Wajib, maks 32 |
| `shipping_courier` | Wajib, maks 32 |
| `shipping_service` | Wajib, maks 64 |
| `notes` | Opsional, maks 500 |
| `idempotency_key` | Opsional, maks 64 |

#### 4.8.2 Alur penempatan pesanan

1. Rate limit `checkout` 10/menit.
2. Resolve keranjang (member/guest).
3. Validasi & simpan opsi ongkir.
4. Buka transaksi DB dan kunci keranjang.
5. Cek `idempotency_key`: bila pesanan milik aktor yang sama sudah ada, kembalikan pesanan itu tanpa membuat duplikat.
6. Tolak bila jumlah pesanan `awaiting_payment` aktif **≥ 3** untuk aktor/email yang sama.
7. Normalisasi ulang biaya ongkir.
8. Kunci & validasi setiap varian; tolak varian nonaktif atau stok tidak cukup.
9. Resolve/buat akun pelanggan untuk tamu baru + token aktivasi.
10. Hitung ulang promosi berlapis, kuota, limit pelanggan, dan pajak.
11. Buat `Order` + `OrderItem`, snapshot promosi & pajak.
12. Catat histori status awal, kurangi stok via ledger, naikkan `usage_count`, catat `promotion_usages`.
13. Kosongkan keranjang, commit, dispatch `OrderPlaced`.

#### 4.8.3 Tenggat pembayaran

| Aturan | Nilai |
| :--- | :--- |
| Snapshot expiry | `placed_at + payment_expiry_hours` (default 24 jam, rentang 1–168) |
| Flash sale | Expiry dipangkas menjadi maksimal **30 menit** setelah pesanan dibuat |
| Grace period | `Order::PAYMENT_GRACE_MINUTES = 5` sebelum auto-cancel dieksekusi |
| Perpanjangan | Admin dapat memperpanjang deadline lewat aksi panel |
| Format kode | `KRM-` + 8 alfanumerik acak + `yymdHi` WIB |

#### 4.8.4 Bukti transfer

| Aspek | Aturan |
| :--- | :--- |
| Status yang boleh unggah | `awaiting_payment`, `payment_submitted` |
| MIME | `image/jpeg`, `image/png`, `image/webp`, `application/pdf` |
| Ekstensi | `jpg`, `jpeg`, `png`, `webp`, `pdf` |
| Ukuran maks | 5 MB |
| Penyimpanan | Disk privat (`PAYMENT_RECEIPT_DISK=local` di produksi), path di `orders` |
| Akses unduh | Route signed temporary URL `payment-receipts/{order}` |
| Rate limit | 10 unggahan/menit |
| Efek | Status → `payment_submitted`, `payment_receipt_uploaded_at` diisi, event `PaymentReceiptUploaded` |
| Kepemilikan | Hanya pemilik pesanan (user atau sesi) yang boleh melihat/mengunggah |

Upload menerapkan row lock: bila status berubah di tengah proses, unggahan ditolak.

### 4.9 Siklus Hidup Pesanan

#### 4.9.1 Tabel transisi FSM

| Dari | Ke | Pemicu | Aktor | Guard |
| :--- | :--- | :--- | :--- | :--- |
| — | `awaiting_payment` | Checkout | Sistem/Pelanggan | Stok tersedia, ongkir valid, limit pesanan |
| `awaiting_payment` | `payment_submitted` | Unggah bukti | Pelanggan | Status mengizinkan unggah, file valid |
| `awaiting_payment` | `paid` | Verifikasi langsung | Admin | Permission `orders.verify_payment`, deadline belum lewat |
| `awaiting_payment` | `cancelled` | Batal manual / auto-expire | Pelanggan/Admin/Sistem | Pelanggan hanya saat `awaiting_payment`; auto-expire melewati grace |
| `payment_submitted` | `paid` | Verifikasi | Admin | Permission verifikasi, deadline belum lewat |
| `payment_submitted` | `awaiting_payment` | Tolak bukti | Admin | Permission `orders.reject_receipt`, alasan dicatat |
| `payment_submitted` | `cancelled` | Batal | Admin | Permission `orders.cancel` |
| `paid` | `processing` | Mulai proses | Admin | Permission `orders.process` |
| `paid` | `cancelled` | Batal | Admin | Permission `orders.cancel`; perlu refund |
| `processing` | `shipped` | Input resi | Admin | Permission `orders.ship`, nomor resi wajib |
| `processing` | `cancelled` | Batal | Admin | Permission `orders.cancel`; perlu refund |
| `shipped` | `delivered` | Konfirmasi terima / admin selesai | Pelanggan/Admin | Permission `orders.deliver` untuk admin |
| `cancelled` | `refunded` | Tandai refund | Admin | Permission `orders.refund` |
| `delivered` / `refunded` | — | Terminal | — | Tidak ada transisi keluar |

#### 4.9.2 Aturan tambahan

- Setiap transisi menulis `order_status_histories` (`from_state`, `to_state`, `actor_id`, `actor_type`, `note`, `metadata`).
- Pembatalan mengembalikan stok via ledger `order_cancelled`; auto-expire memakai `order_expired`.
- Auto-expire hanya menyentuh `awaiting_payment` tanpa bukti, melewati `payment_expires_at + 5 menit`.
- Reminder dikirim sekali per pesanan (`payment_reminder_sent_at`), ketika sisa waktu ≤ 3 jam dan umur pesanan ≥ 60 menit.
- Verifikasi pembayaran setelah deadline ditolak; admin harus memperpanjang deadline terlebih dahulu.
- Edit form pesanan **tidak** dapat mengubah `state` secara langsung; hanya aksi eksplisit yang mengubah status.
- Perubahan alamat pembeli dari panel hanya diterapkan bila alamat milik akun pembeli tersebut.
- Status pendapatan (revenue) = `paid`, `processing`, `shipped`, `delivered`.

#### 4.9.3 Aksi panel pesanan

| Aksi | Efek |
| :--- | :--- |
| Verifikasi Lunas | `paid` + email `PaymentReceivedMail` |
| Tolak Bukti | `awaiting_payment` + alasan + email penolakan |
| Proses | `paid` → `processing` |
| Kirim | `processing` → `shipped` + resi wajib + email |
| Selesai | `shipped` → `delivered` + email |
| Batalkan | Status yang diizinkan → `cancelled` + restock |
| Refund | `cancelled` → `refunded` |
| Perpanjang Batas Bayar | Memperbarui `payment_expires_at` |
| Export CSV | Seluruh pesanan, sel di-sanitize anti formula injection |

### 4.10 Ulasan, Wishlist, Newsletter & Kontak

| Fitur | Aturan |
| :--- | :--- |
| Ulasan produk | Wajib login; wajib punya pesanan `delivered` yang memuat produk tersebut |
| Rating | Integer 1–5 |
| Summary | 3–150 karakter |
| Body | 10–1500 karakter |
| Satu ulasan per produk per pengguna | Ditegakkan unique index `(product_id, user_id)` |
| Status awal | `pending`, masuk moderasi admin |
| Edit ulasan | Pemilik dapat mengubah ulasan miliknya; moderasi ulang |
| Tampilan publik | Hanya `approved`; ringkasan rating & jumlah ulasan |
| Verified purchase | Ditandai dari pesanan `delivered` |
| Rate limit | 5/menit |
| Wishlist | Toggle per varian, khusus pengguna login |
| Newsletter | `firstOrCreate` berdasarkan email lowercase; rate limit 5/menit; `[WIP / Partial]` karena verifikasi email belum dikirim |
| Kontak | Nama maks 120, email maks 150, subjek maks 150, pesan maks 2000; rate limit 5/menit; dikirim ke email admin |

### 4.11 Inventori & Ledger Stok

| Jenis mutasi | Arah | Pemicu |
| :--- | :--- | :--- |
| `initial` | + | Stok awal saat varian dibuat |
| `order_placed` | − | Checkout |
| `order_cancelled` | + | Pembatalan manual/admin |
| `order_expired` | + | Auto-expire |
| `restock` | + | Aksi restock admin |
| `adjustment` | ± | Opname (mode absolut atau relatif) |
| `return` | + | Retur pelanggan (input admin) |

Aturan:

- Varian dengan `track_inventory = false` tidak dibatasi stok dan tidak menghasilkan mutasi order.
- `stock_on_hand` tidak boleh negatif; service menolak mutasi yang melanggar.
- Setiap perubahan stok menyimpan `stock_transition` (sebelum → sesudah), `quantity_delta`, `reason`, `user_id`.
- Dashboard menghitung varian menipis dengan `stock_on_hand <= low_stock_threshold` untuk varian aktif yang dilacak.
- Panel inventori menyediakan aksi `+ Restock` dan `Sesuaikan / Opname`.

### 4.12 Import & Export Katalog

| Aspek | Aturan |
| :--- | :--- |
| Format | Spreadsheet (CSV/XLSX) sesuai `ProductSpreadsheetSchema`; **1 baris = 1 varian** |
| Header wajib | `product_slug`, `variant_sku` |
| Multi-koleksi | Kolom `collections` berisi beberapa slug yang dipisahkan tanda pipa |
| Template | Route `admin/catalog-transfers/template` |
| Mode import | `upsert`, `create_only`, `update_only` |
| Kebijakan stok | `ignore_existing`, `overwrite_with_audit`, `add_delta` |
| Opsi lain | `restore_trashed`, `sync_empty_collections` |
| Eksekusi | Job background pada queue `catalog-transfers`, timeout 300 s, `tries = 1` |
| Status transfer | `pending`, `validating`, `processing`, `completed`, `completed_with_errors`, `failed` |
| Hasil | File hasil & laporan error diunduh lewat signed URL |
| Notifikasi | Notifikasi database Filament berisi tautan unduh |
| Retensi file | Dibersihkan setelah 7 hari |
| Validasi | Baris invalid dicatat per baris; file valid diproses, file invalid ditolak |
| Sanitasi export | Nilai sel di-sanitize untuk mencegah formula injection |

Mode `update_only` tidak membuat produk/SKU baru; `create_only` menolak baris yang sudah terdaftar. `overwrite_with_audit` mencatat opname stok.

### 4.13 Media Library

| Aspek | Aturan |
| :--- | :--- |
| Disk | `public` atau `r2` |
| MIME aset | `image/jpeg`, `image/png`, `image/webp`, `image/gif`, `image/avif`, `video/mp4`, `video/webm`, `application/pdf` |
| Metadata | MIME, dimensi, ukuran, alt text bilingual |
| Preview | Thumbnail GD maks 400 px |
| Pilih aset | `MediaSource` memilih aset pustaka **atau** unggah baru |
| Galeri | `AssetSelect::gallery()` reorderable via `product_assets.sort_order` |
| Guard hapus | `AssetObserver` menolak hapus bila aset masih direferensikan (termasuk produk soft-deleted); berlaku untuk bulk delete |
| Cleanup | `karima:cleanup-orphan-assets --days=30` setiap Senin 04:00 |
| Upload panel | Maks 2 MB untuk branding, 3 MB untuk OG image |

### 4.14 Pengaturan Toko, Laporan & Dashboard

#### 4.14.1 Tab `SiteSettingsPage`

| Tab | Field utama |
| :--- | :--- |
| Umum & Branding | Nama toko, tagline id/en, logo header berwarna, logo header putih, logo footer, favicon, announcement bar (teks id/en, URL) |
| Pembayaran | Bank, nomor rekening, atas nama, `payment_expiry_hours` (1–168), instruksi id/en, preview kartu rekening |
| Pajak (PPN) | `tax_enabled`, `tax_name`, `tax_rate`, `tax_inclusive`, `tax_on_shipping`, NPWP, simulasi perhitungan |
| Kontak & Sosial | Email admin, WhatsApp admin, toggle notifikasi WhatsApp, WhatsApp CS, jam CS, alamat, Instagram, TikTok, Shopee, Tokopedia |
| Status & Maintenance | `under_construction`, countdown, judul & pesan maintenance |
| SEO & Tracking | Meta title/description, OG image, Google Analytics 4, Meta Pixel |
| Pengiriman | Dikelola di halaman `RajaOngkirShipping`: aktif/nonaktif kurir, tes destinasi & biaya |

Cache `SiteSetting` disimpan dengan key berversi dan dibersihkan saat simpan.

#### 4.14.2 Laporan & dashboard

| Widget/Halaman | Isi | Guard |
| :--- | :--- | :--- |
| `KarimaStatsOverview` | Omzet terverifikasi, perlu verifikasi transfer, menunggu pembayaran, varian stok menipis | `dashboard.view_revenue` / `dashboard.view_operations` |
| `RevenueChartWidget` | Tren omzet & jumlah pesanan; filter 7 hari, 30 hari, 12 bulan | `dashboard.view_revenue` |
| `SalesReportPage` | KPI total pesanan, omzet bersih, diskon, ongkir, pajak, AOV, top 10 produk, daftar pesanan (maks 100) | `dashboard.view_revenue` + `orders.view` |
| Export CSV laporan | Baris laporan sesuai filter tanggal/status | `orders.export` |

### 4.15 Notifikasi & Email

| Email | Pemicu |
| :--- | :--- |
| `AwaitingPaymentMail` | `OrderPlaced` — instruksi transfer + aktivasi akun |
| `PaymentReminderMail` | Scheduler reminder |
| `AdminPaymentReceiptMail` | `PaymentReceiptUploaded` |
| `PaymentReceivedMail` | `OrderPaid` |
| `PaymentReceiptRejectedMail` | `PaymentReceiptRejected` |
| `OrderShippedMail` | `OrderShipped` |
| `OrderDeliveredMail` | `OrderDelivered` |
| `OrderCancelledMail` | `OrderCancelled` |
| `ContactFormMail` | Form kontak (Reply-To pengirim) |

| Kanal | Perilaku |
| :--- | :--- |
| Email | Queue (`ShouldQueue`), transport Brevo, layout brand bilingual |
| Notifikasi database | Job import/export mengirim notifikasi Filament ke staf terkait |
| WhatsApp admin | Listener queued via Fonnte; hanya bila `whatsapp_notifications_enabled` dan nomor admin valid; nomor dinormalisasi ke `628...` |

Notifikasi WhatsApp hanya satu arah ke admin (bukti transfer baru). Tidak ada notifikasi WhatsApp ke pelanggan.

### 4.16 Tugas Terjadwal

| Command | Jadwal WIB | Fungsi |
| :--- | :--- | :--- |
| `karima:cleanup-payment-receipts --days=30` | 03:00 harian | Hapus file bukti transfer lama pada status cleanup-eligible |
| `karima:sync-promotions` | Tiap jam | Nonaktifkan promosi kedaluwarsa, tandai cleanup |
| `karima:expire-unpaid-orders` | Tiap 5 menit | Batalkan pesanan lewat deadline + grace, restock |
| `karima:send-payment-reminders` | Tiap 15 menit | Kirim reminder idempoten |
| `karima:cleanup-catalog-transfers --days=7` | 03:30 harian | Hapus file transfer katalog kedaluwarsa |
| `karima:cleanup-orphan-assets --days=30` | Senin 04:00 | Hapus aset tanpa referensi |
| `activitylog:clean --force` | 04:30 harian | Pangkas audit log sesuai retensi |

Semua tugas memakai `withoutOverlapping`; tugas kritis memakai `onOneServer`.

---

## 5. Data Model & System Architecture

### 5.1 Arsitektur runtime

```mermaid
flowchart LR
    U[Browser pelanggan] -->|HTTPS| CF[Cloudflare]
    A[Browser staf] -->|HTTPS /admin| CF
    CF --> LS[LiteSpeed + PHP-FPM]
    LS --> APP[Laravel monolith]
    APP --> DB[(MySQL 8 / MariaDB)]
    APP --> REDIS[(Redis cache & session)]
    APP --> Q[(Database queue)]
    Q --> W[cron queue:work]
    APP --> R2[(Cloudflare R2)]
    APP --> BREVO[Brevo API]
    APP --> RO[RajaOngkir Komerce]
    APP --> WA[Fonnte WhatsApp]
    CRON[cPanel cron schedule:run] --> APP
```

Prinsip arsitektur:

- Monolith full-stack; tidak ada SSR Node di produksi.
- Semua operasi yang memakan waktu (email, import/export) masuk queue.
- Cache Redis untuk setting toko, destinasi/biaya ongkir, dan data katalog yang mahal.
- Bukti transfer tidak pernah publik; akses lewat signed URL.

### 5.2 Tabel domain

| Kelompok | Tabel |
| :--- | :--- |
| Identitas | `users`, `addresses`, `passkeys`, `password_reset_tokens`, `sessions` |
| RBAC | `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` |
| Katalog | `products`, `product_variants`, `product_assets`, `collections`, `collection_product`, `facets`, `facet_values`, `facet_value_product`, `facet_value_product_variant`, `option_groups`, `option_values`, `option_value_product_variant`, `color_swatches`, `size_guides`, `assets` |
| Keranjang | `carts`, `cart_items` |
| Pesanan | `orders`, `order_items`, `order_promotions`, `order_status_histories` |
| Promosi | `promotions`, `promotion_usages` |
| Inventori | `stock_movements` |
| CMS | `articles`, `pages`, `hero_banners`, `promo_banners`, `popup_banners`, `featured_collections`, `site_settings` |
| Engagement | `product_reviews`, `wishlist_items`, `newsletter_subscriptions` |
| Operasional | `catalog_transfers`, `notifications`, `activity_log`, `jobs`, `failed_jobs`, `cache` |

Total migrasi: **44** file.

### 5.3 ERD tambahan (entitas siklus pesanan & operasi)

ERD inti katalog/pesanan lama tetap berlaku di `FEATURES_AND_ERD.md`. Diagram berikut menambahkan entitas yang belum tercakup dokumen lama.

```mermaid
erDiagram
    users ||--o{ orders : "places"
    users ||--o{ order_status_histories : "acts as actor"

    orders ||--o{ order_items : "contains"
    orders ||--o{ order_promotions : "snapshots"
    orders ||--o{ order_status_histories : "logs"
    orders ||--o{ promotion_usages : "consumes"

    promotions ||--o{ order_promotions : "applied"
    promotions ||--o{ promotion_usages : "limited by"

    product_variants ||--o{ stock_movements : "ledger"
    users ||--o{ stock_movements : "records"

    users ||--o{ catalog_transfers : "requests"
    users ||--o{ notifications : "receives"

    size_guides ||--o{ products : "optional guide"
    assets ||--o{ products : "featured"
    assets ||--o{ product_variants : "featured"
    assets ||--o{ articles : "cover"
    assets ||--o{ hero_banners : "media"
    assets ||--o{ promo_banners : "image"
    assets ||--o{ popup_banners : "image"
    assets ||--o{ site_settings : "branding & OG"

    orders {
        bigint id PK
        varchar code UK
        varchar state
        bigint subtotal
        bigint discount_total
        bigint shipping_total
        bigint tax_total
        bigint grand_total
        boolean tax_enabled
        varchar tax_name
        decimal tax_rate
        boolean tax_inclusive
        boolean tax_on_shipping
        bigint taxable_amount
        timestamp payment_expires_at
        timestamp payment_reminder_sent_at
        varchar payment_rejection_reason
        varchar idempotency_key UK
        timestamp processing_at
        timestamp refunded_at
    }

    order_status_histories {
        bigint id PK
        bigint order_id FK
        varchar from_state
        varchar to_state
        bigint actor_id FK
        varchar actor_type
        text note
        json metadata
        timestamp created_at
    }

    order_promotions {
        bigint id PK
        bigint order_id FK
        bigint promotion_id FK
        varchar bucket
        boolean is_automatic
        bigint discount_amount
    }

    promotion_usages {
        bigint id PK
        bigint promotion_id FK
        bigint order_id FK
        bigint user_id FK
        varchar customer_key
        timestamp used_at
    }

    stock_movements {
        bigint id PK
        bigint product_variant_id FK
        varchar type
        int quantity_delta
        int stock_transition_before
        int stock_transition_after
        varchar reason
        bigint user_id FK
        timestamp created_at
    }

    catalog_transfers {
        bigint id PK
        bigint user_id FK
        varchar type
        varchar status
        varchar original_filename
        varchar stored_path
        varchar result_path
        varchar error_report_path
        json options
        int processed_rows
        int error_rows
        text error_message
    }
``````mermaid
erDiagram
    users ||--o{ orders : "places"
    users ||--o{ order_status_histories : "acts as actor"

    orders ||--o{ order_items : "contains"
    orders ||--o{ order_promotions : "snapshots"
    orders ||--o{ order_status_histories : "logs"
    orders ||--o{ promotion_usages : "consumes"

    promotions ||--o{ order_promotions : "applied"
    promotions ||--o{ promotion_usages : "limited by"

    product_variants ||--o{ stock_movements : "ledger"
    users ||--o{ stock_movements : "records"

    users ||--o{ catalog_transfers : "requests"
    users ||--o{ notifications : "receives"

    size_guides ||--o{ products : "optional guide"
    assets ||--o{ products : "featured"
    assets ||--o{ product_variants : "featured"
    assets ||--o{ articles : "cover"
    assets ||--o{ hero_banners : "media"
    assets ||--o{ promo_banners : "image"
    assets ||--o{ popup_banners : "image"
    assets ||--o{ site_settings : "branding & OG"

    orders {
        bigint id PK
        varchar code UK
        varchar state
        bigint subtotal
        bigint discount_total
        bigint shipping_total
        bigint tax_total
        bigint grand_total
        boolean tax_enabled
        varchar tax_name
        decimal tax_rate
        boolean tax_inclusive
        boolean tax_on_shipping
        bigint taxable_amount
        timestamp payment_expires_at
        timestamp payment_reminder_sent_at
        varchar payment_rejection_reason
        varchar idempotency_key UK
        timestamp processing_at
        timestamp refunded_at
    }

    order_status_histories {
        bigint id PK
        bigint order_id FK
        varchar from_state
        varchar to_state
        bigint actor_id FK
        varchar actor_type
        text note
        json metadata
        timestamp created_at
    }

    order_promotions {
        bigint id PK
        bigint order_id FK
        bigint promotion_id FK
        varchar bucket
        boolean is_automatic
        bigint discount_amount
    }

    promotion_usages {
        bigint id PK
        bigint promotion_id FK
        bigint order_id FK
        bigint user_id FK
        varchar customer_key
        timestamp used_at
    }

    stock_movements {
        bigint id PK
        bigint product_variant_id FK
        varchar type
        int quantity_delta
        int stock_transition_before
        int stock_transition_after
        varchar reason
        bigint user_id FK
        timestamp created_at
    }

    catalog_transfers {
        bigint id PK
        bigint user_id FK
        varchar type
        varchar status
        varchar original_filename
        varchar stored_path
        varchar result_path
        varchar error_report_path
        json options
        int processed_rows
        int error_rows
        text error_message
    }
```

### 5.4 Invariants yang dijaga kode

1. Stok tidak boleh negatif dan setiap perubahan harus punya jejak ledger.
2. Satu pesanan hanya boleh memakai satu promosi per bucket.
3. Kuota promosi & limit pelanggan divalidasi ulang di dalam transaksi yang sama dengan pembuatan pesanan.
4. Transisi status pesanan hanya lewat `OrderTransitionService`/`CancelOrderAction`, tidak lewat mass assignment.
5. Pesanan dengan `idempotency_key` yang sama tidak boleh dibuat dua kali.
6. Aset media yang masih direferensikan tidak boleh dihapus.
7. Bukti transfer hanya dapat diakses lewat route terautentikasi + signed URL.
8. Ulasan hanya dari pembeli terverifikasi, satu per produk per pengguna.

---

## 6. NFRs & Constraints

### 6.1 Performa

| Aspek | Target/Implementasi |
| :--- | :--- |
| Cache konfigurasi | Redis (`CACHE_STORE=redis`), TTL setting toko 1 jam |
| Cache RajaOngkir | Destinasi 24 jam / kosong 5 menit; biaya 30 menit |
| Query katalog | Eager loading relasi varian/facet/aset; filter varian di memori setelah query terbatas |
| Index | Index performa pada `activity_log`; index `(order_id, created_at)` pada histori; unique index ulasan & kode pesanan |
| Queue | Database queue; job berat dipisah ke queue `catalog-transfers` |
| Timeout job | Import/export 300 detik, `tries = 1` |
| Response storefront | CSR Inertia; aset di-build saat deploy, tanpa Node di server |

Batasan: filter koleksi melakukan evaluasi varian di PHP setelah query; pada katalog sangat besar ini bisa menjadi titik lambat.

### 6.2 Keamanan

| Kontrol | Implementasi |
| :--- | :--- |
| Realm terpisah | Guard `customer` vs `web`, global scope per model |
| Otorisasi | Policy + permission Spatie; panel gate `panel.access` |
| Rate limit | Login 5/menit, 2FA 5/menit, register 5/menit, reset 3/menit, passkeys 10/menit, API 60/menit, kupon 20/menit, checkout 10/menit, receipt 10/menit, RajaOngkir 30/menit, ulasan/kontak/newsletter 5/menit, akun 15/menit |
| Upload | Whitelist MIME + ukuran; bukti transfer di disk privat |
| Unduhan sensitif | Signed temporary URL |
| Sesi | Redis, `SESSION_ENCRYPT=true`, cookie secure |
| 2FA | TOTP + recovery code untuk staf & pelanggan |
| Audit | `activity_log` mencatat CRUD & transisi status |
| Sanitasi export | Cegah formula injection pada CSV |
| Proteksi role | Super Admin tidak dapat dihapus |

### 6.3 Reliabilitas & konsistensi data

| Kontrol | Implementasi |
| :--- | :--- |
| Atomisitas checkout | `DB::transaction` + `lockForUpdate` pada keranjang/varian/promosi |
| Idempotensi checkout | `idempotency_key` unik per pesanan |
| Idempotensi reminder | Klaim atomik `payment_reminder_sent_at` |
| Auto-expire | Grace 5 menit, `onOneServer`, `withoutOverlapping` |
| Retry email/job | Queue retry; email queued |
| Kegagalan API ongkir | Retry terbatas, tidak cache respons gagal |
| Pembersihan | Retensi bukti transfer 30 hari, transfer katalog 7 hari, aset orphan 30 hari, audit 365 hari |

### 6.4 Kepatuhan & privasi

- Data pelanggan yang disimpan: nama, email, telepon, alamat, riwayat pesanan.
- Bukti transfer dihapus otomatis setelah 30 hari pada status `paid`, `delivered`, `cancelled`, atau `refunded`.
- Audit log menyimpan causer, subjek, properti perubahan, IP, dan user agent.
- Tidak ada pelacakan pihak ketiga di panel admin; analytics storefront hanya dimuat bila ID diisi.

### 6.5 Batasan platform produksi

| Batasan | Konsekuensi |
| :--- | :--- |
| cPanel shared hosting | Tidak ada Horizon/Supervisor; queue dikuras cron |
| Tanpa Node SSR | SEO bergantung pada meta server-side + sitemap, bukan render HTML penuh |
| Redis LiteSpeed | Perlu ekstensi Redis aktif |
| R2 | Media publik lewat domain `media.karimasyari.com` |
| MySQL strict | Semua migrasi harus kompatibel MariaDB 10.4+ |
| Waktu | Semua jadwal dan tampilan tanggal memakai WIB |

### 6.6 Kualitas & gerbang verifikasi

| Gerbang | Perintah/alat |
| :--- | :--- |
| Format | Pint |
| Analisis statis | PHPStan/Larastan level 7 |
| Test | Pest 5.3 — **229 test case** di 62 file |
| Type check | TypeScript `tsc` |
| Verifikasi cepat | `composer verify:quick` |
| Verifikasi penuh | `composer verify` |
| Smoke live | `composer verify:live` |

Catatan: jumlah test dihitung dari `php artisan test --list-tests`; angka dapat berubah saat test baru ditambahkan.

### 6.7 i18n & aksesibilitas

- Konten translatable: nama/deskripsi produk, koleksi, varian, opsi, facet, artikel, halaman, banner, pengaturan.
- Format mata uang Rupiah dan tanggal WIB konsisten di email, panel, dan storefront.
- Komponen storefront memakai label ARIA pada kontrol utama (galeri, modal size guide, filter).
- Tidak ada audit aksesibilitas formal; ini bukan klaim kepatuhan WCAG.

---

## 7. Backlog & Roadmap

### 7.1 P0 — Menutup celah yang sudah terlihat di kode

| Item | Alasan | Definisi selesai |
| :--- | :--- | :--- |
| Double opt-in newsletter | `[WIP / Partial]`: `is_verified` ada tetapi tidak pernah diisi oleh alur | Email verifikasi, endpoint konfirmasi, status verified terisi, test |
| Batas waktu bayar per pesanan di UI pelanggan | Snapshot sudah ada; pastikan countdown & pesan kedaluwarsa konsisten di konfirmasi, email, dan halaman akun | Countdown akurat, pesan grace jelas, test waktu |
| Audit konsistensi stok vs ledger | Ledger sudah ada; belum ada rekonsiliasi otomatis | Command rekonsiliasi + laporan selisih |
| Retensi & ekspor data pelanggan | Belum ada alur permintaan hapus/ekspor data | Prosedur operasional + command ekspor |

### 7.2 P1 — Nilai bisnis berikutnya

| Item | Alasan | Catatan |
| :--- | :--- | :--- |
| Payment gateway / VA otomatis | Transfer manual membebani finance | Di luar scope saat ini; butuh keputusan bisnis |
| Pelacakan resi otomatis | Resi masih manual | Integrasi kurir + halaman tracking |
| Alur retur/RMA | Saat ini hanya refund administratif | Butuh status retur & inspeksi barang |
| Notifikasi WhatsApp ke pelanggan | Kanal baru hanya ke admin | Butuh template & opt-in |
| Prerender/SSR untuk SEO | CSR membatasi indexing konten dinamis | Evaluasi opsi static generation |
| Multi-gudang | Stok tunggal | Perlu schema baru & alokasi |
| Laporan stok & promosi | Laporan saat ini fokus penjualan | Tambah export & KPI promosi |

### 7.3 P2 — Peningkatan operasional

| Item | Alasan |
| :--- | :--- |
| Pusat notifikasi in-app untuk staf | Notifikasi Filament baru dipakai job katalog |
| Segmentasi pelanggan (RFM) | Data pesanan sudah memadai |
| Preview konten terjadwal | Banner sudah terjadwal; artikel belum punya preview terjadwal |
| Bulk action katalog lanjutan | Import sudah ada; belum ada bulk edit harga |
| Observability | Metrik queue & error terpusat di luar log file |
| Uji beban checkout | Lock stok perlu diuji pada trafik puncak |

### 7.4 Definition of Done (berlaku untuk semua item)

1. Perilaku punya route/aksi panel yang dapat diuji.
2. Validasi input dan otorisasi permission tercatat.
3. Edge case stok, pembayaran, dan idempotensi dipertimbangkan.
4. Test Pest mencakup jalur sukses dan jalur gagal.
5. `composer verify` hijau (Pint, PHPStan, Pest, TypeScript).
6. Dokumen ini diperbarui bila status fitur berubah.

---

## Lampiran A — Peta route utama

| Area | Route |
| :--- | :--- |
| Storefront | `GET /{lang}`, `/{lang}/collections/{slug}`, `/{lang}/products/{slug}`, `/{lang}/search`, `/{lang}/flash-sale`, `/{lang}/highlights`, `/{lang}/cart` |
| Checkout | `GET/POST /{lang}/checkout`, `GET /{lang}/checkout/confirmation/{orderCode}`, `POST .../receipt`, `POST .../cancel`, `POST .../confirm-delivery` |
| Akun | `GET /{lang}/account`, `/history`, `/wishlist`, `PATCH /profile`, `PATCH /email`, `PUT /password`, CRUD `/addresses` |
| Konten | `/{lang}/blog`, `/{lang}/blog/{slug}`, `/{lang}/contact`, halaman statis |
| API internal | `POST /api/cart/items`, `PATCH/DELETE /api/cart/items/{cartItem}`, `POST/DELETE /api/cart/coupon`, `POST /api/cart/shipping`, `GET /api/rajaongkir/destinations`, `POST /api/rajaongkir/cost`, `POST /api/newsletter`, `POST /api/reviews`, `PATCH /api/reviews/{productReview}`, `POST /api/wishlist/toggle` |
| Unduhan | `GET /payment-receipts/{order}`, `GET /admin/catalog-transfers/template`, `GET /admin/catalog-transfers/{transfer}/download/{kind?}` |
| Admin | `/admin` + resource: orders, products, collections, color-swatches, size-guides, assets, inventory, stock-movements, promotions, reviews, customers, users, roles, articles, pages, hero/promo/popup banners, newsletter, activity logs; halaman sales-report, site-settings, raja-ongkir-shipping |

## Lampiran B — Status fitur eksplisit

| Fitur | Status |
| :--- | :--- |
| Storefront i18n, sitemap, redirect 301 | Implemented |
| Katalog, varian, swatch, size guide, filter | Implemented |
| Keranjang guest/member + merge | Implemented |
| Checkout idempotent + stok terkunci | Implemented |
| Transfer bank manual + bukti privat | Implemented |
| FSM pesanan + histori + auto-expire + reminder | Implemented |
| Promosi 5 tipe + stacking + limit pelanggan | Implemented |
| Pajak inklusif/eksklusif + snapshot | Implemented |
| Ledger stok + restock/opname | Implemented |
| Import/export katalog background | Implemented |
| Media library + guard referensi | Implemented |
| RBAC 7 role / 87 permission | Implemented |
| Laporan penjualan + export CSV | Implemented |
| WhatsApp admin | Implemented |
| Newsletter double opt-in | `[WIP / Partial]` |
| Payment gateway otomatis | Out of scope |
| Retur/RMA terstruktur | Out of scope |
| Multi-gudang / multi-mata uang | Out of scope |