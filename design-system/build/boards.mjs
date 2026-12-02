/**
 * Page 02 · Components — showcase boards for the Karima design system.
 */

import { C, S, instance } from './components.mjs';

const PAD = 64;
const BOARD_W = 1440;

const set = (name) => ({ __set: name });

function header(b, board, { num, title, desc }) {
    b.text({
        name: 'Eyebrow',
        parent: board,
        x: PAD,
        y: 56,
        text: `${num} — ${title.toUpperCase()}`,
        style: S.eyebrow,
        fill: C.accent,
    });
    b.text({
        name: 'Title',
        parent: board,
        x: PAD,
        y: 84,
        text: title,
        style: S.h2,
        fill: C.brand,
    });
    if (desc) {
        b.text({
            name: 'Description',
            parent: board,
            x: PAD,
            y: 150,
            text: desc,
            style: S.body,
            fill: C.secondary,
            width: 900,
        });
    }
}

function label(b, board, { x = PAD, y, text, color = C.tertiary }) {
    b.text({
        name: `Label / ${text}`,
        parent: board,
        x,
        y,
        text,
        style: S.eyebrow,
        fill: color,
    });
}

function caption(b, board, { x, y, text, color = C.tertiary, width }) {
    b.text({
        name: `Caption / ${text}`,
        parent: board,
        x,
        y,
        text,
        style: S.micro,
        fill: color,
        ...(width ? { width } : {}),
    });
}

function specs(b, board, { x = 1152, y = 262, width = 224, rows }) {
    rows.forEach(([k, v], i) => {
        const yy = y + i * 48;
        b.text({
            name: `Spec Key / ${k}`,
            parent: board,
            x,
            y: yy,
            text: k,
            style: S.micro,
            fill: C.accent,
        });
        b.text({
            name: `Spec Value / ${k}`,
            parent: board,
            x,
            y: yy + 18,
            width,
            text: v,
            style: S.caption,
            fill: C.secondary,
        });
    });
}

/* ------------------------------------------------------------------ */
/* Buttons                                                            */
/* ------------------------------------------------------------------ */

export function buildButtonsBoard(b, { y = 0 } = {}) {
    const H = 680;
    const board = b.frame({
        name: 'Components / Buttons',
        x: 0,
        y,
        width: BOARD_W,
        height: H,
        fill: C.white,
    });
    header(b, board, {
        num: '02 · COMPONENTS',
        title: 'Buttons & Links',
        desc: 'Sudut tajam, label uppercase dengan tracking lebar, dan transisi 300ms. Tiga gaya: burgundy, outline, dan ghost untuk di atas foto.',
    });
    label(b, board, { y: 224, text: 'BUTTON · STYLE × SIZE × STATE' });

    const cells = [
        [
            64,
            262,
            { Style: 'Primary', Size: 'MD', State: 'Default' },
            'PRIMARY / MD',
        ],
        [
            264,
            262,
            { Style: 'Primary', Size: 'LG', State: 'Default' },
            'PRIMARY / LG',
        ],
        [
            464,
            262,
            { Style: 'Outline', Size: 'MD', State: 'Default' },
            'OUTLINE / MD',
        ],
        [
            664,
            262,
            { Style: 'Outline', Size: 'LG', State: 'Default' },
            'OUTLINE / LG',
        ],
        [
            864,
            262,
            { Style: 'Primary', Size: 'MD', State: 'Default' },
            'DISABLED',
        ],
        [
            64,
            372,
            { Style: 'Outline', Size: 'MD', State: 'Hover' },
            'OUTLINE / HOVER',
        ],
        [
            264,
            372,
            { Style: 'Outline', Size: 'LG', State: 'Hover' },
            'OUTLINE / HOVER LG',
        ],
    ];
    for (const [x, yy, props, cap] of cells) {
        instance(b, {
            component: set('setButton'),
            parent: board,
            x,
            y: yy,
            props,
            opacity: cap === 'DISABLED' ? 0.45 : undefined,
        });
        caption(b, board, { x, y: yy + 64, text: cap });
    }

    // Ghost variants on burgundy
    b.rect({
        name: 'Ghost Backdrop',
        parent: board,
        x: PAD,
        y: 476,
        width: 1080,
        height: 128,
        fill: C.brand,
    });
    const ghosts = [
        [96, { Style: 'Ghost', Size: 'MD', State: 'Default' }, 'GHOST / MD'],
        [320, { Style: 'Ghost', Size: 'LG', State: 'Default' }, 'GHOST / LG'],
        [544, { Style: 'Ghost', Size: 'MD', State: 'Hover' }, 'GHOST / HOVER'],
        [
            768,
            { Style: 'Ghost', Size: 'LG', State: 'Hover' },
            'GHOST / HOVER LG',
        ],
    ];
    for (const [x, props, cap] of ghosts) {
        instance(b, {
            component: set('setButton'),
            parent: board,
            x,
            y: 520,
            props,
        });
        caption(b, board, { x, y: 580, text: cap, color: '#F0EBE599' });
    }
    caption(b, board, {
        x: 96,
        y: 620 + 0,
        text: 'DI ATAS FOTO ATAU BURGUNDY — GUNAKAN GHOST, JANGAN OUTLINE PUTIH.',
        color: C.tertiary,
    });

    specs(b, board, {
        rows: [
            ['HEIGHT', 'MD 40px · LG 48px'],
            ['PADDING', '12·24 (MD) / 16·40 (LG)'],
            ['RADIUS', '0 — editorial sharp'],
            ['LABEL', '12/16 · 2.4px tracking'],
            ['HOVER', '300ms ease-standard'],
            ['DISABLED', 'opacity 45%, no pointer'],
        ],
    });
    return board;
}

