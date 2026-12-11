# Rencana Pengujian Penerimaan Pengguna (User Acceptance Testing / UAT)
**Aplikasi:** Karima Syari E-Commerce (`karima-laravel`)  
**Stack:** Laravel 12, Inertia.js + React, Filament Admin Panel, RajaOngkir (Komerce), Brevo (Email), Fonnte (WhatsApp), Cloudflare R2 / Local Storage  
**Lingkup Dokumen:** Pengujian End-to-End berdasarkan inspeksi aktual kode repositori (`routes/`, `app/Http/Controllers/`, `app/Services/`, `app/Filament/`, `app/Listeners/`, `database/migrations/`, `resources/js/`).

---

## 1. Catatan & Temuan Pra-UAT (Gap, Batasan & Edge-Case Kode)

Sebelum UAT dijalankan, berikut temuan faktual dari inspeksi kode yang perlu diketahui oleh tim QA, Developer, dan Stakeholder agar tidak terjadi salah ekspektasi saat pengujian:

1. **Metode Pembayaran Hanya Transfer Bank Manual (`BankTransferService`)**
   - Tidak terdapat integrasi payment gateway otomatis (Midtrans/Xendit/QRIS) di dalam repositori. Seluruh checkout menggunakan metode Transfer Bank manual (default konfigurasi: BSI) dengan unggah bukti transfer (JPG, PNG, WEBP, PDF maksimal 5 MB, maksimal 3 kali percobaan unggah per pesanan).
2. **Notifikasi WhatsApp (Fonnte) Hanya Terkirim ke Admin**
   - `WhatsAppService` hanya dipanggil oleh listener `SendAdminPaymentReceiptWhatsApp` saat event `PaymentReceiptUploaded` terjadi (dan hanya jika toggle `whatsapp_notifications_enabled` aktif serta `admin_whatsapp` terisi di `SiteSettingsPage` atau `.env`).
   - **Tidak ada** pengiriman pesan WhatsApp ke nomor HP pelanggan saat pesanan dibuat, dibayar, atau dikirim. Seluruh notifikasi ke pelanggan dikirim melalui **Email** (via antrean/queue Brevo/SMTP).
3. **Keranjang Tamu (Guest Cart) Belum Otomatis Digabung Saat Login**
   - Method `CartService::mergeGuestCartIntoUser()` tersedia di `app/Services/CartService.php`, tetapi belum dipanggil pada event `Login` atau konfigurasi `FortifyServiceProvider`.
   - Dampaknya: jika pengguna menambahkan produk ke keranjang sebagai guest lalu melakukan login, keranjang tamu tidak otomatis berpindah ke keranjang akun.
4. **Pelacakan Pesanan Tamu Hanya Menggunakan Kode Pesanan + Email**
   - `OrderTrackingController::lookup()` hanya menerima kombinasi `order_code` dan `email` (tidak mendukung pencarian menggunakan nomor HP ataupun magic link tanpa verifikasi).
   - Pesanan yang dibuat oleh akun berpassword (`user.has_password === true`) tidak dapat dibuka melalui halaman `/track-order` dan mengharuskan pengguna untuk login terlebih dahulu.
5. **Penyensoran Data Sensitif (PII Masking) pada Tautan Bertanda Tangan (`Signed URL`)**
   - Pada `CheckoutController::formatOrder()`, jika halaman konfirmasi dibuka tanpa kepemilikan sesi atau akun (`OrderAccessService::mayManage() === false`), field `customer_name`, `customer_email`, `customer_phone`, `shipping_address`, dan `payment_receipt_url` dikembalikan sebagai `null`, serta tombol aksi (`can_cancel`, `can_upload_receipt`, `can_confirm_delivery`) dinonaktifkan.
6. **Batas Pesanan Belum Dibayar (`MAX_ACTIVE_UNPAID_ORDERS = 3`)**
   - `CheckoutService::placeOrder()` membatasi maksimal 3 pesanan aktif berstatus `awaiting_payment` yang belum kedaluwarsa per akun/sesi/email tamu.
7. **Pembatalan Pesanan oleh Pelanggan Terbatas pada Status `awaiting_payment`**
   - Sesuai `OrderState::canBeCancelledByCustomer()`, pelanggan hanya dapat membatalkan pesanan sebelum mengunggah bukti transfer. Setelah status menjadi `payment_submitted` ke atas, pembatalan hanya dapat dilakukan melalui Panel Admin.
8. **Ketergantungan Queue Worker & Scheduler**
   - Seluruh email transaksional (`ShouldQueueAfterCommit`) dan pesan WhatsApp admin berjalan secara asinkron melalui Laravel Queue, sedangkan pengingat pembayaran (`karima:send-payment-reminders`) dan pembatalan otomatis pesanan kedaluwarsa (`karima:expire-unpaid-orders`) bergantung pada penjadwalan (`cron`/scheduler).

---

## 2. Skenario Pengujian per Modul

### Modul 1: Katalog, Beranda & Pencarian Produk

