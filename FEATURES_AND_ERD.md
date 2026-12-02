# Dokumentasi Fitur & ERD — Karima Syari (Laravel 13)

Dokumen ini memuat daftar fitur lengkap beserta detail teknis, arsitektur, alur bisnis, serta **Entity Relationship Diagram (ERD)** dari aplikasi **Karima Syari** di `/home/sandi/projects/karima-laravel`.

---

## 1. Ringkasan Tech Stack

| Layer                      | Teknologi                                          | Keterangan                                                                              |
| :------------------------- | :------------------------------------------------- | :-------------------------------------------------------------------------------------- |
| **Backend Framework**      | Laravel 13.44 (PHP 8.3–8.5)                        | Monolith full-stack, PHPStan/Larastan Level 7, Pint                                     |
| **Storefront UI**          | Inertia.js v3 + React 19 + Tailwind CSS v4         | **CSR di cPanel** (`INERTIA_SSR_ENABLED=false`), font `Marcellus` & `Plus Jakarta Sans` |
| **Admin Panel**            | Filament v5.12 (Livewire v4)                       | Akses di `/admin`, khusus `UserRole::Admin`                                             |
| **Database**               | MySQL 8 / MariaDB 10.4+ (Prod), SQLite (Test)      | Multi-bahasa (`id`/`en`) via `spatie/laravel-translatable`                              |
| **Cache, Session & Queue** | Redis (LiteSpeed Cache Manager) + Database Queue   | Queue dijalankan cron cPanel, tanpa daemon Horizon/Supervisor                           |
| **Email Transaksional**    | Brevo API (`symfony/brevo-mailer`) + fallback SMTP | Seluruh email berjalan asynchronous (`ShouldQueue`)                                     |
| **Media & Bukti Transfer** | Cloudflare R2 (`https://media.karimasyari.com`)    | Driver `s3` via `league/flysystem-aws-s3-v3`                                            |
| **Pengiriman**             | RajaOngkir Komerce API v1                          | 9 kurir domestik, caching 5 menit, auto-berat varian                                    |
| **Deployment**             | cPanel Jagoan Hosting (LiteSpeed) + Cloudflare R2  | PHP 8.3/8.4, MySQL, Redis, cron `schedule:run` + `queue:work`, tanpa Docker/SSR daemon  |
| **Testing**                | Pest v5.3                                          | 57 automated tests (288 assertions)                                                     |

---

## 2. Daftar Fitur Lengkap (Detail per Modul)

### A. Storefront & Pengalaman Belanja (Inertia + React 19 + SSR)

1. **Multi-Bahasa & SEO Routing (`/{lang}`)**
    - Mendukung bahasa Indonesia (`/id`) dan Inggris (`/en`), root `/` otomatis redirect ke `/id`.
    - Switcher bahasa di header mempertahankan halaman aktif saat berpindah bahasa.
    - **Redirect 301 SEO Legacy:** URL lama tanpa prefix bahasa (`/products/{slug}`, `/collections/{slug}`, `/blog/{slug}`) otomatis dialihkan `301` ke `/id/...` agar ranking SEO tidak turun.
    - **Dynamic XML Sitemap (`/sitemap.xml`):** Otomatis mengindeks seluruh halaman statis, koleksi aktif, produk aktif, dan artikel blog terbit dalam 2 bahasa (`id` & `en`).
    - **Mode Under Construction:** Dapat diaktifkan dari Admin (`SiteSetting`). Pengunjung otomatis diarahkan ke `/{lang}/under-construction` dengan countdown, sementara Admin tetap dapat meninjau storefront secara normal.
2. **Homepage Dinamis**
    - Hero Banner (desktop & mobile image, desktop & mobile background video dengan poster/fallback, headline, subtitle, CTA link).
    - Promo Banner terjadwal (`start_date` – `end_date`).
    - Popup Banner terjadwal dengan pengaturan frekuensi (`once_per_session`, `once_per_day`, `always`) dan delay tampil (detik).
    - Featured Collections & New Arrivals / Featured Products.
