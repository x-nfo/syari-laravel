# Karima Syari — Design System

Design system untuk storefront Karima Syari (Laravel + Inertia + React).
Semua nilai diambil dari implementasi nyata di `resources/css/app.css` dan
`resources/js/components/storefront`, lalu disusun ulang sebagai token,
pustaka komponen, dan mockup halaman di FigCraft.

**Prinsip**

- Editorial dan tenang: sudut tajam **0–4px**, tanpa shadow dekoratif di storefront.
- Palet warm linen / burgundy / rosewood / antique gold.
- Marcellus untuk display serif, Plus Jakarta Sans untuk antarmuka.
- Gold bersifat dekoratif (garis, eyebrow, ikon) — bukan untuk body copy.
- Sale red hanya untuk diskon dan flash sale. Tema admin tetap netral (shadcn/ui).

---

## Isi folder

| File                            | Keterangan                                                                                        |
| ------------------------------- | ------------------------------------------------------------------------------------------------- |
| `karima-design-system.figcraft` | File desain utama: 5 halaman, **1447 node**, **35 text/paint style**, **106 variable**, 9 gambar. |
| `previews/`                     | Export PNG 1:1 untuk setiap board dan komponen (31 file).                                         |
| `tokens.css`                    | Token CSS siap pakai, ditulis dari sumber token (`build/tokens.mjs`).                             |
| `tokens.figcraft.css`           | Export CSS langsung dari variable FigCraft (termasuk mode Light/Dark).                            |
| `figcraft.connect.json`         | Pemetaan Code Connect ke komponen React yang sudah ada.                                           |
| `build/`                        | Pipeline pembangun file: sumber token, pustaka komponen, board, mockup, dan driver MCP.           |

Buka file desain:

```bash
figcraft-cli open design-system/karima-design-system.figcraft
```

---

## Halaman FigCraft

| Halaman            | Isi                                                                                                                            |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------ |
| `00 · Cover`       | Sampul 1600×1000 dengan hero image asli dan ringkasan sistem.                                                                  |
| `01 · Foundations` | 5 board: Colour — Brand (1420px), Colour — Admin (660px), Typography (1080px), Space & Radius (980px), Icons & Motion (700px). |
| `02 · Components`  | 8 board showcase: Buttons, Badges & Price, Forms, Product Card, Collections & Editorial, Navigation, Footer, Feedback.         |
| `03 · Storefront`  | Dua mockup homepage: **Homepage** (burgundy, 1440×5332) dan **Homepage 2** (dusty rose, 1440×4408), foto produk asli.          |
| `90 · Library`     | 15 komponen master / component set, siap di-instance dan di-override.                                                          |

Semua board berukuran 1440px (kecuali cover) dan diekspor 1:1 ke `previews/`.

### Mockup storefront

Urutan section pada `Storefront / Homepage`:

1. Announcement bar 36px + header transparan di atas hero.
2. Hero 760px dengan scrim, eyebrow, headline Marcellus, dan CTA.
3. Features bar 104px (4 item).
4. Flash sale panel + 4 product card (kartu pertama state Sale).
5. New arrivals + section header.
6. 4 collection tile dengan overlay.
7. 2 promo banner asimetris.
8. Newsletter dengan underline field.
9. Footer 560px.

### Homepage 2 — Dusty Rose

Varian kedua memakai **brand primary `#E3AEBE`** sebagai bidang warna, bukan
sebagai warna teks. Kombinasi profesionalnya: plum gelap untuk jangkar
tipografi, muted brass untuk detail, dan linen rosy untuk latar.

| Peran   | Hex       | Nama        | Pakai untuk                                       |
| ------- | --------- | ----------- | ------------------------------------------------- |
| Primary | `#E3AEBE` | Dusty Rose  | Panel promo, CTA, announcement text, tombol utama |
| Anchor  | `#3A2530` | Deep Plum   | Judul, body di atas rose, footer, newsletter      |
| Accent  | `#8E4F66` | Rosewood    | Eyebrow, link, hover                              |
| Detail  | `#B08D57` | Muted Brass | Garis, eyebrow di atas plum, label footer         |
| Surface | `#FAF6F7` | Rosy Linen  | Latar halaman dan section                         |
| Soft    | `#F7EBEF` | Rose Wash   | Features bar                                      |
| Ink     | `#2B2024` | Espresso    | Harga dan body netral                             |
| Sale    | `#B3261E` | Sale Red    | Diskon saja                                       |

Kontras terukur: Deep Plum di Rosy Linen **13.17:1**, Deep Plum di Dusty Rose
**7.44:1**, Rosewood di putih **6.07:1**, Brass di Deep Plum **4.57:1**.
Rose `#E3AEBE` **tidak** dipakai untuk body copy di atas putih (1.9:1) —
hanya bidang, border, atau teks di atas plum.

Urutan section `Storefront / Homepage 2` (1440×4408):

