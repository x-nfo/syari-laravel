/**
 * Page 03 · Storefront — the homepage composition, built from the same tokens
 * and component instances as the library.
 */

import { C, S, instance } from './components.mjs';

const W = 1440;

export const IMG = {
    hero: '/home/sandi/projects/karima-laravel/storage/app/public/banners/hero/HieYWOjHl0E4FzFrzjmllpl31hk7ccR0Op5AGpSI.jpg',
    products: [
        '/home/sandi/projects/karima-laravel/storage/app/public/products/Czl26pZuQrk63fkDD3JedyssmP8ZFnnJ15RmawEE.jpg',
        '/home/sandi/projects/karima-laravel/storage/app/public/products/gallery/e4iWzoSVkNCALOA5nHr7R3q7ImLDE6SuRn2oGgW0.jpg',
        '/home/sandi/projects/karima-laravel/storage/app/public/products/ZqeaaTN6yzMIS65TIbI0ZC7XndtaFsdSHwRCGOcE.jpg',
        '/home/sandi/projects/karima-laravel/storage/app/public/products/variants/BNm11LVnL4QCZiURqrCLAiGFzhJ4QOW2MM6TEPLs.jpg',
    ],
    collections: [
        '/home/sandi/projects/karima-laravel/storage/app/public/products/gallery/17HJnDROSVx1xcfaHYk6ZsWRk1UHJuONIJUxSuqx.jpg',
        '/home/sandi/projects/karima-laravel/storage/app/public/products/gallery/9XZOM4ChvQhcvHWb8kSnCCLJoEFAT5H8yjSIt5zd.jpg',
        '/home/sandi/projects/karima-laravel/storage/app/public/products/gallery/IzXIZV6ZCcfwLRDRo4TqCQcyVHNUUwkZI7x499x7.jpg',
        '/home/sandi/projects/karima-laravel/storage/app/public/products/gallery/o9UlahYckrDzXV7SQLIkDPxvoMAXROXI10RhE0ek.webp',
    ],
    promo: [
        '/home/sandi/projects/karima-laravel/storage/app/public/products/gallery/gSBjwqYL2whaF5dOTtw39yTqgrbsFaE0FWTbYmQz.jpg',
        '/home/sandi/projects/karima-laravel/storage/app/public/products/gallery/Dx6CrJ3wscb7o9KJAuVB44iYq14RJL236mJ51Nfg.jpg',
    ],
};

function text(b, parent, o) {
    return b.text({
        name: o.name,
        parent,
        x: o.x || 0,
        y: o.y || 0,
        ...(o.width ? { width: o.width } : {}),
        text: o.text,
        style: o.style,
        fill: o.fill,
        align: o.align || 'left',
        ...(o.opacity !== undefined ? { opacity: o.opacity } : {}),
    });
}

/* ------------------------------------------------------------------ */
/* Product card (static, real image)                                  */
/* ------------------------------------------------------------------ */