| ID | Skenario Pengujian | Prasyarat (Preconditions) | Langkah Pengujian (Test Steps) | Data Uji (Test Data) | Hasil yang Diharapkan (Expected Result) | Status | Catatan Tester |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| `UAT-CAT-001` | **[Positif]** Pemuatan halaman Beranda & aset media (R2/Storage) | Terdapat Hero Banner, Promo Banner, Featured Collection, Produk aktif, Flash Sale/Artikel | 1. Buka URL `/id` (dan `/en`).<br>2. Periksa hero banner (gambar/video desktop & mobile), promo banner, popup banner, koleksi unggulan, produk unggulan, dan artikel terbaru. | Locale: `id` dan `en` | Seluruh elemen tampil tanpa gambar pecah (*broken image*), URL gambar/video mengarah ke R2 (`media.karimasyari.com`) atau `/storage/...`, serta teks mengikuti bahasa yang dipilih. | `[ ] Pass / [ ] Fail` | |
| `UAT-CAT-002` | **[Positif]** Daftar produk koleksi & filter kategori, warna, ukuran, harga | Terdapat produk aktif dengan varian warna, ukuran, dan harga bervariasi | 1. Buka `/id/collections/all` atau `/id/collections/{slug}`.<br>2. Pilih filter warna, ukuran, dan isi `min_price` / `max_price`.<br>3. Ubah urutan (*sort*) ke `price_asc` dan `price_desc`. | `colors`, `sizes`, `min_price=100000`, `max_price=500000`, `sort=price_asc` | Daftar produk terfilter sesuai kombinasi warna, ukuran, dan rentang harga. Urutan harga tampil sesuai pilihan (`Termurah` / `Termahal` / `Terbaru`). | `[ ] Pass / [ ] Fail` | |
| `UAT-CAT-003` | **[Positif]** Halaman Produk Pilihan (`/highlights`) & Flash Sale (`/flash-sale`) | Ada produk `is_featured = true` dan promosi Flash Sale aktif/mendatang | 1. Buka `/id/highlights`.<br>2. Buka `/id/flash-sale`.<br>3. Periksa timer hitung mundur dan sisa kuota promo. | Route `/id/highlights` dan `/id/flash-sale` | Halaman Highlights menampilkan produk unggulan. Halaman Flash Sale menampilkan sesi aktif beserta harga diskon, badge, countdown, dan sesi mendatang (jika ada). | `[ ] Pass / [ ] Fail` | |
| `UAT-CAT-004` | **[Positif]** Pencarian produk berdasarkan nama, slug, dan SKU varian | Produk dan varian aktif tersedia di database | 1. Buka `/id/search`.<br>2. Cari menggunakan sebagian nama produk.<br>3. Ulangi pencarian menggunakan SKU varian spesifik. | `q=gamis`, `q=KRM-001` | Menampilkan maksimal 36 produk yang cocok dengan nama, slug, atau SKU varian. | `[ ] Pass / [ ] Fail` | |
| `UAT-CAT-005` | **[Negatif]** Pencarian produk dengan kata kunci tidak ditemukan / kosong | Halaman `/id/search` terbuka | 1. Cari dengan kata kunci acak yang tidak ada di katalog.<br>2. Akses `/id/search` tanpa parameter `q`. | `q=xyznotfound999`, `q=` | Tidak terjadi error server (500); menampilkan daftar kosong / status tidak ada hasil yang cocok. | `[ ] Pass / [ ] Fail` | |
| `UAT-CAT-006` | **[Positif]** Detail produk, pemilihan varian (warna/ukuran), dan stok | Produk memiliki >= 2 varian dengan stok berbeda | 1. Buka `/id/products/{slug}`.<br>2. Klik opsi warna/ukuran (swatch / variant image / pill).<br>3. Periksa harga, galeri foto, bahan, Size Guide, dan produk terkait. | Produk multi-varian | Harga, gambar varian, status stok (`in_stock` / `is_low_stock`), dan SKU berubah dinamis sesuai varian yang dipilih. Size Guide modal dapat dibuka. | `[ ] Pass / [ ] Fail` | |
| `UAT-CAT-007` | **[Edge Case]** Varian dengan `track_inventory = false` vs stok habis (`0`) | Ada varian stok `0` (`track_inventory = true`) dan varian `track_inventory = false` | 1. Pilih varian stok `0` (`track_inventory = true`).<br>2. Pilih varian dengan `track_inventory = false`. | Varian stok 0 & varian non-tracked | Varian stok 0 (`track_inventory = true`) ditandai habis dan tombol tambah ke keranjang nonaktif. Varian `track_inventory = false` tetap dapat dibeli. | `[ ] Pass / [ ] Fail` | |
| `UAT-CAT-008` | **[Positif]** Pengiriman ulasan produk oleh pelanggan terverifikasi | User login dan memenuhi syarat ulasan (`ProductReviewService`) | 1. Buka detail produk sebagai user login.<br>2. Isi rating, ringkasan, dan isi ulasan lalu kirim (`POST /api/reviews`). | `rating=5`, `summary`, `body` | Ulasan tersimpan dengan pesan menunggu moderasi; belum tampil di publik sebelum disetujui admin. | `[ ] Pass / [ ] Fail` | |