/* ------------------------------------------------------------------ */
/* Badges, price, commerce controls                                   */
/* ------------------------------------------------------------------ */

export function buildBadgesBoard(b, { y = 0 } = {}) {
    const H = 620;
    const board = b.frame({
        name: 'Components / Badges & Price',
        x: 0,
        y,
        width: BOARD_W,
        height: H,
        fill: C.white,
    });
    header(b, board, {
        num: '02 · COMPONENTS',
        title: 'Badges, Price & Chips',
        desc: 'Penanda kecil yang tidak boleh berteriak. Sale merah hanya untuk flash sale dan diskon; gold untuk promo editorial.',
    });
    label(b, board, { y: 224, text: 'BADGE · TONE' });
    const badges = [
        [64, { Tone: 'Sale', Label: '-30%' }, 'SALE'],
        [160, { Tone: 'Flash', Label: 'FLASH SALE' }, 'FLASH'],
        [340, { Tone: 'Gold', Label: 'PROMO' }, 'GOLD'],
        [460, { Tone: 'Brand', Label: 'BARU' }, 'BRAND'],
        [560, { Tone: 'Outline', Label: 'READY' }, 'OUTLINE'],
    ];
    for (const [x, props, cap] of badges) {
        instance(b, {
            component: set('setBadge'),
            parent: board,
            x,
            y: 258,
            props,
        });
        caption(b, board, { x, y: 292, text: cap });
    }

    label(b, board, { y: 340, text: 'PRICE · REGULAR / DISCOUNT / FLASH' });
    instance(b, {
        component: set('setPrice'),
        parent: board,
        x: 64,
        y: 372,
        props: { State: 'Regular', Price: 'Rp 699.000' },
    });
    instance(b, {
        component: set('setPrice'),
        parent: board,
        x: 324,
        y: 372,
        props: { State: 'Discount', Price: 'Rp 489.000' },
    });
    instance(b, {
        component: set('setPrice'),
        parent: board,
        x: 664,
        y: 372,
        props: { State: 'Flash', Price: 'Rp 489.000' },
    });
    caption(b, board, { x: 64, y: 438, text: 'HARGA NORMAL' });
    caption(b, board, { x: 324, y: 438, text: 'DISKON — STRIKE + BADGE' });
    caption(b, board, { x: 664, y: 438, text: 'FLASH SALE — KUOTA' });

    label(b, board, { y: 474, text: 'SIZE · QUANTITY · PAGINATION' });
    ['S', 'M', 'L'].forEach((s, i) =>
        instance(b, {
            component: set('setSizeChip'),
            parent: board,
            x: 64 + i * 56,
            y: 510,
            props: { State: s === 'M' ? 'Selected' : 'Available', Label: s },
        }),
    );
    instance(b, {
        component: set('setSizeChip'),
        parent: board,
        x: 248,
        y: 510,
        props: { State: 'Disabled', Label: 'XL' },
    });
    instance(b, {
        component: set('setQuantity'),
        parent: board,
        x: 344,
        y: 510,
    });
    instance(b, {
        component: set('setPagination'),
        parent: board,
        x: 500,
        y: 510,
    });
    caption(b, board, {
        x: 64,
        y: 564,
        text: 'SIZE CHIPS · QUANTITY · PAGINATION',
    });
    return board;
}

