# Panduan Update dari GitHub di cPanel

Runbook singkat untuk menarik commit terbaru ke server staging
`/home/gamismus/staging.gamismuslimah.com`.

Dibuat: 8 Desember 2026. Commit acuan saat ditulis: `bec1cde`.

---

## Konteks: kenapa tombol Update from Remote gagal

Gejala: cPanel menampilkan **"The system could not contact the remote repository."**

Hasil diagnosa di server:

| Uji | Hasil | Arti |
|---|---|---|
| `git ls-remote origin HEAD` | `bec1cde...` | Git CLI bisa akses GitHub |
| `curl -sI https://github.com` | `HTTP/2 200` | Jaringan server sehat |
| `git status --short` | ada perubahan | Worktree kotor |

Kesimpulan: **jaringan dan autentikasi GitHub normal.** Penyebabnya bukan koneksi,
melainkan:

1. **Worktree kotor.** cPanel memakai `receive.denyCurrentBranch=updateInstead`.
   Mode ini menolak update kalau ada file yang belum di-commit. Tombol pull/deploy
   di UI ikut gagal.
2. **Metadata remote di cPanel basi.** cPanel menyimpan info remote di
   `~/.cpanel/datastore/vc_deploy.sqlite`. Record ini bisa tidak sinkron dengan
   repo yang di-clone lewat CLI.

Solusi: bersihkan worktree, lalu **pull lewat CLI** (terbukti jalan), dan
**Deploy HEAD Commit** dari UI (operasi lokal, tidak menyentuh jaringan).

---

## Langkah 1 — Backup perubahan di server

Jangan langsung buang. File `public/.htaccess` dan `public/robots.txt` di server
pernah diedit manual (kemungkinan untuk cPanel/LiteSpeed).

```bash
cd ~/staging.gamismuslimah.com
cp public/.htaccess ~/public.htaccess.server.bak
cp public/robots.txt ~/robots.txt.server.bak
git diff public/.htaccess public/robots.txt | tee ~/server-edits.diff | head -40
```

Periksa `~/server-edits.diff`. Kalau isinya penting (misalnya hardcoded
`ea-php83` atau aturan LiteSpeed), catat dulu. Langkah berikutnya akan menimpa
file itu dengan versi dari repo.

---

## Langkah 2 — Bersihkan worktree

```bash
cd ~/staging.gamismuslimah.com
rm -f public/error_log
git checkout -- public/.htaccess public/robots.txt
git status --short
```

Output `git status --short` **harus kosong**. Kalau masih ada baris lain,
berhenti dan periksa dulu — jangan lanjut ke Langkah 3.

`public/error_log` adalah log runtime PHP, bukan kode. Aman dihapus.

---

## Langkah 3 — Pull lewat CLI

```bash
cd ~/staging.gamismuslimah.com
git pull --ff-only origin main
git log --oneline -1
```

Harapan: commit terbaru tampil (minimal `bec1cde`).

`--ff-only` mencegah merge commit tak sengaja. Kalau pull ditolak karena
divergen, jangan paksa — laporkan dulu output errornya.

---

## Langkah 4 — Jalankan task deploy

Di cPanel: **Git™ Version Control** → **Deploy HEAD Commit** → klik.

Kalau tombol tetap disabled atau error, jalankan isi `.cpanel.yml` secara manual:

```bash
cd ~/staging.gamismuslimah.com
/usr/local/bin/php artisan filament:assets
[ -e public/storage ] || /usr/local/bin/php artisan storage:link
/usr/local/bin/php artisan cache:clear
/usr/local/bin/php artisan optimize
```

Catatan:

- PHP server ada di `/usr/local/bin/php` (versi 8.5.13).
- `rsync` tidak tersedia di server ini. Jangan pakai perintah itu.
- Migrasi database **tidak** dijalankan otomatis oleh deploy. Jalankan manual
  kalau ada migrasi baru.
- `public/storage` sudah berupa symlink absolut ke
  `/home/gamismus/staging.gamismuslimah.com/storage/app/public`, jadi task
  `storage:link` akan terlewati.

---

## Langkah 5 — Verifikasi

```bash
cd ~/staging.gamismuslimah.com
ls -la .htaccess
curl -sI https://staging.gamismuslimah.com/.env | head -1
curl -sI https://staging.gamismuslimah.com/ | head -1
```

Hasil yang diharapkan:

| Path | Status | Arti |
|---|---|---|
| `/.env` | `403` | File sensitif diblok `.htaccess` |
| `/` | `200` | Storefront tampil |

Terakhir, buka storefront di browser dengan **hard refresh** (Ctrl+Shift+R)
untuk memuat aset Vite terbaru.

---

## Troubleshooting

### Pull ditolak: `.cpanel.yml` atau `.htaccess` bertabrakan dengan file untracked

Gejala: `error: The following untracked working tree files would be overwritten by merge`.

Periksa dulu:

```bash
cd ~/staging.gamismuslimah.com
git clean -nd
```

`-n` adalah **dry-run**: hanya menampilkan daftar, tidak menghapus apa pun.
Setelah yakin file yang terdaftar memang tidak dibutuhkan, baru jalankan:

```bash
git clean -fd .htaccess .cpanel.yml
git pull --ff-only origin main
```

### Tombol Deploy HEAD Commit tidak aktif

Syarat cPanel: ada `.cpanel.yml` valid di repo, minimal satu branch, dan
worktree bersih. Cek ulang Langkah 2.

### Deploy gagal, perlu log

```bash
ls -t ~/.cpanel/logs/vc_*_git_deploy.log 2>/dev/null | head -3
```

Baca log paling baru. Log create repo ada di `vc_*_git_create.log`.

### Storefront tampil tetapi aset CSS/JS hilang

Aset Vite (`public/build/**`) **di-commit ke repo**, karena server tidak bisa
menjalankan `npm run build`. Kalau aset terlihat kosong:

```bash
cd ~/staging.gamismuslimah.com
ls public/build/assets | head
git status --short public/build
```

Kalau kosong, berarti build lokal belum di-commit. Build ulang di mesin lokal,
commit, push, lalu ulangi runbook ini.

---

## Peringatan keamanan

Repo ini berada **langsung di dalam docroot** (`staging.gamismuslimah.com`
adalah root repo). Artinya `.env`, `.git/`, `app/`, `vendor/`, dan
`storage/` secara fisik berada di bawah direktori yang dilayani web.

File `.htaccess` di root repo memblokir semua path sensitif dengan
deny-by-default. Namun ini **mitigasi sementara**: kalau `.htaccess` gagal
dibaca (misalnya salah konfigurasi LiteSpeed atau `AllowOverride None`),
seluruh `.env` terbuka.

Upgrade path: pindahkan core Laravel ke luar docroot, misalnya ke
`/home/gamismus/syari-laravel`, dan arahkan docroot subdomain ke folder
`public/`-nya. Lihat `DEPLOYMENT_AND_CUTOVER.md` bagian 3.