---

### Modul 2: Keranjang Belanja (Cart)

| ID | Skenario Pengujian | Prasyarat (Preconditions) | Langkah Pengujian (Test Steps) | Data Uji (Test Data) | Hasil yang Diharapkan (Expected Result) | Status | Catatan Tester |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| `UAT-CRT-001` | **[Positif]** Tambah item ke keranjang dari halaman produk | Produk & varian aktif dengan stok >= 5 | 1. Pilih varian pada `/id/products/{slug}`.<br>2. Isi kuantitas `2` dan klik Tambah ke Keranjang (`POST /api/cart/items`). | `variant_id`, `quantity=2` | Item masuk ke keranjang, Cart Drawer terbuka otomatis (`cart_added`), badge jumlah item di header bertambah. | `[ ] Pass / [ ] Fail` | |
| `UAT-CRT-002` | **[Positif]** Ubah kuantitas dan hapus item di Keranjang | Keranjang berisi minimal 1 item | 1. Buka `/id/cart` atau Cart Drawer.<br>2. Tambah kuantitas menjadi `3` (`PATCH /api/cart/items/{id}`).<br>3. Ubah kuantitas menjadi `0` atau klik Hapus (`DELETE /api/cart/items/{id}`). | `quantity=3`, lalu `quantity=0` | Subtotal, total diskon, estimasi pajak (`TaxService`), berat total, dan grand total terhitung ulang secara akurat. Item terhapus saat qty 0 atau klik hapus. | `[ ] Pass / [ ] Fail` | |
| `UAT-CRT-003` | **[Negatif]** Validasi batas stok saat tambah/ubah kuantitas | Varian memiliki `stock_on_hand = 2` (`track_inventory = true`) | 1. Coba tambah item sebanyak `3` ke keranjang.<br>2. Atau tambah `2`, lalu ubah kuantitas di keranjang menjadi `3`. | `quantity=3` (stok tersedia 2) | Sistem menolak dengan pesan error `"Insufficient stock for SKU ..."` dan kuantitas tidak melebihi stok. | `[ ] Pass / [ ] Fail` | |
| `UAT-CRT-004` | **[Negatif]** Validasi batas kuantitas maksimum input (`max:99`) & varian nonaktif | Ada varian nonaktif (`is_enabled = false`) atau stok > 100 | 1. Kirim `quantity=100` ke `/api/cart/items`.<br>2. Coba tambahkan `variant_id` yang `is_enabled = false`. | `quantity=100`, varian nonaktif | Validasi menolak `quantity > 99`. Varian nonaktif ditolak dengan pesan `"Product variant is not available."` | `[ ] Pass / [ ] Fail` | |
| `UAT-CRT-005` | **[Positif]** Penerapan & penghapusan kode kupon promo | Tersedia kupon aktif di `Promotion` | 1. Buka `/id/cart`.<br>2. Masukkan kode kupon valid dan klik Terapkan (`POST /api/cart/coupon`).<br>3. Klik Hapus Kupon (`DELETE /api/cart/coupon`). | `coupon_code` valid | Kupon diterapkan, rincian diskon produk/pesanan/ongkir tampil. Saat dihapus, total kembali normal. | `[ ] Pass / [ ] Fail` | |
| `UAT-CRT-006` | **[Negatif]** Penerapan kode kupon tidak valid / kedaluwarsa / di bawah min. belanja | Subtotal keranjang di bawah `min_order_amount` atau kode salah | 1. Masukkan kode kupon salah atau kupon yang belum memenuhi minimum belanja.<br>2. Klik Terapkan. | `coupon_code="SALAH123"` | Kupon ditolak dengan pesan error spesifik dan diskon tidak diterapkan. | `[ ] Pass / [ ] Fail` | |
| `UAT-CRT-007` | **[Edge Case]** Persistensi keranjang Guest vs Login | Browser belum login, lalu user login | 1. Sebagai guest, tambahkan 1 item ke keranjang (tersimpan di `karima_cart_token`).<br>2. Refresh halaman.<br>3. Lakukan login ke akun pelanggan. | Session guest + akun pelanggan | Saat refresh sebagai guest, keranjang tetap ada. **Catatan Pra-UAT:** Saat login, keranjang guest saat ini **tidak otomatis ter-merge** ke keranjang akun; keranjang yang aktif adalah keranjang milik `user_id`. | `[ ] Pass / [ ] Fail` | |

---

### Modul 3: Checkout & Pengiriman