1. Announcement 36px plum + header solid 64px.
2. Hero split 680px: copy di linen, foto 820px, bar rose 6px.
3. Features bar 108px rose wash (4 item, mark brass).
4. Signature edit: 4 product card di atas rosy linen.
5. Koleksi 4 tile edge-to-edge.
6. Curator note 220px plum dengan kutipan serif.
7. Kapsul promo 620px: panel rose, foto kiri, swatch palette.
8. Newsletter 520px plum dengan underline field rose.
9. Footer 560px plum, 3 kolom link + brass heading.

---

## Warna

### Brand

| Token           | Hex       | Nama          | Penggunaan                      |
| --------------- | --------- | ------------- | ------------------------------- |
| `brand/base`    | `#F0EBE5` | Warm Linen    | Background halaman, blok gambar |
| `brand/primary` | `#4A201E` | Deep Burgundy | Headline, nav, harga, footer    |
| `brand/accent`  | `#8C544F` | Rosewood      | Hover, aksen sekunder           |
| `brand/ink`     | `#261F1D` | Espresso Ink  | Body copy                       |
| `brand/gold`    | `#C5A059` | Antique Gold  | Garis, eyebrow di atas burgundy |
| `brand/sale`    | `#E7000B` | Sale Red      | Diskon, flash sale              |
| `brand/white`   | `#FFFFFF` | Paper White   | Kanvas, kartu                   |

Alpha step yang dipakai di markup: `primary-10/15/25`, `ink-55/65/75`,
`base-80`, `gold-40`, `white-85`. Semuanya tersedia sebagai `--karima-*`
di `tokens.css`.

### Kontras (WCAG 2.1)

| Pasangan                           | Rasio                                          |
| ---------------------------------- | ---------------------------------------------- |
| Brand `#4A201E` on linen `#F0EBE5` | **11.68:1**                                    |
| Rosewood `#8C544F` on white        | **6.01:1**                                     |
| Gold `#C5A059` on brand            | **5.64:1**                                     |
| Ink `#261F1D` on white             | **16.20:1**                                    |
| Secondary `#5E5652` on white       | **7.17:1**                                     |
| Sale `#E7000B` on white            | **4.77:1**                                     |
| Tertiary `#8C817B` on white        | 3.79:1 — hanya caption/placeholder, bukan body |

### Tema admin

Token shadcn/ui dipertahankan apa adanya: light dan dark, neutral base,
radius 10px. Di FigCraft tersedia sebagai collection `theme` dengan dua mode.
Export CSS-nya memakai `[data-theme="Dark"]`; di aplikasi tetap memakai
class `.dark` seperti `resources/css/app.css`.

---

## Tipografi

Font: **Marcellus** (display) dan **Plus Jakarta Sans** (UI).
Text style utama:

| Style           | Ukuran / line-height | Tracking         |
| --------------- | -------------------- | ---------------- |
| `Display/Hero`  | 72 / 76              | -1px             |
| `Display/H1`    | 60 / 64              | -0.8px           |
| `Display/H2`    | 48 / 52              | -0.6px           |
| `Display/H3`    | 36 / 40              | -0.4px           |
| `Display/H4`    | 28 / 34              | -0.2px           |
| `Serif/Product` | 18 / 24              | 0                |
| `Sans/Eyebrow`  | 11 / 16              | 4.4px, uppercase |
| `Sans/Nav`      | 12 / 16              | 2.4px, uppercase |
| `Sans/Button`   | 12 / 16              | 2.4px, uppercase |
| `Sans/Body-L`   | 16 / 26              | 0                |
| `Sans/Body`     | 14 / 22              | 0                |
| `Sans/Caption`  | 12 / 18              | 0                |
| `Sans/Micro`    | 10 / 14              | 1.5px, uppercase |

Total **23 text style** dan **13 paint style** di file FigCraft.

---

## Spacing, radius, layout, motion

- Spacing: basis 4px, `space/1` = 4px … `space/32` = 128px.
- Radius storefront: `0` (button, card, panel), `2` (badge, checkbox),
  `4` (input, select, textarea). Radius 6–16 hanya untuk admin.
- Container: **1280px** (wide) dan **1024px** (storefront).
- Tinggi kontrol: input **44px**, button MD **40px**, button LG **48px**,
  header **64px**, announcement **36px**.
- Media produk: rasio **2:3** (320×480).
- Motion: 200ms fast, 300ms base, 500ms slow, 1100ms reveal;
  easing `editorial` `cubic-bezier(0.19, 1, 0.22, 1)` dan
  `standard` `cubic-bezier(0.4, 0, 0.2, 1)`.

---

## Token CSS

`tokens.css` adalah referensi portabel, bukan pengganti otomatis
`resources/css/app.css`. Di aplikasi, nilai yang sama sudah tersedia lewat
`@theme` Tailwind v4:

```html
<section class="bg-karima-base font-sans text-karima-ink">
    <h2 class="font-serif text-5xl text-karima-brand">Koleksi Baru</h2>
    <p class="text-sm text-karima-ink/65">Silk, linen, dan tenun pilihan.</p>
</section>
```

Jika butuh token di luar Tailwind (email, PDF, komponen non-React):