/* ------------------------------------------------------------------ */
/* Forms                                                              */
/* ------------------------------------------------------------------ */

export function buildFormsBoard(b, { y = 0 } = {}) {
    const H = 800;
    const board = b.frame({
        name: 'Components / Forms',
        x: 0,
        y,
        width: BOARD_W,
        height: H,
        fill: C.white,
    });
    header(b, board, {
        num: '02 · COMPONENTS',
        title: 'Forms & Fields',
        desc: 'Kontrol setinggi 44px, border hangat 1px, dan radius 4px. Fokus menebalkan border, error mengubah border dan helper menjadi sale red.',
    });
    label(b, board, { y: 224, text: 'FIELD · FOUR STATES' });
    const states = [
        [64, 'Default', 'Email', 'Alamat email'],
        [400, 'Focus', 'Email', 'nama@email.com'],
        [736, 'Filled', 'Email', 'nama@email.com'],
        [1072, 'Error', 'Email', 'nama@email'],
    ];
    for (const [x, state, labelValue, value] of states) {
        instance(b, {
            component: set('setField'),
            parent: board,
            x,
            y: 258,
            props: { State: state, Label: labelValue, Value: value },
        });
        caption(b, board, { x, y: 366, text: state.toUpperCase() });
    }

    label(b, board, { y: 402, text: 'NEWSLETTER · UNDERLINE FIELD' });
    const news = b.frame({
        name: 'Newsletter',
        parent: board,
        x: 64,
        y: 436,
        width: 480,
        height: 52,
        fill: 'none',
    });
    b.rect({
        name: 'Rule',
        parent: news,
        x: 0,
        y: 51,
        width: 480,
        height: 1,
        fill: C.brand25,
    });
    b.text({
        name: 'Placeholder',
        parent: news,
        x: 0,
        y: 14,
        text: 'Masukkan alamat email Anda',
        style: S.body,
        fill: C.tertiary,
    });
    b.text({
        name: 'Action',
        parent: news,
        x: 360,
        y: 18,
        width: 120,
        text: 'DAFTAR',
        style: S.button,
        fill: C.brand,
        align: 'right',
    });
    caption(b, board, {
        x: 64,
        y: 500,
        text: 'NEWSLETTER — HANYA GARIS BAWAH, TANPA KOTAK',
    });

    label(b, board, { x: 600, y: 402, text: 'SELECT' });
    const select = b.frame({
        name: 'Select',
        parent: board,
        x: 600,
        y: 436,
        width: 320,
        height: 44,
        fill: C.white,
        stroke: C.brand25,
        radius: 4,
        layout: 'horizontal',
        crossAlign: 'center',
        padding: [0, 14, 0, 14],
    });
    b.text({
        name: 'Value',
        parent: select,
        text: 'Pilih ukuran',
        style: S.input,
        fill: C.tertiary,
    });
    b.add('node.create', {
        type: 'vector',
        name: 'Chevron',
        parent: select,
        x: 288,
        y: 18,
        path: 'M6 9 L12 15 L18 9',
        width: 12,
        height: 12,
        props: {
            stroke: C.brand,
            strokeWeight: 1.5,
            strokeCap: 'round',
            strokeJoin: 'round',
            fill: 'none',
        },
        select: false,
    });

    label(b, board, { x: 600, y: 520, text: 'CHECKBOX' });
    b.rect({
        name: 'Checkbox',
        parent: board,
        x: 600,
        y: 556,
        width: 18,
        height: 18,
        fill: C.white,
        stroke: C.brand,
        radius: 2,
    });
    b.vec({
        name: 'Check',
        parent: board,
        x: 603,
        y: 559,
        width: 12,
        height: 12,
        path: 'M5 12 L10 17 L19 7',
        stroke: C.brand,
        strokeWeight: 1.6,
    });
    b.text({
        name: 'Checkbox Label',
        parent: board,
        x: 628,
        y: 554,
        text: 'Setuju menerima email koleksi baru',
        style: S.body,
        fill: C.secondary,
    });

    label(b, board, { y: 600, text: 'TEXTAREA · CATATAN PESANAN' });
    const ta = b.frame({
        name: 'Textarea',
        parent: board,
        x: 64,
        y: 634,
        width: 480,
        height: 120,
        fill: C.white,
        stroke: C.brand25,
        radius: 4,
    });
    b.text({
        name: 'Placeholder',
        parent: ta,
        x: 14,
        y: 12,
        width: 440,
        text: 'Contoh: minta ukuran lebih longgar pada bagian lengan.',
        style: S.input,
        fill: C.tertiary,
    });
    b.text({
        name: 'Counter',
        parent: ta,
        x: 0,
        y: 96,
        width: 456,
        text: '0 / 280',
        style: S.caption,
        fill: C.tertiary,
        align: 'right',
    });
    caption(b, board, {
        x: 64,
        y: 764,
        text: 'FOCUS: BORDER 2PX BRAND, TANPA GLOW.',
    });

    specs(b, board, {
        x: 1000,
        y: 432,
        width: 360,
        rows: [
            ['HEIGHT', '44px — satu ritme dengan tombol'],
            ['BORDER', '1px rgba(74,32,30,0.25), radius 4'],
            ['LABEL', '12/16 medium, jarak 8px'],
            ['HELPER', '12/18, satu baris'],
            ['ERROR', 'border & helper #E7000B'],
        ],
    });
    return board;
}

