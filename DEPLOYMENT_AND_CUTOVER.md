# Karima Syari — Runbook Deployment & Cutover cPanel Jagoan Hosting

Runbook ini menggantikan panduan Dokploy/Docker. Target produksi adalah **cPanel Shared Hosting Jagoan Hosting** dengan stack:

| Komponen          | Produksi                                                             |
| ----------------- | -------------------------------------------------------------------- |
| Web server        | LiteSpeed (PHP-FPM, bukan Node.js)                                   |
| PHP               | 8.3 / 8.4 (`pdo_mysql`, `intl`, `gd`/`imagick`, `zip`)               |
| Database aplikasi | MySQL 8.0+ / MariaDB 10.4+ (`utf8mb4`, strict mode)                  |
| Cache & session   | LiteSpeed Redis Cache Manager (`redis`)                              |
| Queue             | Database queue + cron cPanel, **tanpa** Horizon/Supervisor daemon    |
| Media             | Cloudflare R2 (`media.karimasyari.com`)                              |
| Bukti bayar       | Disk lokal privat (`storage/app/private`)                            |
| Frontend          | Inertia + React CSR, build dilakukan di lokal, **tanpa** Node.js SSR |
| Email             | Brevo API transport                                                  |

```
Cloudflare (DNS + proxy)
        │
        ▼
LiteSpeed cPanel ── PHP-FPM ──► /home/<user>/syari-laravel (Laravel core)
        │                              ├── MySQL (data)
   public_html                         ├── LiteSpeed Redis (cache/session)
   (index.php, build/)                 ├── Cloudflare R2 (media)
        │                              └── Brevo API (email)
        └── cron: schedule:run + queue:work
```

> **Aturan penting:** jangan pernah menaruh `.env`, `vendor/`, `storage/`, atau source `app/` di dalam `public_html`. Hanya isi folder `public/` yang boleh berada di document root.

---

## 0. Prasyarat Operasional

Siapkan sebelum cutover:

- [ ] Akses **cPanel** (File Manager, Terminal/SSH, Cron Jobs, MySQL Databases, MultiPHP Manager).
- [ ] Akses **Cloudflare** (DNS zone `karimasyari.com`, halaman Pages lama, R2 bucket).
- [ ] PostgreSQL Vendure masih hidup dan kredensial read-only tersedia.
- [ ] Kredensial **Brevo API**, **R2**, **RajaOngkir**, dan **Fonnte/WhatsApp**.
- [ ] Repo `syari-laravel` sudah berisi perubahan kompatibilitas MySQL (lihat `php artisan test` di bagian 10).

Salin `.env.example` menjadi `.env` di server, lalu isi nilai produksi. Jangan commit `.env`.

---

## 1. Build Frontend di Lokal (wajib sebelum upload)

Node.js **tidak dijalankan di cPanel**. Build dilakukan di mesin lokal/CI, lalu hasilnya diunggah.

```bash
cd syari-laravel

# Gunakan Node 22+ dan lockfile yang sama dengan repo
npm ci

# Build client-side (manifest + assets)
npm run build

# Opsional, hanya jika suatu saat SSR diaktifkan:
# npm run build:ssr
```

Artefak yang harus ikut ter-deploy:

- `public/build/` — seluruh isi folder build Vite beserta `manifest.json`.
- File statis lain di `public/` (`favicon.ico`, `favicon.svg`, `apple-touch-icon.png`, `robots.txt`).

Karena `INERTIA_SSR_ENABLED=false`, `bootstrap/ssr/` tidak perlu dijalankan dan tidak perlu Node.js di server. SEO tetap dirender server-side dari `resources/views/app.blade.php` (title, meta description, canonical, Open Graph, Twitter Card).

---

## 2. Konfigurasi PHP & Redis di cPanel

### 2.1 Select PHP Version

cPanel → **MultiPHP Manager** → pilih domain `karimasyari.com`:

- PHP **8.3** atau **8.4**.
- Ekstensi wajib: `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`, `curl`, `intl`, `gd` atau `imagick`, `zip`, `exif`, `sodium`.
- Ekstensi opsional: `redis` (jika tersedia; jika tidak, gunakan `REDIS_CLIENT=predis`).

Cek dari Terminal:

```bash
php -v
php -m | grep -E 'pdo_mysql|intl|gd|imagick|zip|redis'
```