3. **Katalog, Koleksi & Pencarian**
    - Halaman koleksi (`/{lang}/collections/{slug}` termasuk `/collections/all` dan `/highlights`) dengan sorting (`Terbaru`, `Harga Termurah`, `Harga Termahal`).
    - Halaman detail produk (`/{lang}/products/{slug}`) lengkap dengan galeri gambar R2, pemilih varian (SKU, harga, stok, berat), tombol tambah ke keranjang, tombol simpan wishlist, deskripsi bilingual, dan daftar ulasan pelanggan yang sudah disetujui.
    - Halaman pencarian (`/{lang}/search?q=...`) mencari berdasarkan nama produk multi-bahasa, slug, maupun SKU varian.
4. **Keranjang Belanja (Guest & Member)**
    - Identifikasi keranjang guest menggunakan session token stabil (`karima_cart_token`) yang tahan terhadap rotasi session ID.
    - Tambah item, ubah jumlah (`+`/`-`), hapus item, dengan validasi stok realtime.
    - Penerapan & penghapusan kode kupon diskon dengan ringkasan subtotal, diskon, estimasi berat total (gram), dan grand total.
    - Fitur penggabungan keranjang guest ke keranjang akun saat login (`CartService::mergeGuestCartIntoUser`).
5. **Pengiriman RajaOngkir (Komerce API v1)**
    - Autocomplete pencarian tujuan domestik (kecamatan/kota/kode pos, minimal 3 karakter) via `GET /api/rajaongkir/destinations`.
    - Perhitungan ongkir multi-kurir (`jne`, `jnt`, `sicepat`, `pos`, `tiki`, `anteraja`, `ninja`, `lion`, `idexpress`) via `POST /api/rajaongkir/cost`, diurutkan dari biaya termurah.
    - **Aturan Berat Otomatis:** Berat varian menimpa berat produk induk (`variant.weight > 0 ? variant.weight : product.weight`), dengan fallback `1000g` jika total berat 0.
    - Hasil pencarian tujuan & ongkir di-cache 5 menit di Cache/Redis untuk menghemat kuota API.
6. **Mesin Promosi & Diskon**
    - Mendukung 3 tipe promosi:
        - `percentage_order`: Diskon persentase dari subtotal pesanan.
        - `fixed_order`: Potongan nominal tetap (Rp) untuk pesanan.
        - `specific_products_fixed_item`: Potongan nominal tetap (Rp) **per item** khusus untuk produk atau facet (kategori/tag) tertentu.
    - Validasi otomatis periode aktif (`starts_at`–`ends_at`), minimum belanja (`min_order_amount`), dan batas kuota pemakaian (`usage_limit`).
7. **Checkout & Pembayaran Bank Transfer Manual**
    - Mendukung **Guest Checkout** maupun **Member Checkout**.
    - Saat guest checkout, sistem otomatis membuat akun pelanggan (`has_password = false`) dan menerbitkan **token aktivasi/set password** di email konfirmasi.
    - Transaksi atomik (`DB::transaction` + `lockForUpdate` pada varian) untuk mencegah _overselling_ stok saat checkout bersamaan.
    - **Generator Kode Pesanan Karima:** Format persis `KRM-[8 ALPHANUM RANDOM][YYMMDD][HHmm]` dalam zona waktu `Asia/Jakarta` (WIB).
    - Halaman konfirmasi (`/{lang}/checkout/confirmation/{orderCode}`) menampilkan total tagihan, detail rekening Bank Syariah Indonesia (BSI), form **unggah bukti transfer** (gambar/PDF max 5MB ke R2), dan tombol **Batalkan Pesanan** (khusus sebelum bukti diunggah).
    - **Aturan Pembatalan Mandiri Pelanggan:** Hanya diizinkan saat status `awaiting_payment`; setelah bukti transfer diunggah (`payment_submitted`) pelanggan tidak bisa membatalkan sendiri. Pembatalan otomatis mengembalikan stok varian secara atomik.
8. **Akun Pelanggan, Wishlist, Ulasan, Blog & Kontak**
    - Halaman Akun (`/{lang}/account`, `/account/history`, `/account/wishlist`) untuk melihat profil, riwayat pesanan (tautan langsung ke status/upload bukti), dan daftar wishlist.
    - Pengiriman ulasan produk (masuk status `pending` untuk moderasi admin).
    - Karima Journal / Blog (`/{lang}/blog`, `/{lang}/blog/{slug}`) & halaman CMS statis (`about`, `faq`, `returns`, `shipping`, `community`, `size-guide`, `terms`, `privacy`, `how-to-buy`).
    - Form Kontak (`/{lang}/contact`) & langganan Newsletter (`POST /api/newsletter`).
    - Autentikasi lengkap bawaan Laravel Fortify (Login, Register, Verifikasi Email, Reset Password, Two-Factor Auth, Passkeys).