/* ------------------------------------------------------------------ */
/* Product card                                                       */
/* ------------------------------------------------------------------ */

export function buildProductCardBoard(b, { y = 0 } = {}) {
    const H = 930;
    const board = b.frame({
        name: 'Components / Product Card',
        x: 0,
        y,
        width: BOARD_W,
        height: H,
        fill: C.white,
    });
    header(b, board, {
        num: '02 · COMPONENTS',
        title: 'Product Card',
        desc: 'Kartu katalog dengan media portrait 2:3, judul Marcellus, harga sans, dan swatch warna. Hover memperbesar gambar 5% selama 700ms.',
    });
    label(b, board, { y: 224, text: 'PRODUCT CARD · STATE' });

    const cards = [
        [64, 'Default', 'Abaya Layla — Rosewood', 'ABAYA', 'Rp 699.000'],
        [440, 'Sale', 'Khimar Noor — Ivory', 'KHIMAR', 'Rp 489.000'],
        [816, 'Sold Out', 'Gamis Aisha — Olive', 'GAMIS', 'Rp 749.000'],
    ];
    for (const [x, state, name, cat, price] of cards) {
        instance(b, {
            component: set('setProductCard'),
            parent: board,
            x,
            y: 258,
            props: {
                State: state,
                'Product Name': name,
                Category: cat,
                Price: price,
            },
        });
        caption(b, board, {
            x,
            y: 870,
            text: state === 'Sold Out' ? 'SOLD OUT' : state.toUpperCase(),
        });
    }

    specs(b, board, {
        x: 1180,
        y: 258,
        width: 196,
        rows: [
            ['MEDIA', '320 × 480 · 2:3'],
            ['OVERLAY', 'hover scale 1.05'],
            ['BADGE', 'kiri atas, 12px inset'],
            ['WISHLIST', 'kanan atas, 36px'],
            ['TITLE', 'Marcellus 18/24'],
            ['PRICE', '14/18 semibold'],
            ['SWATCH', '10px, border 1px'],
        ],
    });
    return board;
}