| ID | Skenario Pengujian | Prasyarat (Preconditions) | Langkah Pengujian (Test Steps) | Data Uji (Test Data) | Hasil yang Diharapkan (Expected Result) | Status | Catatan Tester |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| `UAT-CHK-001` | **[Negatif]** Akses halaman checkout saat keranjang kosong | Keranjang kosong | 1. Akses langsung `/id/checkout`. | Cart kosong | Pengguna otomatis diarahkan (*redirect*) ke `/id/cart`. | `[ ] Pass / [ ] Fail` | |
| `UAT-CHK-002` | **[Positif]** Pencarian wilayah tujuan & kalkulasi ongkos kirim RajaOngkir | Keranjang berisi item; API Key RajaOngkir aktif & kurir diaktifkan di Settings | 1. Di `/id/checkout`, ketik minimal 3 karakter pada kolom kota/kecamatan tujuan.<br>2. Pilih salah satu destinasi.<br>3. Periksa daftar layanan & tarif kurir yang muncul, lalu pilih satu layanan. | Keyword: `"Bandung"` / `"Jakarta Selatan"` | Autocomplete destinasi tampil (`GET /api/rajaongkir/destinations`). Daftar layanan kurir beserta tarif dan ETD tampil (`POST /api/rajaongkir/cost`). Grand total langsung bertambah sesuai ongkir. | `[ ] Pass / [ ] Fail` | |
| `UAT-CHK-003` | **[Negatif]** Validasi form checkout tidak lengkap / format email salah | Keranjang berisi item | 1. Kosongkan field wajib (`customer_name`, `customer_phone`, `street_line1`, `city`, `postal_code`) atau isi email tidak valid.<br>2. Klik Buat Pesanan tanpa memilih kurir/layanan. | Email: `"bukan-email"`, kurir kosong | Form menampilkan pesan validasi pada field terkait; pesanan tidak dibuat. | `[ ] Pass / [ ] Fail` | |
| `UAT-CHK-004` | **[Positif]** Pembuatan pesanan (Transfer Bank) & pengurangan stok | Form alamat lengkap & layanan pengiriman terpilih | 1. Lengkapi data penerima, alamat, dan pilih layanan kurir.<br>2. Klik Buat Pesanan (`POST /id/checkout`). | Data pelanggan & alamat valid | Pesanan terbuat dengan kode unik (`KRM-...`), status `awaiting_payment`, `payment_expires_at` terpasang (24 jam default, atau 30 menit jika item Flash Sale), stok varian berkurang, keranjang dikosongkan, redirect ke `/id/checkout/confirmation/{orderCode}`. | `[ ] Pass / [ ] Fail` | |
| `UAT-CHK-005` | **[Edge Case]** Pencegahan double-submit dengan `idempotency_key` | Halaman checkout siap dikirim | 1. Kirim request `POST /id/checkout` dua kali dengan `idempotency_key` yang sama pada sesi/user yang sama. | `idempotency_key` UUID sama | Hanya 1 pesanan yang dibuat; request kedua mengembalikan pesanan yang sama tanpa memotong stok dua kali. | `[ ] Pass / [ ] Fail` | |
| `UAT-CHK-006` | **[Negatif]** Batas maksimal pesanan belum dibayar (`MAX_ACTIVE_UNPAID_ORDERS = 3`) | User/sesi/email tamu sudah memiliki 3 pesanan aktif `awaiting_payment` | 1. Tambahkan item baru ke keranjang.<br>2. Isi checkout dengan akun/email/sesi yang sama lalu submit. | 3 order `awaiting_payment` aktif | Checkout ditolak dengan pesan: *"Anda masih memiliki beberapa pesanan yang menunggu pembayaran..."* | `[ ] Pass / [ ] Fail` | |
| `UAT-CHK-007` | **[Positif]** Unggah bukti transfer valid | Pesanan berstatus `awaiting_payment` dan belum kedaluwarsa | 1. Buka halaman konfirmasi pesanan.<br>2. Unggah file gambar/PDF bukti transfer <= 5 MB (`POST .../receipt`). | File `bukti.jpg` (1 MB) | Status pesanan berubah menjadi `payment_submitted`, redirect ke `/id/checkout/success/{orderCode}`, dan tautan pratinjau bukti transfer muncul. | `[ ] Pass / [ ] Fail` | |
| `UAT-CHK-008` | **[Negatif]** Unggah bukti transfer gagal (format/ukuran salah, kedaluwarsa, atau > 3x) | Pesanan `awaiting_payment` | 1. Unggah file `.exe`/`.txt` atau > 5 MB.<br>2. Coba unggah saat `payment_expires_at` + grace period sudah lewat.<br>3. Setelah ditolak admin 3 kali, coba unggah ke-4 kali. | File > 5 MB / `.txt` / order expired | Sistem menolak unggahan dengan pesan validasi atau error domain yang sesuai; status tetap `awaiting_payment`. | `[ ] Pass / [ ] Fail` | |
| `UAT-CHK-009` | **[Positif]** Pembatalan pesanan & konfirmasi terima barang oleh pelanggan | Order A: `awaiting_payment`; Order B: `shipped` | 1. Pada Order A, klik Batalkan Pesanan.<br>2. Pada Order B, klik Konfirmasi Pesanan Diterima. | Order A & Order B milik user/sesi | Order A menjadi `cancelled` dan stok varian kembali ke gudang. Order B menjadi `delivered` dan timestamp `delivered_at` tercatat. | `[ ] Pass / [ ] Fail` | |

---

### Modul 4: Guest Checkout & Order Tracking (Pelacakan Pesanan)