---

### B. Email Transaksional Terpusat (Brevo + Database Queue)

Seluruh email menggunakan layout responsif bergaya brand Karima (`#f5f0eb`, `#7B4A2F`, `#faf6f2`), bilingual `id`/`en`, format mata uang Rupiah dan waktu WIB, serta seluruhnya `implements ShouldQueue`:

1. **`AwaitingPaymentMail`** _(trigger: `OrderPlaced`)_ — Instruksi transfer BSI, ringkasan item, tombol Konfirmasi Pembayaran, dan tombol **Aktifkan Akun & Atur Password** untuk guest.
2. **`AdminPaymentReceiptMail`** _(trigger: `PaymentReceiptUploaded`)_ — Notifikasi ke email admin (`info@karimasyari.com`) lengkap dengan detail tagihan, link gambar bukti transfer di R2, dan tautan langsung ke halaman order di Filament.
3. **`PaymentReceivedMail`** _(trigger: `OrderPaid`)_ — Konfirmasi ke pelanggan bahwa transfer telah diverifikasi lunas dan pesanan sedang diproses.
4. **`OrderCancelledMail`** _(trigger: `OrderCancelled`)_ — Pemberitahuan pembatalan pesanan beserta alasannya.
5. **`ContactFormMail`** _(trigger: form kontak)_ — Mengirim pesan pelanggan ke email admin dengan `Reply-To` langsung ke email pengirim (menggantikan panggilan Brevo REST di Cloudflare Pages).

---

### C. Admin Panel Filament v5 (`/admin`)

Hanya dapat diakses oleh user dengan `role = admin` (`User implements FilamentUser`). Menggantikan Vendure Dashboard + 9 script patch manual:

1. **Dashboard Widget (`KarimaStatsOverview`)** — Ringkasan realtime: Total Omzet Terverifikasi (Rp), Pesanan Perlu Verifikasi Transfer, Menunggu Pembayaran, dan Jumlah Varian Stok Menipis (`<= 5`).
2. **Manajemen Pesanan (`OrderResource`)** — Badge counter pesanan `payment_submitted` di sidebar, filter status, preview gambar bukti transfer R2 langsung di form detail, input nomor resi pengiriman, tombol aksi cepat **"Verifikasi Lunas"** & **"Batalkan (Restock)"**, serta tombol **"Export CSV"** seluruh pesanan.
3. **Manajemen Katalog (`ProductResource`, `CollectionResource`)** — CRUD produk bilingual `id`/`en`, dimensi & berat RajaOngkir, relasi koleksi, dan inline repeater varian (SKU, nama ID/EN, harga Rp, stok, berat override, status aktif).
4. **Manajemen Promosi (`PromotionResource`)** — Kelola kupon persentase, flat order, maupun flat diskon per item untuk produk/facet spesifik.
5. **CMS & Homepage (`ArticleResource`, `PageResource`, `HeroBannerResource`, `PromoBannerResource`, `PopupBannerResource`, `SiteSettingResource`)** — Kelola artikel blog, halaman statis, seluruh banner homepage terjadwal, mode _Under Construction_, dan info rekening bank transfer.
6. **Moderasi & Pelanggan (`ProductReviewResource`, `NewsletterSubscriptionResource`)** — Moderasi ulasan (aksi 1 klik **Setujui**) dan manajemen daftar subscriber newsletter.
7. **Audit Log & Queue Monitoring** — Tabel `activity_log` (`spatie/laravel-activitylog`) + pantauan antrean database (`jobs`, `failed_jobs`) yang dikuras oleh cron cPanel setiap menit. Halaman **`ActivityLogResource` (grup "Akses & Keamanan", izin `activity_log.view`)** menampilkan riwayat audit read-only: kategori log berwarna, deskripsi berbahasa manusia, objek terdampak, pelaku, peristiwa (termasuk transisi status pesanan), filter kategori/peristiwa/objek/rentang waktu, dan halaman detail berisi tabel _sebelum → sesudah_ per atribut (nilai translatable otomatis di-decode) serta metadata teknis (IP, user agent). Penulisan log dipusatkan lewat trait `App\Models\Concerns\Auditable` + `App\Support\AuditRegistry` pada model katalog, pesanan, promosi, konten, pelanggan, dan pengguna; transisi status pesanan dicatat oleh `OrderTransitionService` dengan event = state tujuan. Retensi log lama dipangkas otomatis oleh scheduler `activitylog:clean` (harian 04:30 WIB).