/* ------------------------------------------------------------------ */
/* Collection & editorial                                             */
/* ------------------------------------------------------------------ */

export function buildCollectionBoard(b, { y = 0 } = {}) {
    const H = 820;
    const board = b.frame({
        name: 'Components / Collections & Editorial',
        x: 0,
        y,
        width: BOARD_W,
        height: H,
        fill: C.white,
    });
    header(b, board, {
        num: '02 · COMPONENTS',
        title: 'Collections & Editorial',
        desc: 'Kartu koleksi full-bleed dengan scrim gelap, judul serif putih, dan CTA tipis. Feature item memakai ikon emas 20px.',
    });
    label(b, board, { y: 224, text: 'COLLECTION CARD · FULL-BLEED' });
    instance(b, {
        component: set('setCollection'),
        parent: board,
        x: 64,
        y: 258,
        props: { Title: 'Abaya Series' },
    });
    instance(b, {
        component: set('setCollection'),
        parent: board,
        x: 464,
        y: 258,
        props: { Title: 'Khimar Series' },
    });
    caption(b, board, {
        x: 64,
        y: 790,
        text: '360 × 520 · SCRIM 65% · JUDUL 36/40',
    });

    label(b, board, { x: 900, y: 224, text: 'SECTION HEADER & FEATURE ITEM' });
    instance(b, {
        component: set('setSectionHeader'),
        parent: board,
        x: 900,
        y: 250,
        props: { Eyebrow: 'KOLEKSI TERBARU', Title: 'The Essentials.' },
    });
    const features = [
        ['MATERIAL PREMIUM PILIHAN', 'Lembut, adem, dan jatuh anggun'],
        ['JAHITAN BUTIK SYARI', 'Detail rapi & kualitas teruji'],
        ['LAYANAN CS PERSONAL', 'Siap bantu ukuran & pesanan'],
        ['PENGIRIMAN SELURUH INDONESIA', 'JNE, J&T, SiCepat & lainnya'],
    ];
    features.forEach(([title], i) => {
        instance(b, {
            component: set('setFeature'),
            parent: board,
            x: 900,
            y: 380 + i * 76,
            props: { Title: title },
        });
    });
    b.text({
        name: 'Feature Note',
        parent: board,
        x: 900,
        y: 690,
        width: 460,
        text: 'Empat item, satu baris di desktop; horizontal scroll di mobile tanpa scrollbar terlihat.',
        style: S.caption,
        fill: C.tertiary,
    });
    return board;
}

/* ------------------------------------------------------------------ */
/* Navigation                                                         */
/* ------------------------------------------------------------------ */