| ID | Skenario Pengujian | Prasyarat (Preconditions) | Langkah Pengujian (Test Steps) | Data Uji (Test Data) | Hasil yang Diharapkan (Expected Result) | Status | Catatan Tester |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| `UAT-TRK-001` | **[Positif]** Guest checkout membuat shadow account & menyimpan referensi sesi | Email belum pernah terdaftar di tabel `users` | 1. Lakukan checkout tanpa login menggunakan email baru.<br>2. Periksa tabel `users` dan `orders` serta halaman konfirmasi di sesi yang sama. | Email baru: `tamu@contoh.com` | User baru terbuat dengan `has_password = false`; `orders.session_id` terisi; halaman konfirmasi langsung dapat diakses pada browser yang sama. | `[ ] Pass / [ ] Fail` | |
| `UAT-TRK-002` | **[Positif]** Akses konfirmasi guest dari sesi berbeda -> diarahkan ke Lacak Pesanan | Pesanan tamu sudah ada; buka browser incognito / sesi baru | 1. Buka `/id/checkout/confirmation/{orderCode}` di browser incognito.<br>2. Periksa redirect dan prefilled kode pesanan. | URL konfirmasi di sesi baru | Redirect ke `/id/track-order?code={orderCode}` dengan pesan agar mengonfirmasi kode pesanan dan email. | `[ ] Pass / [ ] Fail` | |
| `UAT-TRK-003` | **[Positif]** Pelacakan pesanan tamu dengan Kode Pesanan + Email | Berada di `/id/track-order` pada sesi baru | 1. Masukkan `order_code` (huruf besar/kecil) dan `email` yang sesuai.<br>2. Klik Buka Pesanan (`POST /id/track-order`). | `order_code`, `email` tamu | Session di-regenerate, ID order tersimpan di `tracked_order_ids`, dan pengguna diarahkan ke `/id/checkout/confirmation/{orderCode}` dengan akses penuh pemilik. | `[ ] Pass / [ ] Fail` | |
| `UAT-TRK-004` | **[Negatif]** Lookup pesanan tamu gagal (email salah / kode milik akun berpassword) | Terdapat order tamu dan order milik user berpassword (`has_password = true`) | 1. Masukkan kode order tamu dengan email yang salah.<br>2. Masukkan kode order & email milik akun berpassword. | Email salah; atau akun berpassword | Keduanya ditolak dengan satu pesan error generik (*"Tidak ada pesanan tamu yang cocok..."*) tanpa membocorkan apakah kode pesanan ada atau tidak. | `[ ] Pass / [ ] Fail` | |
| `UAT-TRK-005` | **[Positif]** Penyensoran PII pada Signed URL tanpa kepemilikan sesi | Memiliki signed URL halaman konfirmasi (atau uji tanpa session/auth) | 1. Buka halaman konfirmasi menggunakan signed URL valid tanpa session pemilik & tanpa login. | Signed URL valid | Halaman dapat dibuka (`200 OK`), status & item pesanan tampil, namun `customer_name`, `customer_email`, `customer_phone`, `shipping_address`, `payment_receipt_url` disensor (`null`) dan tombol aksi disembunyikan. | `[ ] Pass / [ ] Fail` | |
| `UAT-TRK-006` | **[Positif / Negatif]** Unduh bukti transfer via Signed URL (`/payment-receipts/{order}`) | Pesanan sudah memiliki file bukti transfer | 1. Akses `/payment-receipts/{order}?signature=...&hash=...` yang valid.<br>2. Coba ubah parameter `hash` atau akses tanpa signature. | Signed URL valid vs URL dimodifikasi | URL valid mengunduh/menampilkan file bukti transfer. URL dengan signature/hash tidak valid mengembalikan `403 Forbidden`. | `[ ] Pass / [ ] Fail` | |

---

### Modul 5: Notifikasi Transaksional (Brevo Email & Fonnte WhatsApp)