Jika `php` CLI masih versi lama, gunakan binary EA-PHP secara eksplisit, misalnya:

```bash
/opt/cpanel/ea-php83/root/usr/bin/php -v
```

Gunakan path binary yang sama di cron job.

### 2.2 PHP Limits (cPanel → MultiPHP INI Editor)

Rekomendasi minimum:

```ini
memory_limit = 512M
max_execution_time = 300
max_input_time = 300
post_max_size = 64M
upload_max_filesize = 64M
max_input_vars = 5000
```

### 2.3 LiteSpeed Redis Cache Manager

cPanel → **LiteSpeed Redis Cache Manager** (atau **Redis Manager**):

1. Aktifkan Redis untuk domain `karimasyari.com`.
2. Catat koneksi yang tersedia:
    - TCP: `127.0.0.1:6379`
    - Unix socket: misalnya `/home/<user>/.redis/redis.sock`
3. Jika memakai socket, isi `.env`:

```dotenv
REDIS_CLIENT=predis
REDIS_PATH=/home/<user>/.redis/redis.sock
```

Jika memakai TCP:

```dotenv
REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=null
```

`REDIS_CLIENT=phpredis` boleh dipakai bila ekstensi `redis` aktif; `predis` adalah fallback murni PHP yang paling aman di shared hosting.

Uji koneksi:

```bash
php -r 'require "vendor/autoload.php"; $c = new Predis\Client(["scheme" => "unix", "path" => "/home/<user>/.redis/redis.sock"]); echo $c->ping(), PHP_EOL;'
```

Atau via Laravel:

```bash
php artisan tinker --execute="Cache::put('health', 'ok', 60); echo Cache::get('health');"
```

---

## 3. Struktur Folder di cPanel

Rekomendasi penempatan (Laravel core di luar document root):

```text
/home/<user>/
├── syari-laravel/              # Laravel core (JANGAN di public_html)
│   ├── app/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   ├── resources/
│   ├── routes/
│   ├── storage/                # private receipts, logs, framework cache
│   ├── vendor/
│   ├── artisan
│   ├── composer.json
│   └── .env                    # permission 600
└── public_html/                # document root domain
    ├── index.php               # diubah menunjuk ke ../syari-laravel
    ├── .htaccess
    ├── build/                  # hasil npm run build
    ├── favicon.ico
    ├── favicon.svg
    ├── apple-touch-icon.png
    └── robots.txt
```

### 3.1 Upload /clone Laravel core

Via **Terminal cPanel**:

```bash
cd /home/<user>
git clone <repo-url> syari-laravel
cd syari-laravel
cp .env.example .env
php artisan key:generate
```

Atau gunakan cPanel → **Git Version Control**:

1. Create repository → clone ke `/home/<user>/syari-laravel`.
2. Pull branch produksi.
3. Jalankan `composer install` dari Terminal.

### 3.2 Pindahkan isi `public/` ke `public_html`

```bash
cd /home/<user>
cp -a syari-laravel/public/. public_html/
```

Lalu edit `public_html/index.php` agar path benar:

```php
<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Path ke Laravel core di luar public_html
require __DIR__.'/../syari-laravel/vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__.'/../syari-laravel/bootstrap/app.php';

$app->handleRequest(Request::capture());
```

Pastikan tidak ada `.env` atau folder `storage/` di `public_html`.

### 3.3 `.htaccess` LiteSpeed

Buat `public_html/.htaccess`:

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>

# Jangan layani file sensitif jika tidak sengaja terunggah
<FilesMatch "^\.env|composer\.(json|lock)|artisan$">
    Require all denied
</FilesMatch>
```

Untuk aset yang di-serve langsung LiteSpeed, biarkan `build/` dan file statis di `public_html`. Jika memakai `public/storage` lokal:

```bash
ln -s /home/<user>/syari-laravel/storage/app/public /home/<user>/public_html/storage
```

Namun media produksi memakai R2, jadi symlink ini hanya untuk fallback.

### 3.4 Permission

```bash
cd /home/<user>/syari-laravel
find storage bootstrap/cache -type d -exec chmod 775 {} \;
find storage bootstrap/cache -type f -exec chmod 664 {} \;
chmod 600 .env
```

Jangan gunakan `chmod -R 777`.

### 3.5 Deploy berikutnya

Jika memakai cPanel Git Version Control, tambahkan `.cpanel.yml` di repo:

```yaml
---
deployment:
    tasks:
        - export DEPLOYPATH=/home/<user>/syari-laravel
        - export PUBLICPATH=/home/<user>/public_html
        - /bin/cp -a public/. $PUBLICPATH/
        - cd $DEPLOYPATH && /opt/cpanel/ea-php83/root/usr/bin/php artisan migrate --force
        - cd $DEPLOYPATH && /opt/cpanel/ea-php83/root/usr/bin/php artisan optimize
