# Karima Laravel — Autonomous Agent Verification Harness

Dokumen ini mendefinisikan **Autonomous Agent Verification Harness** di proyek `karima-laravel`: sistem gerbang verifikasi deterministik (_machine-readable_) yang memastikan setiap perubahan kode oleh agent maupun developer terbukti berjalan bersih sebelum dianggap selesai.

---

## 1. Perintah Cepat

| Perintah                                                                                        | Profil / Fungsi                                                                                | Kapan Dipakai                                              |
| :---------------------------------------------------------------------------------------------- | :--------------------------------------------------------------------------------------------- | :--------------------------------------------------------- |
| `composer verify:quick`                                                                         | `invariants`, `pint`, `phpstan`, `pest`, `typescript`                                          | Inner-loop cepat saat iterasi fitur                        |
| `composer verify`                                                                               | `full` (semua gate statis, test, lint frontend, TS, + build client; SSR hanya bila diaktifkan) | Sebelum menyatakan tugas selesai / sebelum commit          |
| `composer verify:fix`                                                                           | Auto-fix formatting (`pint` & `vp check --fix`) lalu verifikasi `full`                         | Memperbaiki formatting otomatis sekaligus memverifikasi    |
| `composer verify:live`                                                                          | `invariants` + `live-smoke` ke server lokal (`http://127.0.0.1:8000`)                          | Uji smoke HTTP nyata & deteksi error baru di `laravel.log` |
| `composer verify:json`                                                                          | Output JSON terstruktur langsung ke `stdout`                                                   | Konsumsi otomatis oleh autonomous agent / CI               |
| `php artisan karima:verify --only=invariants,pest`                                              | Jalankan gate spesifik saja                                                                    | Debugging terarah pada gate tertentu                       |
| `php artisan karima:verify --mode=all --url=http://127.0.0.1:8000`                              | Semua 8 gate termasuk live HTTP smoke                                                          | Validasi menyeluruh pra-deploy                             |
| `php artisan karima:verify-harness --mode=quick`                                                | Alias resmi `karima:verify`                                                                    | Dokumentasi cPanel / CI                                    |
| `php artisan karima:verify-harness --only=pest --db-connection=mysql --db-database=karima_test` | Jalankan Pest terhadap MySQL staging                                                           | Verifikasi kompatibilitas MySQL                            |

---

## 2. Daftar 8 Verification Gates

1. **`invariants`** — Guard arsitektur khusus Karima Laravel:
    - Tidak ada sisa debug helper (`dd()`, `dump()`, `ray()`) di `app/`.
    - Tidak ada _raw_ Eloquent Model di dalam return closure `Cache::remember(...)` (mencegah error `__PHP_Incomplete_Class` akibat `serializable_classes = false` di Laravel 13).
    - Tidak ada input URL teks `(R2)` lama di Filament resource (wajib `FileUpload`).
    - Symlink `public/storage` aktif.
    - Route inti Filament Admin & Storefront terdaftar bersih.
2. **`pint`** — Laravel Pint (`./vendor/bin/pint --test`).
3. **`phpstan`** — Larastan / PHPStan **Level 7** (`0 errors`).
4. **`pest`** — Seluruh automated test suite (Domain, Filament Admin, Mail, Storefront, Migration, Harness). Default SQLite in-memory; gunakan `--db-connection=mysql --db-database=<staging>` untuk menguji MySQL strict mode.
5. **`frontend-lint`** — Vite+ lint & formatting (`npm run check`).
6. **`typescript`** — TypeScript strict check (`tsc --noEmit`).
7. **`build-ssr`** — Build produksi client (`npm run build`). Jika `INERTIA_SSR_ENABLED=true`, gate juga menjalankan `npm run build:ssr` dan memeriksa `bootstrap/ssr/app.js`; pada cPanel (SSR nonaktif) hanya `public/build/manifest.json` yang diwajibkan.
8. **`live-smoke`** — Probe HTTP nyata ke `/id`, `/en`, `/id/collections/all`, `/id/contact`, `/sitemap.xml`, dan `/admin/login` (memastikan HTTP 200, marker konten valid, bebas halaman exception, dan **0 baris `.ERROR:` baru** di `storage/logs/laravel.log`).

---

## 3. Loop Mandiri Autonomous Agent (Self-Healing Protocol)

Setiap agent yang bekerja di repo ini wajib mengikuti siklus berikut:

1. **Edit** kode & tambahkan/perbarui test untuk perilaku yang diubah.
2. **Jalankan** `composer verify:quick` (atau `php artisan karima:verify --mode=quick --json`).
3. **Jika ada gate `failed`:** baca `diagnostics` dan `remediation_hint` pada laporan JSON (`storage/app/harness/last-run.json`), perbaiki akar masalahnya (jangan pernah menambahkan `@phpstan-ignore` atau melewati test), lalu ulangi langkah 2.
4. **Final Ship Gate:** jalankan `composer verify` (dan `composer verify:live` bila dev server aktif) sampai `passed: true` (`exit code 0`).
