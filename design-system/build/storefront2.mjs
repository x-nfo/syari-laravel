/**
 * Page 03 · Storefront — homepage variant 2.
 *
 * Same catalogue and component geometry, different brand direction:
 * dusty rose #E3AEBE as the primary field, deep plum #3A2530 as the anchor,
 * muted brass #B08D57 for detail. Rose never carries body copy — body text
 * stays on plum or ink so contrast holds.
 */

import { S } from './components.mjs';
import { IMG, productCard, collectionTile } from './storefront.mjs';

const W = 1440;

export const P2 = {
    base: '#FAF6F7',
    brand: '#3A2530',
    accent: '#8E4F66',
    ink: '#2B2024',
    gold: '#B08D57',
    sale: '#B3261E',
    white: '#FFFFFF',
    rose: '#E3AEBE',
    roseSoft: '#F7EBEF',
    roseDeep: '#C98DA1',
    tertiary: '#9A8A90',
    secondary: '#6B5B62',
    border: '#EADDE1',
    brand25: '#3A253040',
    brand15: '#3A253026',
    brand10: '#3A25301A',
    white85: '#FFFFFFD9',
    base80: '#FAF6F7CC',
    base60: '#FAF6F799',
    deep80: '#3A2530CC',
    rose40: '#E3AEBE66',
};

const M = {
    pilih: IMG.products[0],
    khimar: IMG.products[1],
    gamis: IMG.products[2],
    tunik: IMG.products[3],
};

function t(b, parent, o) {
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
    });
}

function header(b, page, y) {
    const h = b.frame({
        name: 'Header 2',
        parent: page,
        x: 0,
        y,
        width: W,
        height: 64,
        fill: P2.base,
    });
    b.rect({
        name: 'Header Rule',
        parent: h,
        x: 0,
        y: 63,
        width: W,
        height: 1,
        fill: P2.border,
    });
    b.text({
        name: 'Wordmark',
        parent: h,
        x: 64,
        y: 20,
        text: 'KARIMA SYARI',
        fontFamily: 'Marcellus',
        fontSize: 18,
        lineHeight: 24,
        letterSpacing: 4.2,
        fill: P2.brand,
    });
    const nav = b.frame({
        name: 'Nav',
        parent: h,
        x: 520,
        y: 24,
        layout: 'horizontal',
        gap: 32,
        fill: 'none',
        sizingH: 'hug',
        sizingV: 'hug',
    });
    for (const item of ['PILIHAN', 'KOLEKSI', 'JOURNAL', 'TENTANG KAMI']) {
        b.text({
            name: `Nav / ${item}`,
            parent: nav,
            text: item,
            style: S.nav,
            fill: P2.brand,
        });
    }
    const utils = b.frame({
        name: 'Utilities',
        parent: h,
        x: 1216,
        y: 24,
        layout: 'horizontal',
        gap: 24,
        fill: 'none',
        sizingH: 'hug',
        sizingV: 'hug',
    });
    for (const item of ['CARI', 'AKUN', 'BAG (0)']) {
        b.text({
            name: `Utility / ${item}`,
            parent: utils,
            text: item,
            style: S.eyebrowSm,
            fill: P2.brand,
        });
    }
    return h;
}