export function productCard(
    b,
    {
        parent,
        x,
        y,
        image,
        category,
        name,
        price,
        was,
        badge,
        soldOut = false,
        palette = C,
    },
) {
    const card = b.frame({
        name: `Product / ${name}`,
        parent,
        x,
        y,
        width: 300,
        height: 566,
        fill: 'none',
    });
    const media = b.frame({
        name: 'Media',
        parent: card,
        x: 0,
        y: 0,
        width: 300,
        height: 450,
        fill: palette.base,
        clip: true,
    });
    b.image({
        name: 'Photo',
        parent: media,
        x: 0,
        y: 0,
        width: 300,
        height: 450,
        path: image,
        mode: 'fill',
    });
    if (soldOut) {
        b.rect({
            name: 'Sold Out Scrim',
            parent: media,
            x: 0,
            y: 0,
            width: 300,
            height: 450,
            fill: '#FFFFFFB3',
        });
        b.rect({
            name: 'Sold Out Badge',
            parent: media,
            x: 12,
            y: 12,
            width: 94,
            height: 22,
            fill: palette.brand,
        });
        b.text({
            name: 'Sold Out Label',
            parent: media,
            x: 21,
            y: 17,
            text: 'STOK HABIS',
            style: S.micro,
            fill: palette.white,
        });
    } else if (badge) {
        b.rect({
            name: 'Badge BG',
            parent: media,
            x: 12,
            y: 12,
            width: 62,
            height: 22,
            fill: badge === 'BARU' ? palette.brand : palette.sale,
        });
        b.text({
            name: 'Badge',
            parent: media,
            x: 20,
            y: 17,
            text: badge,
            style: S.micro,
            fill: palette.white,
        });
    }
    b.ellipse({
        name: 'Wishlist',
        parent: media,
        x: 254,
        y: 12,
        width: 34,
        height: 34,
        fill: '#FFFFFFE6',
    });
    b.vec({
        name: 'Heart',
        parent: media,
        x: 263,
        y: 21,
        width: 16,
        height: 16,
        path: 'M12 20 C12 20 4 15.5 4 9.5 A4.5 4.5 0 0 1 12 7 A4.5 4.5 0 0 1 20 9.5 C20 15.5 12 20 12 20 Z',
        stroke: palette.brand,
        strokeWeight: 1.4,
    });

    text(b, card, {
        name: 'Category',
        x: 0,
        y: 468,
        width: 300,
        text: category,
        style: S.micro,
        fill: palette.tertiary,
        align: 'center',
    });
    text(b, card, {
        name: 'Name',
        x: 0,
        y: 490,
        width: 300,
        text: name,
        style: S.serifProduct,
        fill: palette.brand,
        align: 'center',
    });
    if (was) {
        text(b, card, {
            name: 'Price',
            x: 66,
            y: 522,
            text: price,
            style: S.priceS,
            fill: palette.sale,
        });
        text(b, card, {
            name: 'Original',
            x: 154,
            y: 524,
            text: was,
            style: S.caption,
            fill: palette.tertiary,
        });
    } else {
        text(b, card, {
            name: 'Price',
            x: 0,
            y: 522,
            width: 300,
            text: price,
            style: S.priceS,
            fill: palette.ink,
            align: 'center',
        });
    }
    const sw = b.frame({
        name: 'Swatches',
        parent: card,
        x: 102,
        y: 550,
        layout: 'horizontal',
        gap: 6,
        fill: 'none',
        sizingH: 'hug',
        sizingV: 'hug',
    });
    for (const c of [
        palette.brand,
        palette.accent,
        palette.gold,
        palette.base,
    ]) {
        b.ellipse({
            name: 'Swatch',
            parent: sw,
            x: 0,
            y: 0,
            width: 10,
            height: 10,
            fill: c,
            stroke: '#D6CCC2',
        });
    }
    return card;
}

/* ------------------------------------------------------------------ */
/* Collection tile                                                    */
/* ------------------------------------------------------------------ */

export function collectionTile(
    b,
    { parent, x, y, image, title, sub, palette = C },
) {
    const tile = b.frame({
        name: `Collection / ${title}`,
        parent,
        x,
        y,
        width: 360,
        height: 520,
        fill: palette.base,
        clip: true,
    });
    b.image({
        name: 'Photo',
        parent: tile,
        x: 0,
        y: 0,
        width: 360,
        height: 520,
        path: image,
        mode: 'fill',
    });
    b.rect({
        name: 'Scrim',
        parent: tile,
        x: 0,
        y: 0,
        width: 360,
        height: 520,
        fill: {
            type: 'linearGradient',
            stops: ['#00000000', '#00000099'],
            from: [0, 0],
            to: [0, 1],
        },
    });
    b.text({
        name: 'Eyebrow',
        parent: tile,
        x: 0,
        y: 396,
        width: 360,
        text: sub,
        style: S.eyebrowSm,
        fill: palette.base80,
        align: 'center',
    });
    b.text({
        name: 'Title',
        parent: tile,
        x: 0,
        y: 420,
        width: 360,
        text: title,
        style: S.h3,
        fill: palette.white,
        align: 'center',
    });
    b.text({
        name: 'CTA',
        parent: tile,
        x: 0,
        y: 476,
        width: 360,
        text: 'LIHAT KOLEKSI →',
        style: S.eyebrowSm,
        fill: palette.gold,
        align: 'center',
    });
    return tile;
}