```css
.panel {
    background: var(--karima-base);
    color: var(--karima-primary);
    border: 1px solid var(--karima-brand-25);
}
```

Pemetaan nama: `brand/base` → `--karima-base`, `alpha/primary-10` →
`--karima-brand-10`, `space/4` → `--space-4`, `layout/container-wide` →
`--container-wide`.

---

## Pustaka komponen

| Komponen                    | Varian                                                                                 | Ukuran / catatan                                               |
| --------------------------- | -------------------------------------------------------------------------------------- | -------------------------------------------------------------- |
| `Button / Karima`           | Style Primary / Outline / Ghost × Size MD / LG × State Default / Hover = **12 varian** | Tinggi 40 / 48, radius 0, label uppercase 12/16 tracking 2.4px |
| `Badge / Karima`            | Sale, Flash, Gold, Brand, Outline                                                      | Tinggi 22–24, padding 2×8, radius 2                            |
| `Field / Karima`            | Default, Focus, Filled, Error                                                          | 320×94; input 44px, radius 4; helper 12/18                     |
| `Product Card / Karima`     | Default, Sale, Sold Out                                                                | 320×580; media 2:3, info 100px                                 |
| `Price / Karima`            | Regular, Discount, Flash                                                               | 16/20 harga; original 12/18 dicoret; quota bar 180×6           |
| `Collection Card / Karima`  | —                                                                                      | 360×520, overlay + label                                       |
| `Header / Karima`           | Solid, Transparent                                                                     | Tinggi 64; logo Marcellus, nav uppercase                       |
| `Announcement Bar / Karima` | —                                                                                      | 1440×36, teks 10/14 tracking 4.5px                             |
| `Footer / Karima`           | —                                                                                      | 1440×560, 4 kolom + newsletter                                 |
| `Section Header / Karima`   | —                                                                                      | Eyebrow, judul, link "Lihat semua"                             |
| `Feature Item / Karima`     | —                                                                                      | Ikon 20px + judul 11/16 + subjudul 12/18                       |
| `Toast / Karima`            | Success, Error                                                                         | 420×70; garis kiri 2px, shadow 32                              |
| `Size Chip / Karima`        | Available, Selected, Disabled                                                          | 48×40, radius 2                                                |
| `Quantity Stepper / Karima` | —                                                                                      | 120×40, tiga sel                                               |
| `Pagination / Karima`       | —                                                                                      | 36×36 per sel, aktif burgundy                                  |

Semua komponen memakai variant properties (`Style`, `Size`, `State`, `Tone`)
sehingga bisa di-override per instance tanpa memutus master.

---

## Code Connect

Tiga komponen sudah dipetakan ke kode React yang benar-benar ada:

| Komponen FigCraft          | Komponen React   | File                                                     |
| -------------------------- | ---------------- | -------------------------------------------------------- |
| `Button / Karima`          | `KarimaButton`   | `resources/js/components/storefront/karima-button.tsx`   |
| `Product Card / Karima`    | `ProductCard`    | `resources/js/components/storefront/product-card.tsx`    |
| `Collection Card / Karima` | `CollectionCard` | `resources/js/components/storefront/collection-card.tsx` |

Publish mapping:

```bash
figcraft-cli connect publish design-system/karima-design-system.figcraft \
    --mappings design-system/figcraft.connect.json
```

Saat menambah komponen baru, tambahkan pemetaan di `build/apply.py`
(bagian `code connect`) lalu jalankan ulang pipeline.

---

## Rebuild

Prasyarat: `figcraft-cli` 0.18+, Node.js, Python 3, dan font Marcellus +
Plus Jakarta Sans terpasang di sistem (untuk rendering teks).

```bash
cd design-system/build
node build.mjs       # hasilkan plan.json
python3 apply.py     # bangun .figcraft, preview, CSS, Code Connect
```

`build.mjs` menghasilkan seluruh perintah FigCraft dari:

- `tokens.mjs` — token, text style, paint style, easing.
- `components.mjs` — 15 komponen master beserta varian.
- `foundations.mjs` — board colour, typography, space, icon, motion.
- `boards.mjs` — board showcase komponen.
- `storefront.mjs` — mockup homepage.
- `lib.mjs` — DSL node (frame, rect, text, vector, instance, set).

`apply.py` membuka FigCraft MCP, membuat halaman, menjalankan batch,
menyimpan file, mengekspor preview + CSS, lalu menulis `figcraft.connect.json`.

---

## QA

Build terakhir diverifikasi secara struktural:

- **0** node keluar dari batas board (kiri/kanan/atas/bawah).
- **0** teks yang tumpang-tindih di seluruh board.
- **0** teks kosong atau berukuran nol.
- Semua instance memakai property binding (`Button`, `Badge`, `Field`,
  `Product Card`, `Price`), bukan duplikat lepas.
- Preview diekspor 1:1 (bukan 0.5×) agar teks terbaca.

Yang belum ada: prototype interaction, dark mode storefront, dan
auto-layout responsif mobile. Mockup storefront adalah komposisi desktop
1440px; perilaku mobile tetap mengikuti implementasi Tailwind di aplikasi.
