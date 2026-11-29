# Karima Syari — Panduan Deployment Dokploy & Cutover Production (Laravel 13)

Dokumen ini adalah runbook eksekusi untuk deploy [`karima-laravel`](/home/sandi/projects/karima-laravel) di **Dokploy** dan melakukan cutover dari **Vendure + Cloudflare Pages** dengan downtime minimal.

---

## 1. Persiapan Environment di Dokploy

Buat Docker Compose Application baru di Dokploy yang mengarah ke repository `karima-laravel` (menggunakan `docker-compose.yml` & `Dockerfile`), lalu isi environment variables berdasarkan `.env.example`:

- **App & URL:** `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://karimasyari.com`, `APP_KEY=base64:...`
- **Database Laravel Baru:** `DB_HOST=postgres_db`, `DB_DATABASE=karima_laravel`, `DB_USERNAME=postgres`, `DB_PASSWORD=<strong-password>`
- **Database Vendure Lama (Read-Only untuk ETL):** `VENDURE_DB_HOST`, `VENDURE_DB_PORT`, `VENDURE_DB_DATABASE`, `VENDURE_DB_USERNAME`, `VENDURE_DB_PASSWORD`
- **Redis & Queue:** `REDIS_CLIENT=phpredis`, `REDIS_HOST=redis`, `SESSION_DRIVER=redis`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`
- **Inertia SSR:** `INERTIA_SSR_ENABLED=true`, `INERTIA_SSR_URL=http://ssr:13714`
- **Cloudflare R2:** `FILESYSTEM_DISK=r2`, `R2_ACCOUNT_ID`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET_NAME`, `R2_PUBLIC_URL=https://media.karimasyari.com`
- **Brevo:** `MAIL_MAILER=brevo`, `BREVO_API_KEY`, `MAIL_FROM_ADDRESS=noreply@karimasyari.com`, `MAIL_FROM_NAME=Karima`, `ADMIN_EMAIL=info@karimasyari.com`
- **RajaOngkir:** `RAJAONGKIR_API_KEY`, `RAJAONGKIR_ORIGIN_ID=6186`
- **Cloudflare Tunnel:** `TUNNEL_TOKEN=<token-tunnel>`

---

## 2. Inisialisasi Staging & Dry-Run Migrasi Data

Jalankan di console container `app` pada environment **staging** (`staging.karimasyari.com`):

```bash
# 1. Jalankan schema migration Laravel
php artisan migrate --force

# 2. Dry-run ETL dari DB Vendure (tidak menulis perubahan ke DB)
php artisan karima:migrate-vendure --dry-run

# 3. Eksekusi migrasi data penuh (idempotent)
php artisan karima:migrate-vendure

# 4. Verifikasi 100% parity jumlah baris & total omzet IDR
php artisan karima:verify-migration

# 5. Buat / pastikan akun Admin Filament
php artisan tinker --execute="App\Models\User::updateOrCreate(['email' => 'info@karimasyari.com'], ['name' => 'Admin Karima', 'role' => App\Enums\UserRole::Admin, 'password' => 'GANTI_PASSWORD_KUAT', 'email_verified_at' => now()]);"

# 6. Optimasi cache production
php artisan optimize
```

### Checklist Smoke Test Staging

- [ ] Login ke `https://staging.karimasyari.com/admin` sebagai Admin & cek `KarimaStatsOverview` + daftar Produk & Order.
- [ ] Login ke storefront menggunakan **akun customer eksisting dari Vendure** (verifikasi hash bcrypt `$2a$`/`$2b$` → `$2y$` berhasil login tanpa reset password).
- [ ] Tes cari alamat & ongkir RajaOngkir di halaman Checkout.
- [ ] Tes checkout Bank Transfer → cek email `AwaitingPaymentMail` masuk via Brevo + Horizon.
- [ ] Tes upload bukti transfer → cek file masuk R2, email `AdminPaymentReceiptMail` terkirim, dan klik **Verifikasi Lunas** di Filament.
- [ ] Cek `https://staging.karimasyari.com/sitemap.xml` & view-source HTML (pastikan SSR merender konten HTML produk).

---

## 3. Eksekusi Cutover Production (Jam Sepi 01:00–03:00 WIB)

1. Aktifkan mode _Under Construction_ / maintenance sementara pada sistem lama (mencegah order baru saat sinkronisasi akhir).
2. Ambil backup penuh PostgreSQL Vendure (`pg_dump`).
3. Jalankan sinkronisasi final (aman dijalankan ulang karena idempotent):
    ```bash
    php artisan karima:migrate-vendure
    php artisan karima:verify-migration
    php artisan optimize
    php artisan horizon:terminate
    ```
4. Arahkan routing **Cloudflare Tunnel / DNS**:
    - `karimasyari.com` → container `app:8080` (menggantikan Cloudflare Pages)
    - `www.karimasyari.com` → redirect 301 ke `karimasyari.com`
    - `admin.karimasyari.com` → arahkan ke `karimasyari.com/admin` (atau langsung akses `/admin`)
    - Pastikan DNS **SPF, DKIM, DMARC Brevo** dan **CNAME `media.karimasyari.com` (R2)** **TIDAK DIUBAH**.
5. Purge Cloudflare Cache.
6. Lakukan smoke test langsung di production (browsing, checkout tes, cek Horizon `/horizon`, cek log error).

---

## 4. Rollback Plan (Standby 7–14 Hari)

- Jangan hapus container Vendure maupun project Cloudflare Pages lama selama 7–14 hari pertama.
- Jika ditemukan kendala kritikal saat cutover, cukup kembalikan routing DNS/Tunnel Cloudflare ke Cloudflare Pages + Vendure dalam < 2 menit.