| ID | Skenario Pengujian | Prasyarat (Preconditions) | Langkah Pengujian (Test Steps) | Data Uji (Test Data) | Hasil yang Diharapkan (Expected Result) | Status | Catatan Tester |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| `UAT-NTF-001` | **[Positif]** Email konfirmasi pesanan & aktivasi akun guest (`OrderPlaced`) | Queue worker berjalan; mailer Brevo/SMTP terkonfigurasi | 1. Buat pesanan baru sebagai guest (email baru) dan sebagai member.<br>2. Periksa kotak masuk email pelanggan. | Email pelanggan valid | Email `AwaitingPaymentMail` diterima pelanggan berisi rincian pesanan, instruksi transfer bank, dan batas waktu bayar. Untuk guest baru, tersedia tautan aktivasi/set password. | `[ ] Pass / [ ] Fail` | |
| `UAT-NTF-002` | **[Positif]** Email & WhatsApp Fonnte ke Admin saat bukti transfer diunggah | `whatsapp_notifications_enabled = true`, `admin_whatsapp`, `WHATSAPP_API_TOKEN`, dan `admin_email` terisi | 1. Pelanggan mengunggah bukti transfer.<br>2. Periksa email admin dan WhatsApp admin. | No. WA admin aktif | Admin menerima email `AdminPaymentReceiptMail` dan pesan WhatsApp dari Fonnte berisi kode order, nama, no. HP, total tagihan, dan link `/admin`. (Pelanggan tidak menerima WA). | `[ ] Pass / [ ] Fail` | |
| `UAT-NTF-003` | **[Edge Case]** Toggle WhatsApp nonaktif di `SiteSettingsPage` | `whatsapp_notifications_enabled = false` | 1. Nonaktifkan notifikasi WhatsApp di Pengaturan Situs Admin.<br>2. Pelanggan mengunggah bukti transfer. | `whatsapp_notifications_enabled = false` | `SendAdminPaymentReceiptWhatsApp` melewati pengiriman WA tanpa error; email admin tetap terkirim. | `[ ] Pass / [ ] Fail` | |
| `UAT-NTF-004` | **[Positif]** Email perubahan status pesanan (Ditolak, Lunas, Dikirim, Selesai, Batal) | Admin melakukan transisi status di Panel Admin | 1. Admin Tolak Bukti -> cek email.<br>2. Admin Verifikasi Lunas -> cek email.<br>3. Admin Kirim & Input Resi -> cek email.<br>4. Admin/User Tandai Selesai -> cek email.<br>5. Admin/User Batalkan -> cek email. | Email pelanggan | Pelanggan menerima email sesuai status: `PaymentReceiptRejectedMail` (beserta alasan), `PaymentReceivedMail`, `OrderShippedMail` (beserta kurir & resi), `OrderDeliveredMail`, dan `OrderCancelledMail`. | `[ ] Pass / [ ] Fail` | |
| `UAT-NTF-005` | **[Positif]** Pengingat pembayaran otomatis (`karima:send-payment-reminders`) | Ada order `awaiting_payment` tanpa bukti yang mendekati `payment_expires_at` | 1. Jalankan `php artisan karima:send-payment-reminders`.<br>2. Jalankan ulang perintah yang sama. | Order mendekati jatuh tempo | Email `PaymentReminderMail` terkirim 1 kali dan `payment_reminder_sent_at` terisi. Eksekusi kedua tidak mengirim email duplikat (idempoten). | `[ ] Pass / [ ] Fail` | |
| `UAT-NTF-006` | **[Positif]** Pembatalan otomatis order kedaluwarsa (`karima:expire-unpaid-orders`) | Ada order `awaiting_payment` tanpa bukti yang melewati `payment_expires_at + grace` | 1. Jalankan `php artisan karima:expire-unpaid-orders`. | Order kedaluwarsa | Order berubah menjadi `cancelled`, stok varian otomatis dikembalikan, dan email pembatalan terkirim. | `[ ] Pass / [ ] Fail` | |

---

### Modul 6: Autentikasi & Akun Pelanggan

| ID | Skenario Pengujian | Prasyarat (Preconditions) | Langkah Pengujian (Test Steps) | Data Uji (Test Data) | Hasil yang Diharapkan (Expected Result) | Status | Catatan Tester |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| `UAT-ACC-001` | **[Positif]** Registrasi, Login, dan Logout pelanggan | Halaman `/register` dan `/login` dapat diakses | 1. Daftar akun baru di `/register`.<br>2. Logout, lalu login kembali di `/login`.<br>3. Coba akses `/id/sign-in` dan `/id/sign-up`. | Nama, email unik, password kuat | Akun terbuat dengan role `Customer`, berhasil login, dan alias `/id/sign-in` / `/id/sign-up` mengarah ke `/login` / `/register`. | `[ ] Pass / [ ] Fail` | |
| `UAT-ACC-002` | **[Positif]** Lupa Password & Reset Password | Akun pelanggan terdaftar dengan email valid | 1. Buka `/forgot-password` dan kirim email reset.<br>2. Buka link token dari email (`/reset-password/...`).<br>3. Simpan password baru lalu login. | Email terdaftar + password baru | Email reset terkirim, password berhasil diperbarui, dan user dapat login dengan password baru. | `[ ] Pass / [ ] Fail` | |
| `UAT-ACC-003` | **[Negatif]** Rate limiting pada login & lupa password | Halaman `/login` | 1. Lakukan percobaan login dengan password salah lebih dari 5 kali dalam 1 menit. | Email valid + password salah 6x | Percobaan ke-6 diblokir sementara oleh throttle (`429` / pesan tunggu). | `[ ] Pass / [ ] Fail` | |
| `UAT-ACC-004` | **[Positif]** Manajemen Profil, Ubah Email, dan Ubah Password | User sudah login di `/id/account` | 1. Ubah `first_name`, `last_name`, `phone`.<br>2. Ubah email (masukkan `current_password`).<br>3. Ubah password di tab keamanan/akun. | Profil baru, email baru, password baru | Profil tersimpan; ubah email mereset `email_verified_at` dan mengirim ulang email verifikasi; ubah password me-logout sesi perangkat lain. | `[ ] Pass / [ ] Fail` | |
| `UAT-ACC-005` | **[Positif]** CRUD Buku Alamat & Set Alamat Utama | User sudah login di `/id/account` | 1. Tambah alamat baru (`POST .../addresses`).<br>2. Edit alamat (`PATCH .../addresses/{id}`).<br>3. Set sebagai alamat pengiriman/penagihan utama.<br>4. Hapus alamat. | Alamat lengkap valid | Alamat pertama otomatis menjadi default. Perubahan alamat utama dan penghapusan berjalan tanpa error (jika default dihapus, alamat lain otomatis menggantikan). | `[ ] Pass / [ ] Fail` | |
| `UAT-ACC-006` | **[Positif]** Riwayat Pesanan (`/id/account/history`) | User memiliki minimal 1 pesanan | 1. Buka `/id/account/history`.<br>2. Klik salah satu kode pesanan untuk melihat detail konfirmasi/status. | User dengan histori order | Menampilkan daftar hingga 50 pesanan terbaru beserta status, total, no. resi, dan batas waktu bayar (untuk `awaiting_payment`). | `[ ] Pass / [ ] Fail` | |
| `UAT-ACC-007` | **[Positif]** Tambah & Hapus Wishlist (`/id/account/wishlist`) | User sudah login | 1. Klik ikon wishlist pada halaman detail produk (`POST /api/wishlist/toggle`).<br>2. Buka `/id/account/wishlist`.<br>3. Toggle ulang untuk menghapus. | `variant_id` aktif | Varian tersimpan di daftar wishlist beserta harga promo terkininya, dan terhapus saat di-toggle kembali. | `[ ] Pass / [ ] Fail` | |