```

Sesuaikan user dan path PHP. Untuk build frontend, jalankan `npm run build` di lokal lalu commit `public/build` **hanya jika** kebijakan repo mengizinkannya; jika tidak, upload folder build via File Manager.

---

## 4. Install Dependency & Inisialisasi Database

### 4.1 Buat database MySQL

cPanel → **MySQL Databases**:

1. Buat database, misalnya `karima_prod`.
2. Buat user, misalnya `karima_app`, dengan password kuat.
3. Add user ke database dengan **ALL PRIVILEGES**.
4. Catat nama lengkap yang biasanya berprefix, misalnya `<user>_karima_prod` dan `<user>_karima_app`.

Pastikan charset `utf8mb4` dan collation `utf8mb4_unicode_ci`. Skema aplikasi sudah kompatibel dengan MySQL 8/MariaDB 10.4 strict mode (`ONLY_FULL_GROUP_BY`, `STRICT_TRANS_TABLES`).

### 4.2 Isi `.env`

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://karimasyari.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=<user>_karima_prod
DB_USERNAME=<user>_karima_app
DB_PASSWORD=<password-kuat>

SESSION_DRIVER=redis
CACHE_STORE=redis
QUEUE_CONNECTION=database
REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379

FILESYSTEM_DISK=r2
PAYMENT_RECEIPT_DISK=local
INERTIA_SSR_ENABLED=false
TRUSTED_PROXIES=*

MAIL_MAILER=brevo
BREVO_API_KEY=<kunci-brevo>
```

Koneksi `vendure` (PostgreSQL) hanya untuk ETL dan **bukan** koneksi default aplikasi.

### 4.3 Composer & migrasi

```bash
cd /home/<user>/syari-laravel

# Composer shared hosting kadang butuh memory lebih
php -d memory_limit=512M /usr/local/bin/composer install \
    --no-dev --optimize-autoloader --no-interaction

php artisan migrate --force
php artisan db:seed --class=RbacSeeder --force
php artisan storage:link
```

Jika `composer` tidak tersedia di PATH, gunakan path dari `which composer` atau upload `vendor/` hasil `composer install --no-dev` dari lokal (pastikan versi PHP sama).

Buat akun admin Filament:

```bash
php artisan tinker --execute="App\Models\User::updateOrCreate(
    ['email' => 'info@karimasyari.com'],
    [
        'name' => 'Admin Karima',
        'role' => App\Enums\UserRole::Admin,
        'password' => 'GANTI_PASSWORD_KUAT',
        'email_verified_at' => now(),
    ],
);"
```

---

## 5. ETL Vendure PostgreSQL → MySQL cPanel

ETL membaca dari koneksi `vendure` (PostgreSQL, read-only) dan menulis ke koneksi default MySQL.

### Opsi A — jalankan dari cPanel (Vendure dapat diakses publik)

1. Di PostgreSQL Vendure, buat user read-only dan izinkan IP cPanel:

```sql
CREATE ROLE karima_etl LOGIN PASSWORD '<password-readonly>';
GRANT CONNECT ON DATABASE backend_vendure TO karima_etl;
GRANT USAGE ON SCHEMA public TO karima_etl;
GRANT SELECT ON ALL TABLES IN SCHEMA public TO karima_etl;
ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT ON TABLES TO karima_etl;
```

2. Isi `.env` server:

```dotenv
VENDURE_DB_CONNECTION=vendure
VENDURE_DB_HOST=<host-postgres-vendure>
VENDURE_DB_PORT=5432
VENDURE_DB_DATABASE=backend_vendure
VENDURE_DB_USERNAME=karima_etl
VENDURE_DB_PASSWORD=<password-readonly>
VENDURE_DB_SCHEMA=public
VENDURE_DB_SSLMODE=require
```

3. Jalankan:

```bash
cd /home/<user>/syari-laravel

# Uji koneksi & dry-run (rollback di akhir)
php artisan karima:migrate-vendure --dry-run

# Migrasi penuh (idempotent, aman diulang)
php artisan karima:migrate-vendure

# Verifikasi parity jumlah baris & total omzet IDR
php artisan karima:verify-migration
```

### Opsi B — jalankan dari mesin yang punya akses ke kedua database

Jika cPanel tidak bisa membuka koneksi ke PostgreSQL Vendure, aktifkan **Remote MySQL** di cPanel (whitelist IP mesin ETL), lalu dari mesin tersebut:

```bash
# .env sementara di mesin ETL:
# DB_CONNECTION=mysql, DB_HOST=<IP cPanel>, DB_DATABASE=<user>_karima_prod
# VENDURE_DB_* mengarah ke PostgreSQL lokal
php artisan karima:migrate-vendure
php artisan karima:verify-migration
```

Setelah selesai, cabut akses Remote MySQL dan hapus `.env` sementara.

### Catatan ETL

- Command bersifat idempotent; aman dijalankan ulang saat cutover final.
- Hash password bcrypt Vendure (`$2a$`/`$2b$`) dinormalisasi agar customer lama bisa login tanpa reset.
- Verifikasi wajib membandingkan jumlah produk, varian, order, pelanggan, dan total omzet dalam IDR.
- Jika source hanya dapat diakses via SSH tunnel, buat tunnel lokal lalu arahkan `VENDURE_DB_HOST=127.0.0.1`.

---

## 6. Cron Jobs cPanel

cPanel → **Cron Jobs** → Add New Cron Job. Gunakan path PHP yang benar (contoh di bawah untuk EA-PHP 8.3).

### 6.1 Scheduler Laravel — setiap menit

```cron
* * * * * /opt/cpanel/ea-php83/root/usr/bin/php /home/<user>/syari-laravel/artisan schedule:run >> /home/<user>/syari-laravel/storage/logs/scheduler.log 2>&1
```

### 6.2 Queue worker — setiap menit, berhenti saat kosong

```cron
* * * * * /opt/cpanel/ea-php83/root/usr/bin/php /home/<user>/syari-laravel/artisan queue:work --stop-when-empty --tries=3 --max-time=50 >> /home/<user>/syari-laravel/storage/logs/queue.log 2>&1
```

Kenapa konfigurasi ini aman di shared hosting:

- `--stop-when-empty` membuat worker keluar setelah antrean kosong (tidak ada daemon permanen).
- `--max-time=50` mencegah dua worker berjalan bersamaan melewati menit berikutnya.
- `--tries=3` membatasi retry sebelum masuk `failed_jobs`.
- Tidak ada Horizon/Supervisor yang perlu hidup terus-menerus.

Jika ingin mencegah overlap secara eksplisit dan `flock` tersedia:

```cron
* * * * * flock -n /tmp/karima-queue.lock /opt/cpanel/ea-php83/root/usr/bin/php /home/<user>/syari-laravel/artisan queue:work --stop-when-empty --tries=3 --max-time=50 >> /home/<user>/syari-laravel/storage/logs/queue.log 2>&1
```

Setelah deploy, restart worker lama (jika ada):

```bash
php artisan queue:restart
```

Cek antrean:

```bash
php artisan queue:monitor default --max=100
php artisan tinker --execute="echo DB::table('jobs')->count();"
```

---

## 7. Cloudflare R2 & Bukti Pembayaran

### 7.1 R2

1. Buat bucket R2, misalnya `karima-media`.
2. Buat API token dengan akses Object Read & Write pada bucket tersebut.
3. Hubungkan custom domain `media.karimasyari.com` ke bucket (CNAME R2).
4. Isi `.env`:

```dotenv
FILESYSTEM_DISK=r2
R2_ACCOUNT_ID=<account-id>
R2_ACCESS_KEY_ID=<access-key>
R2_SECRET_ACCESS_KEY=<secret-key>
R2_BUCKET_NAME=karima-media
R2_PUBLIC_URL=https://media.karimasyari.com
```

5. Uji upload dari Filament (Asset Library / Banner) dan pastikan URL publik membuka gambar.
6. Jalankan pembersihan aset yatim bila perlu:

```bash
php artisan karima:cleanup-orphan-assets --dry-run
```

### 7.2 Bukti bayar

Bukti transfer **tidak boleh** masuk R2 publik. Biarkan:

```dotenv
PAYMENT_RECEIPT_DISK=local
```