/* ------------------------------------------------------------------ */
/* Homepage                                                           */
/* ------------------------------------------------------------------ */

export function buildStorefront(b) {
    const page = b.frame({
        name: 'Storefront / Homepage',
        x: 0,
        y: 0,
        width: W,
        height: 5332,
        fill: C.white,
        clip: true,
    });

    /* Announcement + Hero ------------------------------------------------ */
    b.rect({
        name: 'Announcement',
        parent: page,
        x: 0,
        y: 0,
        width: W,
        height: 36,
        fill: C.brand,
    });
    b.text({
        name: 'Announcement Text',
        parent: page,
        x: 0,
        y: 11,
        width: W,
        text: 'GRATIS ONGKIR UNTUK PESANAN DI ATAS RP 500.000',
        style: S.eyebrowSm,
        fill: C.base,
        align: 'center',
    });

    const hero = b.frame({
        name: 'Hero',
        parent: page,
        x: 0,
        y: 36,
        width: W,
        height: 760,
        fill: C.brand,
        clip: true,
    });
    b.image({
        name: 'Hero Photo',
        parent: hero,
        x: 0,
        y: 0,
        width: W,
        height: 760,
        path: IMG.hero,
        mode: 'fill',
    });
    b.rect({
        name: 'Hero Scrim',
        parent: hero,
        x: 0,
        y: 0,
        width: W,
        height: 760,
        fill: '#00000059',
    });
    instance(b, {
        component: { __set: 'setHeader' },
        parent: hero,
        x: 0,
        y: 0,
        props: { State: 'Transparent' },
    });

    b.text({
        name: 'Hero Eyebrow',
        parent: hero,
        x: 0,
        y: 196,
        width: W,
        text: 'KOLEKSI EKSKLUSIF · 2026',
        style: S.eyebrow,
        fill: C.base,
        align: 'center',
    });
    b.text({
        name: 'Hero Title 1',
        parent: hero,
        x: 0,
        y: 240,
        width: W,
        text: 'Keanggunan',
        style: S.hero,
        fill: C.white,
        align: 'center',
    });
    b.text({
        name: 'Hero Title 2',
        parent: hero,
        x: 0,
        y: 316,
        width: W,
        text: 'Syari',
        style: S.hero,
        fill: '#FFFFFFCC',
        align: 'center',
    });
    b.text({
        name: 'Hero Description',
        parent: hero,
        x: 440,
        y: 430,
        width: 560,
        text: 'Busana syari elegan dengan bahan premium yang nyaman untuk keseharian dan momen istimewa.',
        style: S.bodyL,
        fill: '#FFFFFFE6',
        align: 'center',
    });
    instance(b, {
        component: { __set: 'setButton' },
        parent: hero,
        x: 596,
        y: 520,
        props: {
            Style: 'Ghost',
            Size: 'LG',
            State: 'Default',
            Label: 'LIHAT KOLEKSI',
        },
    });
    b.text({
        name: 'Scroll Hint',
        parent: hero,
        x: 0,
        y: 712,
        width: W,
        text: 'SCROLL',
        style: S.eyebrowSm,
        fill: '#F0EBE599',
        align: 'center',
    });

    /* Features bar ------------------------------------------------------- */
    const features = b.frame({
        name: 'Features Bar',
        parent: page,
        x: 0,
        y: 796,
        width: W,
        height: 104,
        fill: C.white,
    });
    b.rect({
        name: 'Top Hairline',
        parent: features,
        x: 0,
        y: 0,
        width: W,
        height: 1,
        fill: C.brand10,
    });
    const featureData = [
        ['MATERIAL PREMIUM PILIHAN', 'Lembut, adem, dan jatuh anggun'],
        ['JAHITAN BUTIK SYARI', 'Detail rapi & kualitas teruji'],
        ['LAYANAN CS PERSONAL', 'Siap bantu ukuran & pesanan'],
        ['PENGIRIMAN SELURUH INDONESIA', 'JNE, J&T, SiCepat & lainnya'],
    ];
    featureData.forEach(([title], i) => {
        instance(b, {
            component: { __set: 'setFeature' },
            parent: features,
            x: 96 + i * 328,
            y: 28,
            props: { Title: title },
        });
    });

    /* Flash sale --------------------------------------------------------- */
    const flash = b.frame({
        name: 'Flash Sale Section',
        parent: page,
        x: 0,
        y: 900,
        width: W,
        height: 1050,
        fill: C.white,
    });
    const panel = b.frame({
        name: 'Flash Sale Panel',
        parent: flash,
        x: 64,
        y: 40,
        width: 1312,
        height: 320,
        fill: C.brand,
        clip: true,
    });
    b.text({
        name: 'Panel Eyebrow',
        parent: panel,
        x: 40,
        y: 36,
        text: 'FLASH SALE AKHIR PEKAN',
        style: S.eyebrow,
        fill: C.gold,
    });
    b.text({
        name: 'Panel Title',
        parent: panel,
        x: 40,
        y: 68,
        text: 'Diskon hingga 30%.',
        style: S.h3,
        fill: C.white,
    });
    b.text({
        name: 'Panel Description',
        parent: panel,
        x: 40,
        y: 124,
        width: 540,
        text: 'Koleksi pilihan dengan harga istimewa. Berakhir dalam beberapa jam ke depan — selama kuota masih tersedia.',
        style: S.body,
        fill: '#F0EBE5CC',
    });
    b.text({
        name: 'Panel CTA',
        parent: panel,
        x: 40,
        y: 196,
        text: 'LIHAT SEMUA FLASH SALE →',
        style: S.eyebrowSm,
        fill: C.gold,
    });
    b.text({
        name: 'Quota Label',
        parent: panel,
        x: 40,
        y: 250,
        text: 'TERPAKAI 68 DARI 100 KUOTA',
        style: S.micro,
        fill: '#F0EBE5CC',
    });
    b.text({
        name: 'Quota Left',
        parent: panel,
        x: 380,
        y: 250,
        width: 200,
        text: 'SISA 32',
        style: S.micro,
        fill: C.gold,
        align: 'right',
    });
    const quota = b.frame({
        name: 'Quota Track',
        parent: panel,
        x: 40,
        y: 272,
        width: 540,
        height: 6,
        fill: '#FFFFFF33',
        clip: true,
    });
    b.rect({
        name: 'Quota Fill',
        parent: quota,
        x: 0,
        y: 0,
        width: 367,
        height: 6,
        fill: C.gold,
    });

    // countdown blocks
    const countdown = b.frame({
        name: 'Countdown',
        parent: panel,
        x: 800,
        y: 36,
        layout: 'horizontal',
        gap: 10,
        fill: 'none',
        sizingH: 'hug',
        sizingV: 'hug',
    });
    for (const [value, unit] of [
        ['02', 'JAM'],
        ['14', 'MENIT'],
        ['36', 'DETIK'],
    ]) {
        const block = b.frame({
            name: `Block ${unit}`,
            parent: countdown,
            width: 76,
            height: 76,
            fill: '#FFFFFF1A',
            stroke: '#C5A05966',
        });
        b.text({
            name: `Value ${unit}`,
            parent: block,
            x: 0,
            y: 16,
            width: 76,
            text: value,
            style: S.priceL,
            fill: C.white,
            align: 'center',
        });
        b.text({
            name: `Unit ${unit}`,
            parent: block,
            x: 0,
            y: 48,
            width: 76,
            text: unit,
            style: S.eyebrowSm,
            fill: C.gold,
            align: 'center',
        });
    }
    b.text({
        name: 'Countdown Label',
        parent: panel,
        x: 800,
        y: 124,
        text: 'BERAKHIR DALAM',
        style: S.eyebrowSm,
        fill: C.gold,
    });
    b.text({
        name: 'Countdown Note',
        parent: panel,
        x: 1000,
        y: 156,
        width: 272,
        text: 'Harga kembali normal setelah waktu habis.',
        style: S.caption,
        fill: '#F0EBE599',
        align: 'right',
    });

    const flashProducts = [
        {
            image: IMG.products[0],
            category: 'ABAYA',
            name: 'Abaya Layla — Rosewood',
            price: 'Rp 489.000',
            was: 'Rp 699.000',
            badge: '-30%',
        },
        {
            image: IMG.products[1],
            category: 'KHIMAR',
            name: 'Khimar Noor — Ivory',
            price: 'Rp 385.000',
            was: 'Rp 550.000',
            badge: '-30%',
        },
        {
            image: IMG.products[2],
            category: 'GAMIS',
            name: 'Gamis Aisha — Olive',
            price: 'Rp 524.000',
            was: 'Rp 749.000',
            badge: '-30%',
        },
        {
            image: IMG.products[3],
            category: 'GAMIS',
            name: 'Gamis Zahra — Sand',
            price: 'Rp 460.000',
            was: 'Rp 658.000',
            badge: '-30%',
        },
    ];
    flashProducts.forEach((p, i) =>
        productCard(b, { parent: flash, x: 64 + i * 328, y: 392, ...p }),
    );

    /* New arrivals ------------------------------------------------------- */
    const arrivals = b.frame({
        name: 'New Arrivals',
        parent: page,
        x: 0,
        y: 1950,
        width: W,
        height: 990,
        fill: C.white,
    });
    b.text({
        name: 'Eyebrow',
        parent: arrivals,
        x: 0,
        y: 104,
        width: W,
        text: 'KOLEKSI TERBARU',
        style: S.eyebrow,
        fill: C.accent,
        align: 'center',
    });
    b.text({
        name: 'Title',
        parent: arrivals,
        x: 0,
        y: 130,
        width: W,
        text: 'Pilihan Terbaru.',
        style: S.h1,
        fill: C.brand,
        align: 'center',
    });
    b.text({
        name: 'Subtitle',
        parent: arrivals,
        x: 420,
        y: 216,
        width: 600,
        text: 'Siluet tenang, bahan yang jatuh anggun, dan detail yang dibuat untuk dipakai setiap hari.',
        style: S.body,
        fill: C.secondary,
        align: 'center',
    });

    const arrivalProducts = [
        {
            image: IMG.products[1],
            category: 'ABAYA',
            name: 'Abaya Layla — Rosewood',
            price: 'Rp 699.000',
            badge: 'BARU',
        },
        {
            image: IMG.products[0],
            category: 'KHIMAR',
            name: 'Khimar Noor — Ivory',
            price: 'Rp 550.000',
        },
        {
            image: IMG.products[3],
            category: 'GAMIS',
            name: 'Gamis Aisha — Olive',
            price: 'Rp 749.000',
            soldOut: true,
        },
        {
            image: IMG.products[2],
            category: 'GAMIS',
            name: 'Gamis Zahra — Sand',
            price: 'Rp 658.000',
        },
    ];
    arrivalProducts.forEach((p, i) =>
        productCard(b, { parent: arrivals, x: 64 + i * 328, y: 296, ...p }),
    );

    b.text({
        name: 'All Link',
        parent: arrivals,
        x: 0,
        y: 910,
        width: W,
        text: 'LIHAT SEMUA KOLEKSI →',
        style: S.eyebrowSm,
        fill: C.brand,
        align: 'center',
    });
    b.rect({
        name: 'All Link Rule',
        parent: arrivals,
        x: 612,
        y: 936,
        width: 216,
        height: 1,
        fill: C.brand25,
    });

    /* Collections -------------------------------------------------------- */
    const collections = b.frame({
        name: 'Collections',
        parent: page,
        x: 0,
        y: 2940,
        width: W,
        height: 760,
        fill: C.white,
    });
    b.rect({
        name: 'Top Rule',
        parent: collections,
        x: 0,
        y: 0,
        width: W,
        height: 1,
        fill: C.brand10,
    });
    b.rect({
        name: 'Bottom Rule',
        parent: collections,
        x: 0,
        y: 759,
        width: W,
        height: 1,
        fill: C.brand10,
    });
    b.text({
        name: 'Eyebrow',
        parent: collections,
        x: 0,
        y: 56,
        width: W,
        text: 'JELAJAHI',
        style: S.eyebrow,
        fill: C.accent,
        align: 'center',
    });
    b.text({
        name: 'Title',
        parent: collections,
        x: 0,
        y: 82,
        width: W,
        text: 'Koleksi Pilihan',
        style: S.h2,
        fill: C.brand,
        align: 'center',
    });
    const tiles = [
        {
            image: IMG.collections[0],
            title: 'Abaya Series',
            sub: 'SILUET PANJANG',
        },
        {
            image: IMG.collections[1],
            title: 'Khimar Series',
            sub: 'LAPIS LEMBUT',
        },
        {
            image: IMG.collections[2],
            title: 'Gamis Series',
            sub: 'UNTUK SEHARI-HARI',
        },
        {
            image: IMG.collections[3],
            title: 'Tunik Series',
            sub: 'POTONGAN RINGAN',
        },
    ];
    tiles.forEach((t, i) =>
        collectionTile(b, { parent: collections, x: i * 360, y: 200, ...t }),
    );

    /* Promo banners ------------------------------------------------------ */
    const promo = b.frame({
        name: 'Promo Banners',
        parent: page,
        x: 0,
        y: 3700,
        width: W,
        height: 512,
        fill: C.white,
    });
    const promos = [
        {
            title: 'Kapsul Linen',
            desc: 'Warna netral untuk lapisan yang mudah dipadukan.',
            image: IMG.promo[0],
        },
        {
            title: 'Hadiah untuk Sahabat',
            desc: 'Kartu pesan dan pembungkus butik untuk setiap hadiah.',
            image: IMG.promo[1],
        },
    ];
    promos.forEach((p, i) => {
        const x = 64 + i * 674;
        const tile = b.frame({
            name: `Promo / ${p.title}`,
            parent: promo,
            x,
            y: 96,
            width: 626,
            height: 320,
            fill: C.base,
        });
        b.image({
            name: 'Photo',
            parent: tile,
            x: 0,
            y: 0,
            width: 626,
            height: 244,
            path: p.image,
            mode: 'fill',
        });
        b.text({
            name: 'Title',
            parent: tile,
            x: 24,
            y: 258,
            text: p.title,
            style: S.h4,
            fill: C.brand,
        });
        b.text({
            name: 'Description',
            parent: tile,
            x: 24,
            y: 294,
            width: 560,
            text: p.desc,
            style: S.caption,
            fill: C.secondary,
        });
        b.text({
            name: 'Arrow',
            parent: tile,
            x: 578,
            y: 266,
            text: '→',
            style: S.label,
            fill: C.brand,
        });
    });

    /* Newsletter --------------------------------------------------------- */
    const news = b.frame({
        name: 'Newsletter',
        parent: page,
        x: 0,
        y: 4212,
        width: W,
        height: 560,
        fill: C.white,
    });
    b.vec({
        name: 'Mail Icon',
        parent: news,
        x: 708,
        y: 80,
        width: 24,
        height: 24,
        path: 'M3 6 H21 V18 H3 Z M3 6 L12 13 L21 6',
        stroke: C.brand,
        strokeWeight: 1,
    });
    b.text({
        name: 'Title',
        parent: news,
        x: 0,
        y: 132,
        width: W,
        text: 'Sahabat Karima',
        style: S.h2,
        fill: C.brand,
        align: 'center',
    });
    b.text({
        name: 'Subtitle',
        parent: news,
        x: 320,
        y: 204,
        width: 800,
        text: 'AKSES AWAL KOLEKSI TERBATAS DAN PENAWARAN EKSKLUSIF',
        style: S.eyebrowSm,
        fill: C.tertiary,
        align: 'center',
    });
    b.rect({
        name: 'Input Rule',
        parent: news,
        x: 420,
        y: 316,
        width: 600,
        height: 1,
        fill: C.brand25,
    });
    b.text({
        name: 'Placeholder',
        parent: news,
        x: 420,
        y: 284,
        text: 'Masukkan alamat email Anda',
        style: S.body,
        fill: C.tertiary,
    });
    b.text({
        name: 'Action',
        parent: news,
        x: 900,
        y: 288,
        width: 120,
        text: 'DAFTAR',
        style: S.button,
        fill: C.brand,
        align: 'right',
    });

    /* Footer ------------------------------------------------------------- */
    const footer = b.frame({
        name: 'Footer Slot',
        parent: page,
        x: 0,
        y: 4772,
        width: W,
        height: 560,
        fill: 'none',
    });
    instance(b, {
        component: { __set: 'setFooter' },
        parent: footer,
        x: 0,
        y: 0,
    });

    return page;
}