---

### Modul 7: Panel Admin (Filament `/admin`)

| ID | Skenario Pengujian | Prasyarat (Preconditions) | Langkah Pengujian (Test Steps) | Data Uji (Test Data) | Hasil yang Diharapkan (Expected Result) | Status | Catatan Tester |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| `UAT-ADM-001` | **[Positif / Negatif]** Login Admin & Kontrol Akses RBAC | Tersedia akun Admin/Staf dan akun Customer | 1. Login dengan akun Customer di `/admin/login`.<br>2. Login dengan akun Admin/Staf sesuai Role & Permission (`RoleResource`). | Akun Customer vs Akun Admin/Staf | Akun Customer ditolak masuk ke panel `/admin`. Akun Staf hanya melihat menu & aksi yang sesuai dengan permission-nya. | `[ ] Pass / [ ] Fail` | |
| `UAT-ADM-002` | **[Positif]** Manajemen Produk, Varian, & Aset Media | Login sebagai Admin dengan izin katalog | 1. Buat/edit produk di `ProductResource` beserta opsi warna/ukuran & varian.<br>2. Unggah gambar produk (R2/public).<br>3. Uji Export & Import katalog produk (`.xlsx` / `.csv`). | Data produk & file Excel/CSV | Produk dan matriks varian tersimpan; gambar tampil di storefront; export/import berjalan via queue job dan menghasilkan file unduhan signed. | `[ ] Pass / [ ] Fail` | |
| `UAT-ADM-003` | **[Positif]** Manajemen Inventori & Kartu Stok (`InventoryResource` & `StockMovementResource`) | Produk memiliki varian dengan `track_inventory = true` | 1. Buka menu Inventori (`InventoryResource`).<br>2. Lakukan penyesuaian stok varian.<br>3. Periksa menu Riwayat Mutasi Stok (`StockMovementResource`). | Penyesuaian stok (+10 / -2) | Nilai `stock_on_hand` berubah sesuai input dan mutasi tercatat rapi di `StockMovement` beserta aktor dan catatannya. | `[ ] Pass / [ ] Fail` | |
| `UAT-ADM-004` | **[Positif]** Verifikasi Lunas & Tolak Bukti Transfer pada Pesanan | Ada pesanan berstatus `payment_submitted` | 1. Buka pesanan di `OrderResource` -> `EditOrder`.<br>2. Uji aksi **Tolak Bukti Transfer** (isi alasan & jam perpanjangan).<br>3. Pada pesanan lain, uji aksi **Verifikasi Lunas**. | Alasan penolakan, `extension_hours=24` | Tolak Bukti mengembalikan status ke `awaiting_payment`, menghapus path bukti lama, memperpanjang `payment_expires_at`, dan mengirim email. Verifikasi Lunas mengubah status ke `paid` dan mencatat `paid_at`. | `[ ] Pass / [ ] Fail` | |
| `UAT-ADM-005` | **[Positif]** Perpanjang Batas Bayar, Proses/Kemas, & Input Nomor Resi (`markShipped`) | Ada order `awaiting_payment` dan order `paid` | 1. Pada order `awaiting_payment`, klik **Perpanjang Batas Bayar**.<br>2. Pada order `paid`, klik **Mulai Proses / Kemas** (`processing`).<br>3. Klik **Kirim & Input Resi**, isi `shipping_tracking_number`, kurir, layanan. | `additional_hours=24`, Resi: `JNE123456789` | Batas bayar bertambah; status berubah `paid` -> `processing` -> `shipped`; nomor resi tersimpan dan muncul di akun pelanggan serta email `OrderShippedMail`. | `[ ] Pass / [ ] Fail` | |
| `UAT-ADM-006` | **[Positif]** Tandai Selesai, Batalkan Pesanan, & Tandai Refund | Order `shipped`, order `processing`, dan order `cancelled` | 1. Klik **Tandai Selesai** pada order `shipped`.<br>2. Klik **Batalkan Pesanan** pada order `processing`.<br>3. Klik **Tandai Dana Dikembalikan** pada order `cancelled`. | Alasan batal, catatan refund | Status bertransisi sesuai state machine (`delivered`, `cancelled` dengan stok kembali otomatis, `refunded`). | `[ ] Pass / [ ] Fail` | |
| `UAT-ADM-007` | **[Positif]** Manajemen Konten (Artikel, Halaman CMS, Banner, Moderasi Ulasan) | Login sebagai Admin | 1. Buat/publikasikan artikel di `ArticleResource` (Content Builder).<br>2. Edit halaman statis di `PageResource` & uji tombol Preview.<br>3. Atur Hero/Promo/Popup Banner.<br>4. Setujui/tolak ulasan di `ProductReviewResource`. | Artikel, Halaman, Banner, Ulasan | Konten yang dipublikasikan langsung tampil di storefront; ulasan yang disetujui muncul di halaman produk terkait. | `[ ] Pass / [ ] Fail` | |
| `UAT-ADM-008` | **[Positif]** Pengaturan Situs & Kurir RajaOngkir (`SiteSettingsPage` & `RajaOngkirShipping`) | Login sebagai Admin | 1. Buka `SiteSettingsPage`, perbarui nomor WhatsApp admin, toggle WA, biaya pajak/PPN, dan maintenance mode.<br>2. Buka `RajaOngkirShipping`, aktifkan/nonaktifkan kurir. | Konfigurasi toko & kurir | Perubahan langsung berlaku di storefront (termasuk mode maintenance, kalkulasi PPN di cart/checkout, dan daftar kurir di checkout). | `[ ] Pass / [ ] Fail` | |
| `UAT-ADM-009` | **[Positif]** Laporan Penjualan (`SalesReportPage`) & Export CSV | Terdapat pesanan dengan status pendapatan (`paid`, `processing`, `shipped`, `delivered`) | 1. Buka menu **Laporan > Laporan Penjualan**.<br>2. Filter rentang tanggal, granularitas (Harian/Bulanan), dan status transaksi.<br>3. Klik **Export CSV**. | Rentang tanggal bulan berjalan | KPI (Total Pesanan, Omzet Bersih, Diskon, Ongkir, Pajak, AOV) dan Top Products tampil akurat. File `karima-sales-report-*.csv` berhasil diunduh. | `[ ] Pass / [ ] Fail` | |