function footer(b, page, y) {
    const f = b.frame({
        name: 'Footer 2',
        parent: page,
        x: 0,
        y,
        width: W,
        height: 560,
        fill: P2.brand,
    });
    b.text({
        name: 'Wordmark',
        parent: f,
        x: 64,
        y: 64,
        text: 'KARIMA SYARI',
        fontFamily: 'Marcellus',
        fontSize: 24,
        lineHeight: 30,
        letterSpacing: 5,
        fill: P2.base,
    });
    b.text({
        name: 'Tagline',
        parent: f,
        x: 64,
        y: 118,
        width: 320,
        text: 'Busana syari elegan dengan bahan premium yang nyaman untuk keseharian dan momen istimewa.',
        style: S.body,
        fill: P2.base60,
    });
    b.text({
        name: 'Location Label',
        parent: f,
        x: 64,
        y: 236,
        text: 'LOKASI',
        style: S.eyebrow,
        fill: P2.gold,
    });
    b.text({
        name: 'Location',
        parent: f,
        x: 64,
        y: 262,
        text: 'JAKARTA, INDONESIA',
        style: S.eyebrowSm,
        fill: P2.base80,
    });

    const cols = [
        ['KATEGORI', ['ABAYA', 'KHIMAR', 'GAMIS', 'TUNIK']],
        ['BANTUAN', ['PENGIRIMAN', 'PENGEMBALIAN', 'PANDUAN UKURAN', 'KONTAK']],
        ['TENTANG', ['TENTANG KAMI', 'JOURNAL', 'KARIR']],
    ];
    cols.forEach(([heading, links], i) => {
        const x = 480 + i * 280;
        t(b, f, {
            name: `Column / ${String(heading)}`,
            x,
            y: 64,
            text: heading,
            style: S.eyebrow,
            fill: P2.gold,
        });
        links.forEach((link, j) => {
            t(b, f, {
                name: `Link / ${String(link)}`,
                x,
                y: 100 + j * 30,
                text: link,
                style: S.caption,
                fill: P2.base60,
            });
        });
    });

    b.rect({
        name: 'Bottom Rule',
        parent: f,
        x: 64,
        y: 452,
        width: 1312,
        height: 1,
        fill: '#FFFFFF26',
    });
    t(b, f, {
        name: 'Copyright',
        x: 64,
        y: 480,
        text: '© 2026 KARIMA SYARI. SELURUH HAK DILINDUNGI.',
        style: S.micro,
        fill: P2.base60,
    });
    t(b, f, {
        name: 'Legal',
        x: 1040,
        y: 480,
        width: 336,
        text: 'KEBIJAKAN PRIVASI · SYARAT & KETENTUAN',
        style: S.micro,
        fill: P2.base60,
        align: 'right',
    });
    return f;
}