8. **Media Library (`AssetResource`, grup "Pusat Media")** — Pustaka aset terpusat untuk gambar & dokumen: unggah ke disk `public`/`r2`, ekstraksi metadata otomatis (MIME, dimensi, ukuran), thumbnail preview (GD, ≤400px), alt text bilingual, pencarian/filter tipe file, salin URL publik, serta penggantian file dengan pembersihan file lama. Aset yang masih dipakai (produk/koleksi/varian/galeri/banner/artikel/SEO, termasuk produk soft-deleted) tidak dapat dihapus (guard `AssetObserver`, berlaku juga untuk bulk delete). Komponen `MediaSource` memungkinkan setiap form banner/artikel/OG/produk memilih aset dari pustaka **atau** unggah baru; `AssetSelect::gallery()` reorderable menyimpan urutan lewat `product_assets.sort_order`. Otomasi `karima:cleanup-orphan-assets --days=30` menghapus aset tak terpakai secara terjadwal.

---

### D. Automasi Terjadwal (Laravel Scheduler) & Migrasi Data ETL

1. **`karima:cleanup-payment-receipts --days=30`** _(harian jam 03:00 WIB)_ — Menghapus file bukti transfer lama dari storage R2 dan mengosongkan path pada pesanan berstatus `paid`, `delivered`, atau `cancelled` yang berumur > 30 hari.
2. **`karima:sync-promotions`** _(setiap jam)_ — Menonaktifkan promosi yang sudah melewati `ends_at` dan menandai `is_cleaned_up = true`.
3. **`karima:migrate-vendure [--dry-run]`** — Skrip ETL idempotent dari PostgreSQL Vendure lama ke Laravel (termasuk konversi harga minor-unit `/ 100` dan normalisasi hash bcrypt Node.js `$2a$`/`$2b$` → `$2y$` agar user lama langsung bisa login tanpa reset password).
4. **`karima:verify-migration`** — Verifikasi parity jumlah record setiap entitas dan total omzet IDR antara DB Vendure dan DB Laravel.
5. **`activitylog:clean --force`** _(harian 04:30 WIB, retensi 365 hari)_ — Memangkas entri audit log yang lebih tua dari `config('activitylog.clean_after_days')` agar tabel `activity_log` tetap ringan.

---

## 3. Entity Relationship Diagram (ERD)

### 3.1 ERD Inti: Users, Katalog, Keranjang, Pesanan & Promosi