File tersimpan di `storage/app/private` dan diunduh melalui route admin yang berotorisasi. Jangan menambahkan symlink publik ke folder ini.

### 7.3 Brevo & DNS email

- `MAIL_MAILER=brevo`, isi `BREVO_API_KEY`.
- Jangan mengubah record **MX, SPF, DKIM, DMARC** Brevo saat cutover.
- Verifikasi domain di Brevo tetap aktif.
- Email transaksional dikirim oleh queue database; pastikan cron queue berjalan.

---

## 8. Cutover DNS Cloudflare

Lakukan pada jam sepi (01:00–03:00 WIB) setelah staging lolos smoke test.

### 8.1 Sebelum cutover (H-1)

- [ ] Turunkan TTL record yang akan diubah menjadi **300 detik** (5 menit).
- [ ] Ambil backup database MySQL staging dan PostgreSQL Vendure (`pg_dump`).
- [ ] Pastikan `APP_URL=https://karimasyari.com` dan SSL origin aktif (AutoSSL).
- [ ] Pastikan Cloudflare SSL/TLS mode **Full (strict)**.
- [ ] Catat IP origin hosting dari cPanel (Shared IP / A record sementara).

### 8.2 Saat cutover

1. Aktifkan maintenance/under-construction pada toko lama.
2. Sinkronisasi final:

```bash
cd /home/<user>/syari-laravel
php artisan down --render="errors::503"
php artisan karima:migrate-vendure
php artisan karima:verify-migration
php artisan optimize
php artisan up
```

3. Di Cloudflare DNS:
    - `karimasyari.com` → **A** ke IP hosting Jagoan Hosting, **Proxied**.
    - `www` → **CNAME** `karimasyari.com`, **Proxied** (atau redirect 301).
    - Hapus/lepaskan custom domain `karimasyari.com` dari project **Cloudflare Pages** lama, tetapi **jangan hapus project** (untuk rollback).
4. **Jangan mengubah**:
    - CNAME `media` → R2 (`media.karimasyari.com`).
    - MX, SPF, DKIM, DMARC Brevo.
    - Record verifikasi domain lain yang tidak terkait hosting.
5. Purge Cloudflare Cache untuk `karimasyari.com/*`.
6. Uji dari jaringan luar (mobile data) agar tidak terkena cache lokal.

### 8.3 Rollback (< 5 menit)

Jika ada kegagalan kritikal:

1. Arahkan kembali `karimasyari.com` dan `www` ke project Cloudflare Pages lama.
2. Aktifkan kembali toko lama.
3. Jangan hapus database MySQL baru atau file R2; keduanya diperlukan untuk investigasi.
4. Perbaiki di staging, ulangi cutover.

---

## 9. Optimasi & Verifikasi Pasca-Deploy

Jalankan berurutan:

```bash
cd /home/<user>/syari-laravel

php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
php artisan optimize

# Cek tidak ada query PostgreSQL tersisa
grep -rn "AS TEXT\|ILIKE\|::jsonb\|IS TRUE\|IS FALSE" app database routes tests || true

# Route & halaman
php artisan route:list --except-vendor
curl -I https://karimasyari.com
curl -I https://karimasyari.com/id
curl -I https://karimasyari.com/sitemap.xml
```

Catatan: `route:cache` membutuhkan seluruh route serializable. Jika ada closure route yang gagal, gunakan `php artisan route:list` untuk menemukan penyebabnya. `config:cache` dan `view:cache` wajib bersih tanpa error.

### 9.1 Smoke test manual

- [ ] `https://karimasyari.com/id` tampil, CSS/JS build termuat, tidak ada mixed content.
- [ ] View-source memuat `<title>`, `<meta name="description">`, `og:title`, `og:description`, `og:image`, `og:url` dari server.
- [ ] `/admin/login` dapat diakses dan login admin berhasil.
- [ ] Customer Vendure lama dapat login tanpa reset password.
- [ ] Cari produk di storefront (query `search` memakai `CAST(name AS CHAR)`).
- [ ] Checkout → ongkir RajaOngkir → order bank transfer dibuat.
- [ ] Upload bukti transfer → file masuk `storage/app/private`, email admin terkirim.
- [ ] Verifikasi pembayaran di Filament → status order berubah.
- [ ] Gambar produk/banner berasal dari `media.karimasyari.com`.
- [ ] `sitemap.xml` dan `robots.txt` benar.
- [ ] Email Brevo masuk (bukan spam), cek header SPF/DKIM.
- [ ] Cron queue memproses job: cek `storage/logs/queue.log` dan tabel `jobs` kosong.
- [ ] `storage/logs/laravel.log` tidak berisi ERROR baru.