export function buildHeaderBoard(b, { y = 0 } = {}) {
    const H = 520;
    const board = b.frame({
        name: 'Components / Navigation',
        x: 0,
        y,
        width: BOARD_W,
        height: H,
        fill: C.white,
    });
    header(b, board, {
        num: '02 · COMPONENTS',
        title: 'Navigation',
        desc: 'Header 80px dengan wordmark serif. Transparan di atas hero, solid setelah scroll. Announcement bar 36px memakai teks 10px.',
    });
    label(b, board, { y: 224, text: 'HEADER · SOLID & TRANSPARENT' });
    instance(b, {
        component: set('setHeader'),
        parent: board,
        x: 0,
        y: 258,
        props: { State: 'Solid' },
    });
    caption(b, board, {
        x: 64,
        y: 352,
        text: 'SOLID — SETELAH SCROLL, DI ATAS PUTIH',
    });

    b.rect({
        name: 'Hero Strip',
        parent: board,
        x: 0,
        y: 388,
        width: 1440,
        height: 80,
        fill: {
            type: 'linearGradient',
            stops: ['#4A201E', '#8C544F'],
            from: [0, 0],
            to: [1, 0],
        },
    });
    instance(b, {
        component: set('setHeader'),
        parent: board,
        x: 0,
        y: 388,
        props: { State: 'Transparent' },
    });
    caption(b, board, {
        x: 64,
        y: 482,
        text: 'TRANSPARENT — DI ATAS FOTO HERO, TEKS LINEN',
    });
    return board;
}

/* ------------------------------------------------------------------ */
/* Footer                                                             */
/* ------------------------------------------------------------------ */

export function buildFooterBoard(b, { y = 0 } = {}) {
    const H = 880;
    const board = b.frame({
        name: 'Components / Footer',
        x: 0,
        y,
        width: BOARD_W,
        height: H,
        fill: C.white,
    });
    header(b, board, {
        num: '02 · COMPONENTS',
        title: 'Footer',
        desc: 'Burgundy penuh, judul kolom emas, tautan linen. Di mobile setiap kolom menjadi accordion — perilaku, bukan komponen baru.',
    });
    label(b, board, { y: 224, text: 'FOOTER · 1440 × 560' });
    instance(b, { component: set('setFooter'), parent: board, x: 0, y: 258 });
    return board;
}

/* ------------------------------------------------------------------ */
/* Feedback & controls                                                */
/* ------------------------------------------------------------------ */

export function buildFeedbackBoard(b, { y = 0 } = {}) {
    const H = 580;
    const board = b.frame({
        name: 'Components / Feedback',
        x: 0,
        y,
        width: BOARD_W,
        height: H,
        fill: C.white,
    });
    header(b, board, {
        num: '02 · COMPONENTS',
        title: 'Feedback & Controls',
        desc: 'Toast muncul tanpa menggeser layout, dengan garis kiri 2px sebagai penanda status. Quantity dan pagination memakai ritme 40px.',
    });
    label(b, board, { y: 224, text: 'TOAST · SUCCESS / ERROR' });
    instance(b, {
        component: set('setToast'),
        parent: board,
        x: 64,
        y: 258,
        props: { State: 'Success', Message: 'Pesanan berhasil dibuat.' },
    });
    instance(b, {
        component: set('setToast'),
        parent: board,
        x: 64,
        y: 360,
        props: { State: 'Error', Message: 'Pembayaran gagal diverifikasi.' },
    });
    caption(b, board, {
        x: 64,
        y: 468,
        text: 'FIXED BOTTOM-RIGHT · SHADOW 32 · SLIDE-IN 300MS',
    });

    label(b, board, { x: 620, y: 224, text: 'QUANTITY, SIZE & PAGINATION' });
    instance(b, {
        component: set('setQuantity'),
        parent: board,
        x: 620,
        y: 262,
    });
    instance(b, {
        component: set('setPagination'),
        parent: board,
        x: 780,
        y: 262,
    });
    ['S', 'M', 'L'].forEach((s, i) =>
        instance(b, {
            component: set('setSizeChip'),
            parent: board,
            x: 620 + i * 56,
            y: 330,
            props: { State: s === 'M' ? 'Selected' : 'Available', Label: s },
        }),
    );
    instance(b, {
        component: set('setSizeChip'),
        parent: board,
        x: 804,
        y: 330,
        props: { State: 'Disabled', Label: 'XL' },
    });
    b.text({
        name: 'Controls Note',
        parent: board,
        x: 620,
        y: 396,
        width: 460,
        text: 'Ukuran tidak tersedia ditandai opacity 45% dan garis coret — bukan disembunyikan.',
        style: S.caption,
        fill: C.tertiary,
    });
    return board;
}