```mermaid
erDiagram
    users ||--o{ addresses : "has many"
    users ||--o| carts : "owns active"
    users ||--o{ orders : "places"
    users ||--o{ product_reviews : "writes"
    users ||--o{ wishlist_items : "saves"
    users ||--o{ passkeys : "authenticates"

    assets ||--o{ collections : "featured image"
    assets ||--o{ products : "featured image"
    assets ||--o{ product_variants : "variant image"
    assets ||--o{ product_assets : "gallery"

    collections ||--o{ collections : "parent / child"
    collections ||--o{ collection_product : "contains"
    products ||--o{ collection_product : "belongs to"
    products ||--o{ product_assets : "has gallery"
    products ||--o{ option_groups : "defines"
    option_groups ||--o{ option_values : "has"
    products ||--o{ product_variants : "has variants"
    product_variants ||--o{ option_value_product_variant : "configured by"
    option_values ||--o{ option_value_product_variant : "assigned to"

    facets ||--o{ facet_values : "has"
    facet_values ||--o{ facet_value_product : "tags"
    products ||--o{ facet_value_product : "tagged by"
    facet_values ||--o{ facet_value_product_variant : "tags"
    product_variants ||--o{ facet_value_product_variant : "tagged by"

    carts ||--o{ cart_items : "contains"
    product_variants ||--o{ cart_items : "added to"

    promotions ||--o{ orders : "applied to"
    orders ||--o{ order_items : "contains"
    products ||--o{ order_items : "referenced"
    product_variants ||--o{ order_items : "referenced"

    products ||--o{ product_reviews : "reviewed by"
    product_variants ||--o{ wishlist_items : "wishlisted"

    users {
        bigint id PK
        varchar name
        varchar role "admin | customer"
        varchar first_name
        varchar last_name
        varchar email UK
        varchar phone
        varchar rajaongkir_destination_id
        varchar locale "id | en"
        varchar password "bcrypt $2y$"
        boolean has_password
        timestamp email_verified_at
        varchar vendure_user_id UK
        varchar vendure_customer_id UK
    }

    addresses {
        bigint id PK
        bigint user_id FK
        varchar full_name
        varchar phone
        varchar street_line1
        varchar street_line2
        varchar city
        varchar province
        varchar postal_code
        varchar country_code
        varchar rajaongkir_destination_id
        boolean is_default_shipping
        boolean is_default_billing
    }

    assets {
        bigint id PK
        varchar vendure_id UK
        varchar name
        varchar disk "r2 | public"
        varchar source_path
        varchar preview_path
        varchar mime_type
        int width
        int height
        bigint file_size
    }

    collections {
        bigint id PK
        varchar vendure_id UK
        bigint parent_id FK
        varchar slug UK
        json name "id, en"
        json description "id, en"
        bigint featured_asset_id FK
        int sort_order
        boolean is_active
    }

    products {
        bigint id PK
        varchar vendure_id UK
        varchar slug UK
        json name "id, en"
        json description "id, en"
        bigint featured_asset_id FK
        int weight "grams"
        int length "cm"
        int width "cm"
        int height "cm"
        boolean is_enabled
        boolean is_featured
        timestamp deleted_at
    }

    product_variants {
        bigint id PK
        varchar vendure_id UK
        bigint product_id FK
        varchar sku UK
        json name "id, en"
        bigint price "IDR"
        bigint compare_at_price "IDR"
        int stock_on_hand
        boolean track_inventory
        int weight "grams override"
        int length
        int width
        int height
        bigint featured_asset_id FK
        boolean is_enabled
        timestamp deleted_at
    }

    facets {
        bigint id PK
        varchar vendure_id UK
        varchar code UK
        json name "id, en"
        boolean is_private
    }

    facet_values {
        bigint id PK
        varchar vendure_id UK
        bigint facet_id FK
        varchar code
        json name "id, en"
    }

    option_groups {
        bigint id PK
        varchar vendure_id UK
        bigint product_id FK
        varchar code
        json name "id, en"
    }

    option_values {
        bigint id PK
        varchar vendure_id UK
        bigint option_group_id FK
        varchar code
        json name "id, en"
    }

    promotions {
        bigint id PK
        varchar vendure_id UK
        varchar code UK
        varchar name
        text description
        varchar type "percentage_order | fixed_order | specific_products_fixed_item"
        bigint discount_value
        bigint min_order_amount
        json target_product_ids
        json target_facet_value_ids
        timestamp starts_at
        timestamp ends_at
        int usage_limit
        int usage_count
        boolean is_active
        boolean is_cleaned_up
    }

    carts {
        bigint id PK
        varchar session_id
        bigint user_id FK
        varchar coupon_code
        varchar rajaongkir_destination_id
        varchar shipping_courier
        varchar shipping_service
        bigint shipping_cost
        varchar shipping_etd
    }

    cart_items {
        bigint id PK
        bigint cart_id FK
        bigint product_variant_id FK
        int quantity
    }

    orders {
        bigint id PK
        varchar vendure_id UK
        varchar code UK "KRM-XXXXXXXXYYMMDDHHmm"
        bigint user_id FK
        varchar session_id
        varchar customer_email
        varchar customer_name
        varchar customer_phone
        varchar state "awaiting_payment | payment_submitted | paid | processing | shipped | delivered | cancelled"
        json shipping_address
        varchar shipping_courier
        varchar shipping_service
        varchar shipping_etd
        varchar shipping_tracking_number
        bigint subtotal
        bigint discount_total
        bigint shipping_total
        bigint grand_total
        varchar coupon_code
        bigint promotion_id FK
        varchar payment_method "bank_transfer"
        varchar payment_receipt_path
        varchar payment_receipt_disk
        timestamp payment_receipt_uploaded_at
        timestamp paid_at
        timestamp shipped_at
        timestamp delivered_at
        timestamp cancelled_at
        varchar cancel_reason
        timestamp placed_at
        varchar locale
        text notes
    }

    order_items {
        bigint id PK
        bigint order_id FK
        bigint product_id FK
        bigint product_variant_id FK
        varchar product_name
        varchar variant_name
        varchar sku
        bigint unit_price
        bigint discount_amount
        int quantity
        bigint line_total
        int weight
        varchar image_url
    }

    product_reviews {
        bigint id PK
        varchar vendure_id UK
        bigint product_id FK
        bigint user_id FK
        varchar author_name
        varchar summary
        text body
        int rating
        varchar state "pending | approved | rejected"
    }

    wishlist_items {
        bigint id PK
        bigint user_id FK
        bigint product_variant_id FK
    }
```