### 9.2 Verifikasi otomatis

Di staging (bukan produksi), dengan database MySQL staging:

```bash
cd /home/<user>/syari-laravel

# Test suite pada MySQL strict mode
DB_CONNECTION=mysql \
DB_HOST=127.0.0.1 \
DB_PORT=3306 \
DB_DATABASE=<user>_karima_staging \
DB_USERNAME=<user>_karima_staging \
DB_PASSWORD=<password> \
php artisan test

# Harness lengkap (alias resmi: karima:verify-harness)
php artisan karima:verify-harness --mode=full

# Atau command aslinya
php artisan karima:verify --mode=full
```

Jangan menjalankan `php artisan test` terhadap database produksi: `RefreshDatabase` akan mengosongkan data. Gunakan database staging terpisah.

---

## 10. Troubleshooting

| Gejala                   | Penyebab umum                                                               | Tindakan                                                                                  |
| ------------------------ | --------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| 500 setelah upload       | `storage/`/`bootstrap/cache` tidak writable, `.env` salah, `APP_KEY` kosong | Cek permission 775/664, `php artisan key:generate`, `storage/logs/laravel.log`            |
| Halaman blank/aset 404   | `public/build` belum diunggah atau `manifest.json` hilang                   | Upload ulang hasil `npm run build`, cek `public_html/build/manifest.json`                 |
| 419 Page Expired         | `SESSION_DOMAIN`, cookie secure, atau trusted proxy salah                   | Pastikan `APP_URL=https://...`, `TRUSTED_PROXIES=*`, `SESSION_DOMAIN=null`                |
| Redis connection refused | Socket/TCP salah, password, ekstensi tidak ada                              | Cek `REDIS_PATH`/`REDIS_HOST`, `REDIS_CLIENT=predis`, uji `Cache::put`                    |
| `Index key too long`     | MySQL lama dengan limit 767 byte                                            | Set `DB_LEGACY_INDEX_LIMIT=true` **hanya** di host lama; MySQL 8/MariaDB 10.4 tidak perlu |
| Queue tidak jalan        | Cron path PHP salah, `QUEUE_CONNECTION` bukan database, worker error        | Cek `storage/logs/queue.log`, `php artisan queue:work --once`, path binary cron           |
| Email tidak terkirim     | Brevo key salah, queue macet, DNS SPF/DKIM                                  | Cek `MAIL_MAILER=brevo`, `jobs`/`failed_jobs`, log Brevo                                  |
| Gambar R2 403            | Token/bucket/CORS/custom domain salah                                       | Uji `Storage::disk('r2')->put()`, cek R2 API token dan CNAME `media`                      |
| ETL gagal konek PG       | IP cPanel tidak di-whitelist, SSL mode                                      | Buka remote PG terbatas, coba `VENDURE_DB_SSLMODE=require`, atau Opsi B                   |
| Mixed content            | `APP_URL` masih http / proxy header tidak dipercaya                         | Set `APP_URL=https://karimasyari.com`, `TRUSTED_PROXIES=*`, purge cache                   |
| `route:cache` gagal      | Route closure tidak serializable                                            | Gunakan controller route; cek `php artisan route:list`                                    |

---

## 11. Checklist Go-Live

- [ ] `.env` produksi lengkap, `APP_DEBUG=false`, `APP_ENV=production`.
- [ ] `php artisan migrate --force` sukses di MySQL.
- [ ] ETL `karima:migrate-vendure` + `karima:verify-migration` sukses.
- [ ] `config:cache`, `route:cache`, `view:cache`, `event:cache` bersih.
- [ ] Cron scheduler & queue aktif setiap menit.
- [ ] R2 upload & public URL bekerja; bukti bayar tetap private.
- [ ] Brevo email terkirim; DNS email tidak berubah.
- [ ] Cloudflare A record mengarah ke hosting; Pages lama masih tersedia untuk rollback.
- [ ] Smoke test storefront, admin, checkout, upload bukti, dan sitemap lulus.
- [ ] Tidak ada `AS TEXT`/`ILIKE`/`::jsonb` tersisa di codebase.
