/**
 * Foundations pages: cover, colour, type, space, motion, iconography.
 */

import { brand, theme, easingCurves } from './tokens.mjs';
import { C, S, iconPath } from './components.mjs';

const PAGE_BG = '#F7F3EE';
const PAD = 64;
const BOARD_W = 1440;

export { PAGE_BG };

function header(b, board, { num, title, desc }) {
    b.text({
        name: 'Eyebrow',
        parent: board,
        x: PAD,
        y: 64,
        text: `${num} — ${title.toUpperCase()}`,
        style: S.eyebrow,
        fill: C.accent,
    });
    b.text({
        name: 'Title',
        parent: board,
        x: PAD,
        y: 92,
        text: title,
        style: S.h2,
        fill: C.brand,
    });
    if (desc) {
        b.text({
            name: 'Description',
            parent: board,
            x: PAD,
            y: 158,
            text: desc,
            style: S.body,
            fill: C.secondary,
            width: 840,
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

function rule(b, board, { x = PAD, y, width = 1312, color = '#EFE8DF' }) {
    b.rect({
        name: 'Rule',
        parent: board,
        x,
        y,
        width,
        height: 1,
        fill: color,
    });
}

/* ------------------------------------------------------------------ */
/* 00 · Cover                                                         */
/* ------------------------------------------------------------------ */

export function buildCover(b, { imagePath }) {
    const root = b.frame({
        name: 'Cover / Karima Design System',
        x: 0,
        y: 0,
        width: 1600,
        height: 1000,
        fill: brand.primary.hex,
        clip: true,
    });
    b.image({
        name: 'Cover Art',
        parent: root,
        x: 800,
        y: 0,
        width: 800,
        height: 1000,
        path: imagePath,
        mode: 'fill',
    });
    b.rect({
        name: 'Scrim',
        parent: root,
        x: 800,
        y: 0,
        width: 800,
        height: 1000,
        fill: {
            type: 'linearGradient',
            stops: ['#4A201E99', '#4A201E00'],
            from: [0, 0],
            to: [1, 0],
        },
    });

    // Masthead
    b.text({
        name: 'Wordmark',
        parent: root,
        x: 96,
        y: 88,
        text: 'KARIMA SYARI',
        fontFamily: 'Marcellus',
        fontSize: 22,
        lineHeight: 28,
        letterSpacing: 8,
        fill: C.base,
    });
    b.text({
        name: 'Wordmark Sub',
        parent: root,
        x: 98,
        y: 124,
        text: 'BUTIK SYARI · JAKARTA',
        style: S.eyebrowSm,
        fill: '#F0EBE599',
    });
    b.text({
        name: 'Edition Top',
        parent: root,
        x: 1104,
        y: 94,
        width: 400,
        text: 'DESIGN SYSTEM / 01',
        style: S.eyebrowSm,
        fill: C.gold,
        align: 'right',
    });

    // Title block
    b.text({
        name: 'Eyebrow',
        parent: root,
        x: 96,
        y: 348,
        text: 'BRAND & INTERFACE SYSTEM',
        style: S.eyebrow,
        fill: C.gold,
    });
    b.text({
        name: 'Title',
        parent: root,
        x: 96,
        y: 382,
        width: 640,
        text: 'Keanggunan\nyang terukur.',
        fontFamily: 'Marcellus',
        fontSize: 96,
        lineHeight: 100,
        letterSpacing: -1.5,
        fill: C.base,
    });
    b.rect({
        name: 'Gold Rule',
        parent: root,
        x: 96,
        y: 616,
        width: 64,
        height: 1,
        fill: C.gold,
    });
    b.text({
        name: 'Intro',
        parent: root,
        x: 96,
        y: 648,
        width: 460,
        text: 'Sistem desain yang menyatukan token, komponen, dan pola storefront Karima Syari — dari linen hangat hingga burgundy yang dalam.',
        style: S.bodyL,
        fill: '#F0EBE5CC',
    });
    b.text({
        name: 'Disciplines',
        parent: root,
        x: 96,
        y: 796,
        text: 'TOKENS · COMPONENTS · STOREFRONT',
        style: S.eyebrowSm,
        fill: '#C5A059CC',
    });

    // Footer meta
    b.rect({
        name: 'Bottom Rule',
        parent: root,
        x: 96,
        y: 880,
        width: 640,
        height: 1,
        fill: '#FFFFFF1A',
    });
    b.text({
        name: 'Edition',
        parent: root,
        x: 96,
        y: 904,
        text: 'EDITION 1.0 — DECEMBER 2026',
        style: S.eyebrowSm,
        fill: '#F0EBE599',
    });
    const dots = [
        brand.base.hex,
        brand.primary.hex,
        brand.accent.hex,
        brand.ink.hex,
        brand.gold.hex,
        brand.sale.hex,
    ];
    dots.forEach((hex, i) => {
        b.ellipse({
            name: `Dot / ${i + 1}`,
            parent: root,
            x: 96 + i * 30,
            y: 944,
            width: 18,
            height: 18,
            fill: hex,
            stroke: hex === brand.base.hex ? '#F0EBE566' : undefined,
        });
    });
    b.text({
        name: 'Palette Note',
        parent: root,
        x: 294,
        y: 948,
        text: 'WARM LINEN / BURGUNDY / ROSEWOOD / GOLD',
        style: S.eyebrowSm,
        fill: '#F0EBE599',
    });
    return root;
}

/* ------------------------------------------------------------------ */
/* 01 · Colour                                                         */
/* ------------------------------------------------------------------ */

export function buildBrandColorBoard(b, { y = 0 } = {}) {
    const H = 1420;
    const board = b.frame({
        name: 'Foundations / Colour — Brand',
        x: 0,
        y,
        width: BOARD_W,
        height: H,
        fill: C.white,
    });
    header(b, board, {
        num: '01 · FOUNDATIONS',
        title: 'Colour',
        desc: 'Linen hangat sebagai kanvas, burgundy sebagai suara utama, dan emas sebagai aksen. Rasio 60/30/10 menjaga halaman tetap editorial, bukan ramai.',
    });

    // Usage strip
    b.text({
        name: 'Usage Label',
        parent: board,
        x: PAD,
        y: 232,
        text: 'USAGE 60 / 30 / 10',
        style: S.micro,
        fill: C.tertiary,
    });
    const bar = b.frame({
        name: 'Usage Bar',
        parent: board,
        x: PAD,
        y: 256,
        width: 480,
        height: 12,
        fill: 'none',
        clip: true,
    });
    b.rect({
        name: 'Linen 60%',
        parent: bar,
        x: 0,
        y: 0,
        width: 288,
        height: 12,
        fill: C.base,
    });
    b.rect({
        name: 'Burgundy 30%',
        parent: bar,
        x: 288,
        y: 0,
        width: 144,
        height: 12,
        fill: C.brand,
    });
    b.rect({
        name: 'Gold 10%',
        parent: bar,
        x: 432,
        y: 0,
        width: 48,
        height: 12,
        fill: C.gold,
    });
    b.text({
        name: 'Usage Note',
        parent: board,
        x: 576,
        y: 250,
        width: 800,
        text: 'Gunakan warna brand untuk bidang besar dan tipografi. Emas tidak pernah menjadi warna teks paragraf — hanya garis, label, dan aksen 1px.',
        style: S.caption,
        fill: C.tertiary,
    });

    // Brand palette
    label(b, board, { y: 304, text: 'BRAND PALETTE · CORE SIX' });
    const colors = [
        { name: 'Warm Linen', hex: brand.base.hex, token: 'base/base' },
        {
            name: 'Deep Burgundy',
            hex: brand.primary.hex,
            token: 'base/primary',
        },
        { name: 'Rosewood', hex: brand.accent.hex, token: 'base/accent' },
        { name: 'Espresso Ink', hex: brand.ink.hex, token: 'base/ink' },
        { name: 'Antique Gold', hex: brand.gold.hex, token: 'base/gold' },
        { name: 'Sale Red', hex: brand.sale.hex, token: 'base/sale' },
    ];
    colors.forEach((c, i) => {
        const x = PAD + i * 220;
        b.rect({
            name: `Swatch / ${c.name}`,
            parent: board,
            x,
            y: 332,
            width: 204,
            height: 168,
            fill: c.hex,
            stroke: c.hex === '#FFFFFF' ? C.border : undefined,
        });
        b.text({
            name: `Name / ${c.name}`,
            parent: board,
            x,
            y: 512,
            text: c.name,
            style: S.label,
            fill: C.ink,
        });
        b.text({
            name: `Hex / ${c.name}`,
            parent: board,
            x,
            y: 532,
            text: c.hex,
            style: S.caption,
            fill: C.tertiary,
        });
        b.text({
            name: `Token / ${c.name}`,
            parent: board,
            x,
            y: 554,
            text: c.token,
            style: S.micro,
            fill: C.brand,
        });
    });

    // Neutrals
    label(b, board, { y: 632, text: 'NEUTRALS & ALPHA STEPS' });
    const neutrals = [
        { name: 'Paper White', hex: '#FFFFFF', token: 'surface/canvas' },
        { name: 'Storefront Wash', hex: '#F7F3EE', token: 'surface/subtle' },
        { name: 'Hairline', hex: '#E7DED4', token: 'border/subtle' },
        { name: 'Ink 55%', hex: '#8C817B', token: 'alpha/ink-55' },
        { name: 'Ink 75%', hex: '#5E5652', token: 'alpha/ink-75' },
    ];
    neutrals.forEach((c, i) => {
        const x = PAD + i * 264;
        b.rect({
            name: `Swatch / ${c.name}`,
            parent: board,
            x,
            y: 660,
            width: 248,
            height: 112,
            fill: c.hex,
            stroke: c.hex === '#FFFFFF' ? C.border : undefined,
        });
        b.text({
            name: `Name / ${c.name}`,
            parent: board,
            x,
            y: 786,
            text: c.name,
            style: S.label,
            fill: C.ink,
        });
        b.text({
            name: `Hex / ${c.name}`,
            parent: board,
            x,
            y: 806,
            text: c.hex,
            style: S.caption,
            fill: C.tertiary,
        });
        b.text({
            name: `Token / ${c.name}`,
            parent: board,
            x,
            y: 828,
            text: c.token,
            style: S.micro,
            fill: C.brand,
        });
    });

    // Storefront roles table
    label(b, board, { y: 896, text: 'STOREFRONT ROLES · SEMANTIC MAPPING' });
    const cols = { role: PAD, token: 344, swatch: 640, hex: 712, use: 880 };
    for (const [key, text] of [
        ['role', 'ROLE'],
        ['token', 'TOKEN'],
        ['swatch', 'SWATCH'],
        ['hex', 'HEX'],
        ['use', 'USAGE'],
    ]) {
        b.text({
            name: `Head / ${key}`,
            parent: board,
            x: cols[key],
            y: 928,
            text,
            style: S.micro,
            fill: C.tertiary,
        });
    }
    const roles = [
        ['Canvas', 'surface/canvas', '#FFFFFF', 'Page background'],
        [
            'Surface Muted',
            'surface/muted',
            '#F0EBE5',
            'Image backdrops, category tiles',
        ],
        [
            'Surface Inverse',
            'surface/inverse',
            '#4A201E',
            'Announcement, flash sale, footer',
        ],
        ['Text Primary', 'text/primary', '#261F1D', 'Body copy'],
        ['Text Secondary', 'text/secondary', '#5E5652', 'Meta, descriptions'],
        ['Text Brand', 'text/brand', '#4A201E', 'Headlines, nav, prices'],
        ['Text on Brand', 'text/on-brand', '#F0EBE5', 'Copy on burgundy'],
        ['Border Subtle', 'border/subtle', '#E7DED4', 'Hairlines, outlines'],
        ['Accent Gold', 'text/gold', '#C5A059', 'Eyebrows on dark sections'],
        ['State Sale', 'state/sale', '#E7000B', 'Discounts and flash sale'],
    ];
    roles.forEach((row, i) => {
        const ry = 960 + i * 40;
        b.text({
            name: `Role / ${row[0]}`,
            parent: board,
            x: cols.role,
            y: ry,
            text: row[0],
            style: S.label,
            fill: C.ink,
        });
        b.text({
            name: `Token / ${row[0]}`,
            parent: board,
            x: cols.token,
            y: ry,
            text: row[1],
            style: S.caption,
            fill: C.secondary,
        });
        b.rect({
            name: `Swatch / ${row[0]}`,
            parent: board,
            x: cols.swatch,
            y: ry + 2,
            width: 20,
            height: 20,
            fill: row[2],
            stroke: row[2] === '#FFFFFF' ? C.border : undefined,
        });
        b.text({
            name: `Hex / ${row[0]}`,
            parent: board,
            x: cols.hex,
            y: ry,
            text: row[2],
            style: S.caption,
            fill: C.ink,
        });
        b.text({
            name: `Use / ${row[0]}`,
            parent: board,
            x: cols.use,
            y: ry,
            text: row[3],
            style: S.caption,
            fill: C.tertiary,
        });
        rule(b, board, { y: ry + 32, color: '#F4EEE7' });
    });
    return board;
}

export function buildAdminColorBoard(b, { y = 0 } = {}) {
    const H = 660;
    const board = b.frame({
        name: 'Foundations / Colour — Admin',
        x: 0,
        y,
        width: BOARD_W,
        height: H,
        fill: C.white,
    });
    header(b, board, {
        num: '01 · FOUNDATIONS',
        title: 'Admin Theme',
        desc: 'Token shadcn/ui untuk panel admin: netral, tenang, dan identik dengan resources/css/app.css. Storefront memakai palet brand; admin memakai netral agar data tetap terbaca.',
    });
    b.text({
        name: 'Note',
        parent: board,
        x: PAD,
        y: 226,
        text: 'SHADCN/UI · STYLE NEW-YORK · BASE NEUTRAL · RADIUS 10PX',
        style: S.micro,
        fill: C.tertiary,
    });

    const pairs = [
        [
            'Background',
            theme.light.background,
            theme.dark.background,
            '--background',
        ],
        [
            'Foreground',
            theme.light.foreground,
            theme.dark.foreground,
            '--foreground',
        ],
        ['Muted', theme.light.muted, theme.dark.muted, '--muted'],
        ['Border', theme.light.border, theme.dark.border, '--border'],
        ['Primary', theme.light.primary, theme.dark.primary, '--primary'],
        [
            'Destructive',
            theme.light.destructive,
            theme.dark.destructive,
            '--destructive',
        ],
    ];
    pairs.forEach((p, i) => {
        const x = PAD + i * 216;
        b.text({
            name: `Name / ${p[0]}`,
            parent: board,
            x,
            y: 268,
            text: p[0],
            style: S.label,
            fill: C.ink,
        });
        b.rect({
            name: `Light / ${p[0]}`,
            parent: board,
            x,
            y: 292,
            width: 88,
            height: 64,
            fill: p[1],
            stroke: p[1] === '#FFFFFF' ? C.border : undefined,
        });
        b.rect({
            name: `Dark / ${p[0]}`,
            parent: board,
            x: 104 + x,
            y: 292,
            width: 88,
            height: 64,
            fill: p[2],
            stroke: p[2] === '#FFFFFF' ? C.border : undefined,
        });
        b.text({
            name: `Light Label / ${p[0]}`,
            parent: board,
            x,
            y: 364,
            text: 'LIGHT',
            style: S.micro,
            fill: C.tertiary,
        });
        b.text({
            name: `Dark Label / ${p[0]}`,
            parent: board,
            x: 104 + x,
            y: 364,
            text: 'DARK',
            style: S.micro,
            fill: C.tertiary,
        });
        b.text({
            name: `Code / ${p[0]}`,
            parent: board,
            x,
            y: 388,
            text: p[3],
            style: S.caption,
            fill: C.brand,
        });
    });

    label(b, board, { y: 472, text: 'CHART & DATA SERIES' });
    const charts = ['#F54900', '#009689', '#104E64', '#FFB900', '#FE9A00'];
    charts.forEach((hex, i) => {
        b.rect({
            name: `Chart ${i + 1}`,
            parent: board,
            x: PAD + i * 96,
            y: 504,
            width: 72,
            height: 40,
            fill: hex,
        });
        b.text({
            name: `Chart Hex ${i + 1}`,
            parent: board,
            x: PAD + i * 96,
            y: 552,
            text: hex,
            style: S.micro,
            fill: C.tertiary,
        });
    });
    b.text({
        name: 'Radius Note',
        parent: board,
        x: 640,
        y: 504,
        width: 736,
        text: 'Radius dasar 10px (--radius: 0.625rem); sm 8px, md 8px, lg 10px. Storefront menggunakan sudut tajam 0–4px — jangan campurkan keduanya dalam satu layar.',
        style: S.caption,
        fill: C.secondary,
    });
    return board;
}
/* ------------------------------------------------------------------ */
/* 02 · Typography                                                     */
/* ------------------------------------------------------------------ */

export function buildTypographyBoard(b, { y = 0 } = {}) {
    const H = 1080;
    const board = b.frame({
        name: 'Foundations / Typography',
        x: 0,
        y,
        width: BOARD_W,
        height: H,
        fill: C.white,
    });
    header(b, board, {
        num: '02 · FOUNDATIONS',
        title: 'Typography',
        desc: 'Marcellus membawa emosi editorial; Plus Jakarta Sans menjaga fungsi. Skala dibuat untuk layar lebar dan judul pendek — paragraf tetap tenang.',
    });

    // Left: serif
    label(b, board, { y: 236, text: '01 · EDITORIAL SERIF — MARCELLUS' });
    b.text({
        name: 'Hero Sample',
        parent: board,
        x: PAD,
        y: 264,
        text: 'Keanggunan',
        style: S.hero,
        fill: C.brand,
    });
    b.text({
        name: 'Hero Spec',
        parent: board,
        x: PAD,
        y: 348,
        text: 'Display/Hero · 72 / 76 · tracking −1px',
        style: S.caption,
        fill: C.tertiary,
    });
    rule(b, board, { y: 380, width: 720 });
    b.text({
        name: 'H1 Sample',
        parent: board,
        x: PAD,
        y: 408,
        text: 'The Essentials.',
        style: S.h1,
        fill: C.brand,
    });
    b.text({
        name: 'H1 Spec',
        parent: board,
        x: PAD,
        y: 488,
        text: 'Display/H1 · 60 / 64 · tracking −0.8px',
        style: S.caption,
        fill: C.tertiary,
    });
    b.text({
        name: 'H2 Sample',
        parent: board,
        x: PAD,
        y: 536,
        text: 'Koleksi Pilihan',
        style: S.h2,
        fill: C.brand,
    });
    b.text({
        name: 'H2 Spec',
        parent: board,
        x: PAD,
        y: 596,
        text: 'Display/H2 · 48 / 52 · tracking −0.6px',
        style: S.caption,
        fill: C.tertiary,
    });
    b.text({
        name: 'H3 Sample',
        parent: board,
        x: PAD,
        y: 644,
        text: 'Abaya Layla',
        style: S.h3,
        fill: C.brand,
    });
    b.text({
        name: 'H3 Spec',
        parent: board,
        x: PAD,
        y: 692,
        text: 'Display/H3 · 36 / 40 · tracking −0.4px',
        style: S.caption,
        fill: C.tertiary,
    });
    b.text({
        name: 'Product Label',
        parent: board,
        x: PAD,
        y: 746,
        text: 'SERIF/PRODUCT · 18 / 24',
        style: S.micro,
        fill: C.tertiary,
    });
    b.text({
        name: 'Product Eyebrow',
        parent: board,
        x: PAD,
        y: 772,
        text: 'ABAYA',
        style: S.micro,
        fill: C.accent,
    });
    b.text({
        name: 'Product Name',
        parent: board,
        x: PAD,
        y: 792,
        text: 'Abaya Layla — Rosewood',
        style: S.serifProduct,
        fill: C.brand,
    });
    b.text({
        name: 'Product Price',
        parent: board,
        x: PAD,
        y: 822,
        text: 'Rp 489.000',
        style: S.priceS,
        fill: C.sale,
    });

    // Right: sans
    label(b, board, {
        x: 840,
        y: 236,
        text: '02 · INTERFACE SANS — PLUS JAKARTA SANS',
    });
    const rows = [
        {
            y: 268,
            text: 'KOLEKSI TERBARU',
            style: S.eyebrow,
            spec: 'Eyebrow · 11 / 16 · 4.4px',
        },
        {
            y: 318,
            text: 'PILIHAN · KOLEKSI · JOURNAL',
            style: S.nav,
            spec: 'Nav · 12 / 16 · 2.4px',
        },
        {
            y: 368,
            text: 'LIHAT KOLEKSI',
            style: S.button,
            spec: 'Button · 12 / 16 · 2.4px',
        },
    ];
    for (const r of rows) {
        b.text({
            name: `Sample / ${r.spec}`,
            parent: board,
            x: 840,
            y: r.y,
            text: r.text,
            style: r.style,
            fill: C.ink,
        });
        b.text({
            name: `Spec / ${r.spec}`,
            parent: board,
            x: 840,
            y: r.y + 24,
            text: r.spec,
            style: S.caption,
            fill: C.tertiary,
        });
    }
    // Price row
    b.text({
        name: 'Price Sample',
        parent: board,
        x: 840,
        y: 424,
        text: 'Rp 489.000',
        style: S.priceM,
        fill: C.sale,
    });
    b.text({
        name: 'Price Strike',
        parent: board,
        x: 936,
        y: 428,
        text: 'Rp 699.000',
        style: S.caption,
        fill: C.tertiary,
        textDecoration: 'strikethrough',
    });
    b.text({
        name: 'Price Spec',
        parent: board,
        x: 840,
        y: 450,
        text: 'Price · 16 / 20 semibold',
        style: S.caption,
        fill: C.tertiary,
    });
    // Body
    b.text({
        name: 'Body L Sample',
        parent: board,
        x: 840,
        y: 486,
        width: 536,
        text: 'Temukan koleksi gamis, abaya, dan khimar berbahan premium yang nyaman untuk keseharian maupun momen istimewa.',
        style: S.bodyL,
        fill: C.ink,
    });
    b.text({
        name: 'Body L Spec',
        parent: board,
        x: 840,
        y: 552,
        text: 'Body L · 16 / 26 · paragraf utama',
        style: S.caption,
        fill: C.tertiary,
    });
    b.text({
        name: 'Body Sample',
        parent: board,
        x: 840,
        y: 584,
        width: 536,
        text: 'Detail jahitan butik, bahan yang jatuh anggun, dan layanan personal untuk membantu memilih ukuran.',
        style: S.body,
        fill: C.secondary,
    });
    b.text({
        name: 'Body Spec',
        parent: board,
        x: 840,
        y: 636,
        text: 'Body · 14 / 22 · metadata & deskripsi',
        style: S.caption,
        fill: C.tertiary,
    });
    b.text({
        name: 'Caption Sample',
        parent: board,
        x: 840,
        y: 676,
        text: 'Dikirim dari Jakarta dalam 1–2 hari kerja.',
        style: S.caption,
        fill: C.tertiary,
    });
    b.text({
        name: 'Caption Spec',
        parent: board,
        x: 840,
        y: 698,
        text: 'Caption · 12 / 18',
        style: S.micro,
        fill: C.tertiary,
    });
    b.rect({
        name: 'Micro BG',
        parent: board,
        x: 840,
        y: 734,
        width: 148,
        height: 22,
        fill: C.sale,
    });
    b.text({
        name: 'Micro Sample',
        parent: board,
        x: 852,
        y: 738,
        text: 'FLASH SALE · −30%',
        style: S.micro,
        fill: C.white,
    });
    b.text({
        name: 'Micro Spec',
        parent: board,
        x: 1004,
        y: 738,
        text: 'Micro · 10 / 14 bold · 1.5px',
        style: S.caption,
        fill: C.tertiary,
    });

    // Rules
    rule(b, board, { y: 820 });
    const rules = [
        [
            'PAIRING',
            'Satu suara serif per layar. Jangan mencampur Marcellus dengan serif lain.',
        ],
        [
            'TRACKING',
            'Tracking lebar hanya untuk label pendek. Paragraf selalu 0, tanpa uppercase.',
        ],
        [
            'HIERARCHY',
            'Turunkan opacity judul kedua (70%), bukan menambah warna baru.',
        ],
    ];
    rules.forEach((r, i) => {
        const x = PAD + i * 440;
        b.text({
            name: `Rule Title / ${r[0]}`,
            parent: board,
            x,
            y: 848,
            text: r[0],
            style: S.micro,
            fill: C.accent,
        });
        b.text({
            name: `Rule Text / ${r[0]}`,
            parent: board,
            x,
            y: 872,
            width: 380,
            text: r[1],
            style: S.caption,
            fill: C.secondary,
        });
    });
    return board;
}

/* ------------------------------------------------------------------ */
/* 03 · Space, radius, grid                                            */
/* ------------------------------------------------------------------ */

export function buildSpaceBoard(b, { y = 0 } = {}) {
    const H = 980;
    const board = b.frame({
        name: 'Foundations / Space & Radius',
        x: 0,
        y,
        width: BOARD_W,
        height: H,
        fill: C.white,
    });
    header(b, board, {
        num: '03 · FOUNDATIONS',
        title: 'Space, Radius & Grid',
        desc: 'Ritme 4px, sudut tajam untuk editorial, dan grid 12 kolom dengan gutter 16px. Ruang kosong adalah bagian dari desain, bukan sisa.',
    });

    // Spacing scale
    label(b, board, { y: 236, text: 'SPACING · 4PX BASE' });
    const steps = [0, 4, 8, 12, 16, 20, 24, 32, 40, 48, 64, 80, 96, 128];
    steps.forEach((v, i) => {
        const ry = 268 + i * 28;
        b.text({
            name: `Space Label ${v}`,
            parent: board,
            x: PAD,
            y: ry,
            text: `space/${v === 0 ? 0 : v / 4}`,
            style: S.caption,
            fill: C.secondary,
        });
        const w = Math.max(2, v * 3);
        b.rect({
            name: `Bar ${v}`,
            parent: board,
            x: 160,
            y: ry + 4,
            width: w,
            height: 10,
            fill: v === 0 ? C.border : C.brand,
        });
        b.text({
            name: `Value ${v}`,
            parent: board,
            x: 160 + w + 12,
            y: ry,
            text: `${v}px`,
            style: S.micro,
            fill: C.tertiary,
        });
    });

    // Radius
    label(b, board, {
        x: 760,
        y: 236,
        text: 'RADIUS · STOREFRONT 0–4PX · ADMIN 10PX',
    });
    const radiuses = [
        ['none', 0],
        ['xs', 2],
        ['sm', 4],
        ['md', 6],
        ['lg', 8],
        ['xl', 10],
        ['2xl', 12],
        ['full', 999],
    ];
    radiuses.forEach((r, i) => {
        const col = i % 4;
        const row = Math.floor(i / 4);
        const x = 760 + col * 148;
        const ry = 268 + row * 152;
        b.rect({
            name: `Radius ${r[0]}`,
            parent: board,
            x,
            y: ry,
            width: 96,
            height: 96,
            fill: C.base,
            stroke: C.brand25,
            radius: r[1] > 48 ? 48 : r[1],
        });
        b.text({
            name: `Radius Label ${r[0]}`,
            parent: board,
            x,
            y: ry + 104,
            text: r[0],
            style: S.micro,
            fill: C.ink,
        });
        b.text({
            name: `Radius Value ${r[0]}`,
            parent: board,
            x,
            y: ry + 120,
            text: r[1] === 999 ? '999px' : `${r[1]}px`,
            style: S.caption,
            fill: C.tertiary,
        });
    });

    // Elevation
    label(b, board, { x: 760, y: 590, text: 'ELEVATION · SOFT, WARM SHADOW' });
    const shadows = [
        ['sm', '#4A201E0F', [0, 2], 8],
        ['md', '#4A201E1A', [0, 8], 24],
        ['lg', '#4A201E24', [0, 16], 48],
    ];
    shadows.forEach((s, i) => {
        const x = 760 + i * 164;
        b.rect({
            name: `Shadow ${String(s[0])}`,
            parent: board,
            x,
            y: 618,
            width: 140,
            height: 88,
            fill: C.white,
            stroke: C.border,
            effects: [
                {
                    type: 'dropShadow',
                    color: s[1],
                    offset: s[2],
                    radius: s[3],
                    spread: 0,
                },
            ],
        });
        b.text({
            name: `Shadow Label ${String(s[0])}`,
            parent: board,
            x,
            y: 716,
            text: String(s[0]),
            style: S.micro,
            fill: C.ink,
        });
    });

    // Grid
    label(b, board, {
        y: 770,
        text: '12-COLUMN GRID · CONTAINER 1312 · GUTTER 16 · COLUMN 88',
    });
    for (let i = 0; i < 12; i++) {
        const x = PAD + i * 104;
        b.rect({
            name: `Column ${i + 1}`,
            parent: board,
            x,
            y: 800,
            width: 88,
            height: 96,
            fill: i < 4 ? '#4A201E14' : '#F0EBE5',
            stroke: i < 4 ? C.brand25 : undefined,
        });
    }
    b.text({
        name: 'Grid Note',
        parent: board,
        x: PAD,
        y: 912,
        text: 'Empat kolom pertama menandai area editorial Hero; konten katalog memakai 4 kolom penuh dengan gap 24px.',
        style: S.caption,
        fill: C.tertiary,
    });
    return board;
}

/* ------------------------------------------------------------------ */
/* 04 · Iconography & motion                                           */
/* ------------------------------------------------------------------ */

function curvePath(p1, p2, size = 120) {
    const [x1, y1] = [p1[0] * size, size - p1[1] * size];
    const [x2, y2] = [p2[0] * size, size - p2[1] * size];
    return `M0 ${size} C${x1} ${y1}, ${x2} ${y2}, ${size} 0`;
}

export function buildIconsMotionBoard(b, { y = 0 } = {}) {
    const H = 700;
    const board = b.frame({
        name: 'Foundations / Icons & Motion',
        x: 0,
        y,
        width: BOARD_W,
        height: H,
        fill: C.white,
    });
    header(b, board, {
        num: '04 · FOUNDATIONS',
        title: 'Icons & Motion',
        desc: 'Ikon garis 24px dengan stroke 1.5 dan gerak yang pelan, tidak elastis. Animasi masuk 1.1s memberi kesan editorial, bukan aplikasi.',
    });

    // Icons
    label(b, board, { y: 236, text: 'ICON SET · 24PX GRID · STROKE 1.5' });
    const iconNames = [
        'search',
        'bag',
        'heart',
        'user',
        'truck',
        'shield',
        'sparkles',
        'globe',
    ];
    iconNames.forEach((name, i) => {
        const col = i % 4;
        const row = Math.floor(i / 4);
        const x = PAD + col * 150;
        const ry = 268 + row * 140;
        b.rect({
            name: `Icon Cell ${name}`,
            parent: board,
            x,
            y: ry,
            width: 72,
            height: 72,
            fill: C.base,
        });
        b.add('node.create', {
            type: 'vector',
            name: `Icon / ${name}`,
            parent: board,
            x: x + 24,
            y: ry + 24,
            path: iconPath(name),
            width: 24,
            height: 24,
            props: {
                stroke: C.brand,
                strokeWeight: 1.5,
                strokeCap: 'round',
                strokeJoin: 'round',
                fill: 'none',
            },
            select: false,
        });
        b.text({
            name: `Icon Label ${name}`,
            parent: board,
            x,
            y: ry + 84,
            text: name.toUpperCase(),
            style: S.micro,
            fill: C.tertiary,
        });
    });

    // Motion
    label(b, board, { x: 760, y: 236, text: 'MOTION · DURATION & EASING' });
    easingCurves.forEach((curve, i) => {
        const x = 760 + i * 176;
        b.rect({
            name: `Motion Box ${curve.name}`,
            parent: board,
            x,
            y: 268,
            width: 140,
            height: 140,
            fill: C.base,
        });
        b.add('node.create', {
            type: 'vector',
            name: `Curve / ${curve.name}`,
            parent: board,
            x: x + 10,
            y: 278,
            path: curvePath(curve.p1, curve.p2, 120),
            width: 120,
            height: 120,
            props: {
                stroke: C.brand,
                strokeWeight: 1.5,
                strokeCap: 'round',
                fill: 'none',
            },
            select: false,
        });
        b.text({
            name: `Motion Name ${curve.name}`,
            parent: board,
            x,
            y: 424,
            text: curve.name.toUpperCase(),
            style: S.micro,
            fill: C.ink,
        });
        b.text({
            name: `Motion Value ${curve.name}`,
            parent: board,
            x,
            y: 442,
            text: curve.value,
            style: S.caption,
            fill: C.tertiary,
        });
    });
    const durations = [
        ['FAST · 200MS', 'Hover, link, icon'],
        ['BASE · 300MS', 'Button, nav underline'],
        ['SLOW · 500MS', 'Cards, drawers'],
        ['REVEAL · 1100MS', 'Hero copy, page enter'],
    ];
    durations.forEach((d, i) => {
        b.text({
            name: `Duration ${i}`,
            parent: board,
            x: 760,
            y: 496 + i * 40,
            text: d[0],
            style: S.micro,
            fill: C.accent,
        });
        b.text({
            name: `Duration Note ${i}`,
            parent: board,
            x: 940,
            y: 496 + i * 40,
            text: d[1],
            style: S.caption,
            fill: C.secondary,
        });
    });
    b.text({
        name: 'Motion Note',
        parent: board,
        x: 760,
        y: 660,
        text: 'Hormati prefers-reduced-motion: matikan transform dan fade.',
        style: S.caption,
        fill: C.tertiary,
    });
    return board;
}