---

### 3.2 ERD CMS, Homepage, Engagement & Sistem

```mermaid
erDiagram
    collections ||--o{ featured_collections : "highlighted in"

    featured_collections {
        bigint id PK
        varchar vendure_id UK
        bigint collection_id FK
        int sort_order
        boolean is_active
    }

    hero_banners {
        bigint id PK
        varchar vendure_id UK
        bigint image_asset_id FK
        bigint mobile_image_asset_id FK
        bigint video_asset_id FK
        bigint mobile_video_asset_id FK
        varchar image_url
        varchar mobile_image_url
        varchar video_url
        varchar mobile_video_url
        varchar headline
        varchar subtitle
        varchar cta_text
        varchar cta_link
        boolean is_active
        int sort_order
    }

    promo_banners {
        bigint id PK
        varchar vendure_id UK
        varchar image_url
        varchar title
        text description
        varchar link_url
        boolean is_active
        int sort_order
        timestamp start_date
        timestamp end_date
    }

    popup_banners {
        bigint id PK
        varchar vendure_id UK
        varchar image_url
        varchar title
        text description
        varchar link_url
        boolean is_active
        timestamp start_date
        timestamp end_date
        varchar frequency "once_per_session | once_per_day | always"
        int delay
    }

    articles {
        bigint id PK
        varchar vendure_id UK
        varchar slug UK
        varchar title
        text excerpt
        text body
        varchar featured_image
        boolean is_published
        timestamp published_at
    }

    pages {
        bigint id PK
        varchar vendure_id UK
        varchar slug UK
        varchar title
        text body
        boolean is_published
    }

    site_settings {
        bigint id PK
        boolean under_construction
        timestamp countdown_date
        varchar bank_name
        varchar bank_account_number
        varchar bank_account_holder
        varchar admin_email
        varchar contact_whatsapp
    }

    newsletter_subscriptions {
        bigint id PK
        varchar email UK
        boolean is_verified
        timestamp verified_at
    }

    activity_log {
        bigint id PK
        varchar log_name
        text description
        varchar subject_type
        bigint subject_id
        varchar causer_type
        bigint causer_id
        json properties
        varchar event
    }
```

---

## 4. Ringkasan Tabel Pivot & Infrastruktur Laravel

Selain entitas utama di atas, skema database juga mencakup:

- **Tabel Pivot Katalog:** `product_assets`, `collection_product`, `facet_value_product`, `facet_value_product_variant`, `option_value_product_variant`.
- **Tabel Sistem & Autentikasi Laravel:** `password_reset_tokens`, `sessions`, `passkeys`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations`.

## 5. Alur Status Pesanan (Order State Machine)

```mermaid
stateDiagram-v2
    [*] --> awaiting_payment : Checkout dibuat (stok berkurang)
    awaiting_payment --> cancelled : Dibatalkan customer / admin / auto-expire (stok kembali)
    awaiting_payment --> payment_submitted : Customer unggah bukti transfer
    awaiting_payment --> paid : Admin verifikasi lunas langsung
    payment_submitted --> awaiting_payment : Admin tolak bukti transfer (unggah ulang)
    payment_submitted --> paid : Admin klik Verifikasi Lunas di Filament
    payment_submitted --> cancelled : Admin membatalkan (stok kembali)
    paid --> processing : Admin klik Mulai Proses / Kemas
    paid --> cancelled : Admin membatalkan (stok kembali, perlu refund)
    processing --> shipped : Admin input nomor resi wajib
    processing --> cancelled : Admin membatalkan (stok kembali, perlu refund)
    shipped --> delivered : Customer konfirmasi terima / Admin tandai selesai
    cancelled --> refunded : Admin tandai dana dikembalikan (jika sudah bayar)
```