---

## 3. Checklist Kesiapan Go-Live (Sign-Off Criteria)

Sebelum aplikasi dinyatakan siap produksi (*Go-Live*), seluruh poin berikut wajib terpenuhi:

- [ ] **Seluruh Test Case Prioritas Tinggi (Checkout, Pembayaran, Stok, Guest Tracking, dan Admin Order Lifecycle) berstatus `Pass`** tanpa bug kritikal (*Blocker* / *Critical*).
- [ ] **Integrasi Produksi Terverifikasi:**
  - [ ] API Key **RajaOngkir (Komerce)** produksi aktif dan `origin_id` gudang sudah sesuai.
  - [ ] Konfigurasi **Brevo (SMTP/API)** aktif dan email transaksional tidak masuk ke folder spam.
  - [ ] Token **Fonnte (WhatsApp)**, `admin_whatsapp`, dan toggle notifikasi sudah diuji dengan nomor admin produksi.
  - [ ] Storage **Cloudflare R2** (`FILESYSTEM_DISK=r2`) dapat diakses publik untuk katalog, sedangkan `receipt_disk` (`local` / private) tidak dapat diakses langsung tanpa Signed URL.
- [ ] **Background Services Berjalan:**
  - [ ] **Laravel Queue Worker** (Supervisor/systemd) aktif untuk memproses antrean email, WhatsApp, dan import/export katalog.
  - [ ] **Laravel Scheduler** (`cron`) aktif untuk menjalankan `karima:send-payment-reminders` dan `karima:expire-unpaid-orders`.
- [ ] **Keamanan & Akses:**
  - [ ] `APP_DEBUG=false`, `APP_ENV=production`, HTTPS aktif.
  - [ ] Akun admin/staf produksi sudah diatur dengan Role & Permission yang tepat (`SyncRbacCommand`), dan tidak ada akun uji coba tertinggal.
  - [ ] Stakeholder menyetujui seluruh poin pada **Catatan & Temuan Pra-UAT** (termasuk alur Transfer Bank manual, notifikasi WA khusus admin, dan perilaku guest cart saat login).

---

## 4. Lembar Persetujuan UAT (Sign-Off Table)

| Nama Tester | Peran (Client / Owner / Developer / QA) | Tanggal | Keputusan (Disetujui / Ditolak / Bersyarat) | Catatan / Tanda Tangan |
| :--- | :--- | :--- | :--- | :--- |
| | Client / Owner | | | |
| | Senior QA Engineer | | | |
| | Lead Developer / PM | | | |