export function buildHomepage2(
    b,
    { name = 'Storefront / Homepage 2', y = 0, palette = P2 } = {},
) {
    const P = palette;
    const page = b.frame({
        name,
        x: 0,
        y,
        width: W,
        height: 1,
        fill: P.base,
        clip: true,
    });
    let cy = 0;

    /* Announcement ------------------------------------------------------- */
    b.rect({
        name: 'Announcement',
        parent: page,
        x: 0,
        y: 0,
        width: W,
        height: 36,
        fill: P.brand,
    });
    t(b, page, {
        name: 'Announcement Text',
        y: 11,
        width: W,
        text: 'KOLEKSI DUSTY ROSE — GRATIS ONGKIR UNTUK PESANAN DI ATAS RP 500.000',
        style: S.eyebrowSm,
        fill: P.rose,
        align: 'center',
    });
    cy = 36;

    /* Header ------------------------------------------------------------- */
    header(b, page, cy);
    cy += 64;

    /* Split hero --------------------------------------------------------- */
    const heroH = 680;
    const hero = b.frame({
        name: 'Hero Split',
        parent: page,
        x: 0,
        y: cy,
        width: W,
        height: heroH,
        fill: P.base,
        clip: true,
    });
    b.image({
        name: 'Hero Photo',
        parent: hero,
        x: 620,
        y: 0,
        width: 820,
        height: heroH,
        path: IMG.hero,
        mode: 'fill',
    });
    b.rect({
        name: 'Hero Photo Scrim',
        parent: hero,
        x: 620,
        y: 0,
        width: 820,
        height: heroH,
        fill: '#3A253033',
    });
    b.rect({
        name: 'Hero Divider',
        parent: hero,
        x: 619,
        y: 0,
        width: 1,
        height: heroH,
        fill: P.border,
    });
    t(b, hero, {
        name: 'Hero Eyebrow',
        x: 64,
        y: 150,
        text: 'KAMPANYE 2026 · DUSTY ROSE',
        style: S.eyebrow,
        fill: P.accent,
    });
    t(b, hero, {
        name: 'Hero Title 1',
        x: 64,
        y: 186,
        text: 'Warna',
        style: S.hero,
        fill: P.brand,
    });
    t(b, hero, {
        name: 'Hero Title 2',
        x: 64,
        y: 262,
        text: 'yang Tenang.',
        style: S.hero,
        fill: P.brand,
    });
    t(b, hero, {
        name: 'Hero Description',
        x: 64,
        y: 372,
        width: 440,
        text: 'Sentuhan dusty rose pada siluet syari yang tenang — lembut untuk dilihat, tegas pada potongan.',
        style: S.bodyL,
        fill: P.secondary,
    });
    b.rect({
        name: 'Hero CTA Primary',
        parent: hero,
        x: 64,
        y: 452,
        width: 208,
        height: 48,
        fill: P.rose,
    });
    t(b, hero, {
        name: 'Hero CTA Primary Label',
        x: 64,
        y: 468,
        width: 208,
        text: 'LIHAT KOLEKSI',
        style: S.button,
        fill: P.brand,
        align: 'center',
    });
    b.rect({
        name: 'Hero CTA Secondary',
        parent: hero,
        x: 288,
        y: 452,
        width: 168,
        height: 48,
        fill: 'none',
        stroke: P.brand25,
    });
    t(b, hero, {
        name: 'Hero CTA Secondary Label',
        x: 288,
        y: 468,
        width: 168,
        text: 'JOURNAL',
        style: S.button,
        fill: P.brand,
        align: 'center',
    });
    t(b, hero, {
        name: 'Hero Note',
        x: 64,
        y: 560,
        text: 'FOTOGRAFI KAMPANYE — JAKARTA, 2026',
        style: S.eyebrowSm,
        fill: P.tertiary,
    });
    b.rect({
        name: 'Hero Base Rule',
        parent: hero,
        x: 0,
        y: heroH - 6,
        width: 620,
        height: 6,
        fill: P.rose,
    });
    cy += heroH;

    /* Features ----------------------------------------------------------- */
    const featuresH = 108;
    const features = b.frame({
        name: 'Features Bar 2',
        parent: page,
        x: 0,
        y: cy,
        width: W,
        height: featuresH,
        fill: P.roseSoft,
    });
    b.rect({
        name: 'Top Rule',
        parent: features,
        x: 0,
        y: 0,
        width: W,
        height: 1,
        fill: P.border,
    });
    b.rect({
        name: 'Bottom Rule',
        parent: features,
        x: 0,
        y: featuresH - 1,
        width: W,
        height: 1,
        fill: P.border,
    });
    const featureData = [
        ['MATERIAL PREMIUM PILIHAN', 'Lembut, adem, dan jatuh anggun'],
        ['JAHITAN BUTIK SYARI', 'Detail rapi & kualitas teruji'],
        ['LAYANAN CS PERSONAL', 'Siap bantu ukuran & pesanan'],
        ['PENGIRIMAN SELURUH INDONESIA', 'JNE, J&T, SiCepat & lainnya'],
    ];
    featureData.forEach(([title, sub], i) => {
        const x = 96 + i * 328;
        b.rect({
            name: `Mark ${title}`,
            parent: features,
            x,
            y: 46,
            width: 6,
            height: 6,
            fill: P.roseDeep,
        });
        t(b, features, {
            name: `Title ${title}`,
            x: x + 18,
            y: 40,
            text: title,
            style: S.micro,
            fill: P.brand,
        });
        t(b, features, {
            name: `Sub ${title}`,
            x: x + 18,
            y: 58,
            text: sub,
            style: S.caption,
            fill: P.secondary,
        });
    });
    cy += featuresH;

    /* Signature products ------------------------------------------------- */
    const productsH = 880;
    const products = b.frame({
        name: 'Signature Edit',
        parent: page,
        x: 0,
        y: cy,
        width: W,
        height: productsH,
        fill: P.base,
    });
    t(b, products, {
        name: 'Eyebrow',
        x: 64,
        y: 72,
        text: 'SIGNATURE EDIT — DUSTY ROSE',
        style: S.eyebrow,
        fill: P.accent,
    });
    t(b, products, {
        name: 'Title',
        x: 64,
        y: 96,
        width: 900,
        text: 'Siluet Baru, Warna Tenang.',
        style: S.h2,
        fill: P.brand,
    });
    t(b, products, {
        name: 'All Link',
        x: 1140,
        y: 114,
        width: 236,
        text: 'LIHAT SEMUA →',
        style: S.eyebrowSm,
        fill: P.brand,
        align: 'right',
    });
    b.rect({
        name: 'Header Rule',
        parent: products,
        x: 64,
        y: 184,
        width: 1312,
        height: 1,
        fill: P.border,
    });
    const cards = [
        {
            image: M.pilih,
            category: 'ABAYA',
            name: 'Abaya Layla — Rose',
            price: 'Rp 699.000',
            badge: 'BARU',
        },
        {
            image: M.khimar,
            category: 'KHIMAR',
            name: 'Khimar Noor — Ivory',
            price: 'Rp 550.000',
        },
        {
            image: M.gamis,
            category: 'GAMIS',
            name: 'Gamis Aisha — Plum',
            price: 'Rp 749.000',
            soldOut: true,
        },
        {
            image: M.tunik,
            category: 'TUNIK',
            name: 'Tunik Zahra — Sand',
            price: 'Rp 658.000',
        },
    ];
    cards.forEach((p, i) =>
        productCard(b, {
            parent: products,
            x: 64 + i * 328,
            y: 214,
            palette: P,
            ...p,
        }),
    );
    cy += productsH;

    /* Collections -------------------------------------------------------- */
    const collectionsH = 720;
    const collections = b.frame({
        name: 'Collections 2',
        parent: page,
        x: 0,
        y: cy,
        width: W,
        height: collectionsH,
        fill: P.white,
    });
    b.rect({
        name: 'Top Rule',
        parent: collections,
        x: 0,
        y: 0,
        width: W,
        height: 1,
        fill: P.border,
    });
    b.rect({
        name: 'Bottom Rule',
        parent: collections,
        x: 0,
        y: collectionsH - 1,
        width: W,
        height: 1,
        fill: P.border,
    });
    t(b, collections, {
        name: 'Eyebrow',
        y: 56,
        width: W,
        text: 'JELAJAHI',
        style: S.eyebrow,
        fill: P.accent,
        align: 'center',
    });
    t(b, collections, {
        name: 'Title',
        y: 82,
        width: W,
        text: 'Koleksi Pilihan',
        style: S.h2,
        fill: P.brand,
        align: 'center',
    });
    const tiles = [
        [IMG.collections[0], 'Abaya Series', 'SILUET PANJANG'],
        [IMG.collections[1], 'Khimar Series', 'LAPIS LEMBUT'],
        [IMG.collections[2], 'Gamis Series', 'UNTUK SEHARI-HARI'],
        [IMG.collections[3], 'Tunik Series', 'POTONGAN RINGAN'],
    ];
    tiles.forEach(([image, title, sub], i) =>
        collectionTile(b, {
            parent: collections,
            x: i * 360,
            y: 170,
            image,
            title,
            sub,
            palette: P,
        }),
    );
    cy += collectionsH;

    /* Curator quote ------------------------------------------------------ */
    const quoteH = 220;
    const quote = b.frame({
        name: 'Curator Note',
        parent: page,
        x: 0,
        y: cy,
        width: W,
        height: quoteH,
        fill: P.brand,
    });
    t(b, quote, {
        name: 'Eyebrow',
        y: 52,
        width: W,
        text: 'CATATAN KURATOR',
        style: S.eyebrow,
        fill: P.rose,
        align: 'center',
    });
    t(b, quote, {
        name: 'Quote',
        y: 82,
        width: 1000,
        x: 220,
        text: '“Warna yang lembut tidak berarti suara yang pelan.”',
        style: S.h3,
        fill: P.base,
        align: 'center',
    });
    t(b, quote, {
        name: 'Attribution',
        y: 158,
        width: W,
        text: 'TIM DESAIN KARIMA — STUDIO JAKARTA',
        style: S.eyebrowSm,
        fill: P.rose,
        align: 'center',
    });
    cy += quoteH;

    /* Rose capsule promo ------------------------------------------------ */
    const promoH = 620;
    const promo = b.frame({
        name: 'Capsule Promo',
        parent: page,
        x: 0,
        y: cy,
        width: W,
        height: promoH,
        fill: P.base,
    });
    const panel = b.frame({
        name: 'Promo Panel',
        parent: promo,
        x: 64,
        y: 64,
        width: 1312,
        height: 492,
        fill: P.rose,
        clip: true,
    });
    b.image({
        name: 'Photo',
        parent: panel,
        x: 0,
        y: 0,
        width: 560,
        height: 492,
        path: IMG.promo[0],
        mode: 'fill',
    });
    b.rect({
        name: 'Photo Edge',
        parent: panel,
        x: 559,
        y: 0,
        width: 1,
        height: 492,
        fill: P.roseDeep,
    });
    t(b, panel, {
        name: 'Eyebrow',
        x: 616,
        y: 88,
        text: 'KAPSUL TERBATAS',
        style: S.eyebrow,
        fill: P.brand,
    });
    t(b, panel, {
        name: 'Title',
        x: 616,
        y: 120,
        text: 'Linen & Rose',
        style: S.h2,
        fill: P.brand,
    });
    t(b, panel, {
        name: 'Description',
        x: 616,
        y: 196,
        width: 600,
        text: 'Dua belas potongan dengan palet dusty rose, plum, dan brass. Dijahit terbatas — hanya untuk satu musim.',
        style: S.body,
        fill: P.brand,
    });
    [
        ['#E3AEBE', 'Rose'],
        ['#3A2530', 'Plum'],
        ['#B08D57', 'Brass'],
        ['#FAF6F7', 'Linen'],
    ].forEach(([hex, name], i) => {
        b.ellipse({
            name: `Swatch ${name}`,
            parent: panel,
            x: 616 + i * 44,
            y: 300,
            width: 28,
            height: 28,
            fill: hex,
            stroke: i === 3 ? P.roseDeep : P.brand,
        });
        t(b, panel, {
            name: `Swatch Label ${name}`,
            x: 616 + i * 44 - 8,
            y: 336,
            width: 44,
            text: name.toUpperCase(),
            style: S.micro,
            fill: P.brand,
            align: 'center',
        });
    });
    b.rect({
        name: 'CTA Rule',
        parent: panel,
        x: 616,
        y: 404,
        width: 244,
        height: 1,
        fill: P.brand,
    });
    t(b, panel, {
        name: 'CTA',
        x: 616,
        y: 416,
        text: 'LIHAT KAPSUL →',
        style: S.eyebrowSm,
        fill: P.brand,
    });
    t(b, panel, {
        name: 'Note',
        x: 1014,
        y: 416,
        width: 234,
        text: '12 POTONGAN · EDISI MUSIM INI',
        style: S.micro,
        fill: P.brand,
        align: 'right',
    });
    cy += promoH;

    /* Newsletter --------------------------------------------------------- */
    const newsH = 520;
    const news = b.frame({
        name: 'Newsletter 2',
        parent: page,
        x: 0,
        y: cy,
        width: W,
        height: newsH,
        fill: P.brand,
    });
    t(b, news, {
        name: 'Eyebrow',
        y: 80,
        width: W,
        text: 'NEWSLETTER',
        style: S.eyebrow,
        fill: P.gold,
        align: 'center',
    });
    t(b, news, {
        name: 'Title',
        y: 108,
        width: W,
        text: 'Sahabat Karima',
        style: S.h2,
        fill: P.base,
        align: 'center',
    });
    t(b, news, {
        name: 'Subtitle',
        x: 320,
        y: 190,
        width: 800,
        text: 'AKSES AWAL KOLEKSI TERBATAS DAN PENAWARAN EKSKLUSIF',
        style: S.eyebrowSm,
        fill: P.rose,
        align: 'center',
    });
    b.rect({
        name: 'Input Rule',
        parent: news,
        x: 420,
        y: 302,
        width: 600,
        height: 1,
        fill: P.rose40,
    });
    t(b, news, {
        name: 'Placeholder',
        x: 420,
        y: 270,
        text: 'Masukkan alamat email Anda',
        style: S.body,
        fill: P.base60,
    });
    t(b, news, {
        name: 'Action',
        x: 900,
        y: 274,
        width: 120,
        text: 'DAFTAR',
        style: S.button,
        fill: P.rose,
        align: 'right',
    });
    t(b, news, {
        name: 'Fine Print',
        y: 340,
        width: W,
        text: 'Kami tidak mengirim spam. Berhenti berlangganan kapan saja.',
        style: S.caption,
        fill: P.base60,
        align: 'center',
    });
    cy += newsH;

    /* Footer ------------------------------------------------------------- */
    footer(b, page, cy);
    cy += 560;

    b.set(page, { height: cy });
    return page;
}
