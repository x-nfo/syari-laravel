# Git Workflow Harian

Panduan kerja Git untuk proyek Karima Laravel. Berlaku untuk kontributor manusia dan agent AI.

## Prinsip

1. `main` selalu deployable. Jangan commit langsung ke `main` untuk pekerjaan berisiko.
2. Satu commit = satu perubahan logis. Commit harus bisa di-revert sendiri.
3. Selalu cek `git status` sebelum commit dan sebelum push.
4. Jangan pernah `git push --force` ke `main`. Jangan `git reset --hard` pada commit yang sudah di-push tanpa konfirmasi.

## Alur Harian

### 1. Mulai dari `main` yang bersih

```bash
git checkout main
git pull --ff-only origin main
git status
```

Jika ada perubahan lokal yang belum di-commit, simpan dulu:

```bash
git stash push -u -m "wip: <ringkasan>"
```

### 2. Buat branch per fitur/fix

Pola nama:

| Tipe | Prefix | Contoh |
|------|--------|--------|
| Fitur | `feat/` | `feat/shipping-rate-cache` |
| Perbaikan | `fix/` | `fix/whatsapp-retry` |
| Refactor | `refactor/` | `refactor/rajaongkir-service` |
| Dokumentasi | `docs/` | `docs/workflow-git` |
| Chore/CI | `chore/` | `chore/bump-pest` |

```bash
git checkout -b feat/nama-singkat
```

### 3. Commit atomik

Periksa isi staging sebelum commit:

```bash
git status --short
git diff --staged
```

Format pesan (Conventional Commits, imperatif, tanpa titik di akhir subjek):

```
<type>(<scope>): <subjek singkat>

<alasan perubahan, apa yang rusak tanpa ini>
```

Contoh:

```
feat(shipping): cache RajaOngkir rates in DB with TTL

Adds a two-tier cache so checkout stops hitting the API on every request.
```

Aturan:
- `type` ∈ `feat|fix|refactor|perf|docs|style|test|chore|build|ci`.
- Satu commit jangan campur fitur dan perbaikan tak terkait.
- Jangan commit file yang hanya berubah karena format editor.

### 4. Cek `.gitignore` sebelum menambah file baru

```bash
git check-ignore -v <path>   # memastikan file memang diabaikan
git ls-files | grep -Ei '(^|/)\.env($|\.)|\.pem$|\.key$|\.sql$|\.dump$|\.log$'
```

Wajib diabaikan (sudah ada di `.gitignore`):

- `.env`, `.env.backup`, `.env.production`
- `node_modules/`, `vendor/`
- `storage/*.key`, `public/storage`, log
- file dump database dan arsip

Jika menemukan file sensitif sudah ter-commit, **jangan** langsung `git rm`. Rotasi kredensialnya dulu, lalu bersihkan riwayat dengan konfirmasi pemilik repo.

### 5. Sinkron dengan remote sebelum push

```bash
git fetch origin
git log --oneline HEAD..origin/main   # commit baru di remote
git log --oneline origin/main..HEAD   # commit lokal yang belum di-push
```

Jika `main` sudah bergerak, rebase branch fitur:

```bash
git rebase origin/main
```

Selesaikan konflik, lalu jalankan ulang test.

### 6. Jalankan test sebelum push

```bash
php artisan test
```

Push hanya jika test hijau. Untuk perubahan yang menyentuh config, jalankan dulu `php artisan config:clear` agar cache config lama tidak menutupi nilai baru.

### 7. Push dan buka Pull Request

```bash
git push -u origin feat/nama-singkat
```

Lalu buka PR ke `main`. Isi PR: ringkasan perubahan, cara menguji, dan risiko. Untuk perubahan kecil dan sudah direview, fast-forward merge boleh dilakukan pemilik repo.

Push langsung ke `main` hanya untuk hotfix darurat atau commit dokumentasi, dan tetap jalankan test.

### 8. Setelah merge

```bash
git checkout main
git pull --ff-only origin main
git branch -d feat/nama-singkat
git remote prune origin
```

## Cadangan Sebelum Operasi Berisiko

Sebelum push besar, rebase panjang, atau pembersihan riwayat:

```bash
git branch backup-before-<operasi>
```

Hapus branch cadangan setelah hasilnya terverifikasi:

```bash
git branch -D backup-before-<operasi>
```

## Larangan

- `git push --force` ke `main` atau branch bersama.
- `git reset --hard` pada commit yang sudah di-push.
- Commit `.env` asli, kunci privat, atau dump database.
- Commit `node_modules/`, `vendor/`, atau hasil build yang tidak di-track secara sengaja.
- Menggabungkan dua lockfile berbeda. Proyek ini memakai npm (`package-lock.json`); jangan commit `pnpm-lock.yaml` atau `yarn.lock` kecuali sudah pindah package manager secara resmi.

## Referensi

- `DEPLOYMENT_AND_CUTOVER.md` untuk alur deploy.
- `VERIFICATION_HARNESS.md` untuk cara verifikasi.
