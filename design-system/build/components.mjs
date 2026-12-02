/**
 * Component library for the Karima Design System.
 * Everything here is built on the "90 · Library" page.
 */

import { brand } from './tokens.mjs';

export const C = {
    base: brand.base.hex,
    brand: brand.primary.hex,
    accent: brand.accent.hex,
    ink: brand.ink.hex,
    gold: brand.gold.hex,
    sale: brand.sale.hex,
    white: '#FFFFFF',
    tertiary: '#8C817B',
    secondary: '#5E5652',
    border: '#E7DED4',
    brand25: '#4A201E40',
    brand15: '#4A201E26',
    brand10: '#4A201E1A',
    white85: '#FFFFFFD9',
    base80: '#F0EBE5CC',
};

export const S = {
    hero: 'Display/Hero',
    h1: 'Display/H1',
    h2: 'Display/H2',
    h3: 'Display/H3',
    h4: 'Display/H4',
    serifProduct: 'Serif/Product',
    serifNav: 'Serif/Nav',
    eyebrow: 'Sans/Eyebrow',
    eyebrowSm: 'Sans/Eyebrow-Sm',
    nav: 'Sans/Nav',
    button: 'Sans/Button',
    buttonSm: 'Sans/Button-Sm',
    bodyL: 'Sans/Body-L',
    body: 'Sans/Body',
    bodyLight: 'Sans/Body-Light',
    caption: 'Sans/Caption',
    micro: 'Sans/Micro',
    label: 'Sans/Label',
    input: 'Sans/Input',
    priceS: 'Sans/Price-S',
    priceM: 'Sans/Price-M',
    priceL: 'Sans/Price-L',
};

export const FONT_ICON = 'stroke';

export const ref = (as) => ({ $ref: as });

/* ------------------------------------------------------------------ */
/* Buttons                                                             */
/* ------------------------------------------------------------------ */

const buttonStyles = {
    Primary: {
        default: { fill: C.brand, text: C.white, stroke: null },
        Hover: { fill: C.accent, text: C.white, stroke: null },
    },
    Outline: {
        default: { fill: C.white, text: C.brand, stroke: C.brand25 },
        Hover: { fill: C.base, text: C.brand, stroke: C.brand },
    },
    Ghost: {
        default: { fill: 'none', text: C.white, stroke: C.white85 },
        Hover: { fill: C.white, text: C.brand, stroke: C.white },
    },
};

export function buildButtonSet(b, { y = 80 } = {}) {
    const variants = [];
    const labels = [];
    for (const style of ['Primary', 'Outline', 'Ghost']) {
        for (const size of ['MD', 'LG']) {
            for (const state of ['Default', 'Hover']) {
                const tone =
                    buttonStyles[style][
                        state === 'Default' ? 'default' : 'Hover'
                    ];
                const padding =
                    size === 'MD' ? [12, 24, 12, 24] : [16, 40, 16, 40];
                const comp = b.frame({
                    name: `Style=${style}, Size=${size}, State=${state}`,
                    x: variants.length * 220,
                    y: 0,
                    height: size === 'MD' ? 40 : 48,
                    fill: tone.fill,
                    stroke: tone.stroke || undefined,
                    padding,
                    layout: 'horizontal',
                    mainAlign: 'center',
                    crossAlign: 'center',
                    sizingH: 'hug',
                    sizingV: 'fixed',
                    radius: 0,
                });
                // Create on the library page at a neutral spot; the set re-flows later.
                const label = b.text({
                    name: 'Label',
                    parent: comp,
                    text: 'LIHAT KOLEKSI',
                    style: S.button,
                    fill: tone.text,
                    align: 'center',
                });
                b.add('component.create', { ids: [comp] });
                variants.push(comp);
                labels.push({ ref: label, style, size, state });
            }
        }
    }
    const set = b.add(
        'component.combineVariants',
        { ids: variants },
        'setButton',
    );
    b.add('component.addProperty', {
        id: set,
        name: 'Label',
        type: 'text',
        default: 'LIHAT KOLEKSI',
    });
    for (const item of labels) {
        b.add('component.bindProperty', {
            layer: item.ref,
            property: 'Label',
            field: 'characters',
        });
    }
    b.add('node.set', {
        ids: [set],
        name: 'Button / Karima',
        x: 80,
        y,
        width: 1400,
        layout: 'horizontal',
        gap: 24,
        padding: 0,
        wrap: true,
        sizingV: 'hug',
    });
    return set;
}

/* ------------------------------------------------------------------ */
/* Badges                                                              */
/* ------------------------------------------------------------------ */

const badgeTones = {
    Sale: { fill: C.sale, text: C.white, stroke: null, label: '-30%' },
    Flash: { fill: C.sale, text: C.white, stroke: null, label: 'FLASH SALE' },
    Gold: { fill: C.gold, text: C.white, stroke: null, label: 'PROMO' },
    Brand: { fill: C.brand, text: C.white, stroke: null, label: 'BARU' },
    Outline: { fill: 'none', text: C.brand, stroke: C.brand25, label: 'READY' },
};

export function buildBadgeSet(b, { y = 80 } = {}) {
    const variants = [];
    const labels = [];
    let i = 0;
    for (const [tone, spec] of Object.entries(badgeTones)) {
        const comp = b.frame({
            name: `Tone=${tone}`,
            x: i * 180,
            y: 0,
            fill: spec.fill,
            stroke: spec.stroke || undefined,
            padding: [4, 10, 4, 10],
            layout: 'horizontal',
            mainAlign: 'center',
            crossAlign: 'center',
            sizingH: 'hug',
            sizingV: 'hug',
            radius: 0,
        });
        const label = b.text({
            name: 'Label',
            parent: comp,
            text: spec.label,
            style: S.micro,
            fill: spec.text,
            align: 'center',
        });
        b.add('component.create', { ids: [comp] });
        variants.push(comp);
        labels.push(label);
        i++;
    }
    const set = b.add(
        'component.combineVariants',
        { ids: variants },
        'setBadge',
    );
    b.add('component.addProperty', {
        id: set,
        name: 'Label',
        type: 'text',
        default: 'PROMO',
    });
    for (const l of labels)
        b.add('component.bindProperty', {
            layer: l,
            property: 'Label',
            field: 'characters',
        });
    b.add('node.set', {
        ids: [set],
        name: 'Badge / Karima',
        x: 80,
        y,
        layout: 'horizontal',
        gap: 16,
        padding: 0,
        wrap: true,
        sizingV: 'hug',
    });
    return set;
}

/* ------------------------------------------------------------------ */
/* Fields                                                              */
/* ------------------------------------------------------------------ */

const fieldVariants = {
    Default: {
        stroke: C.brand25,
        helper: 'Wajib diisi',
        helperColor: C.tertiary,
        valueColor: C.tertiary,
        value: 'Alamat email',
    },
    Focus: {
        stroke: C.brand,
        helper: 'Fokus ring 2px',
        helperColor: C.accent,
        valueColor: C.ink,
        value: 'nama@email.com',
        focus: true,
    },
    Filled: {
        stroke: C.border,
        helper: 'Tersimpan',
        helperColor: '#047857',
        valueColor: C.ink,
        value: 'nama@email.com',
    },
    Error: {
        stroke: C.sale,
        helper: 'Alamat email tidak valid',
        helperColor: C.sale,
        valueColor: C.ink,
        value: 'nama@email',
    },
};

export function buildFieldSet(b, { y = 80 } = {}) {
    const variants = [];
    const binds = [];
    Object.entries(fieldVariants).forEach(([state, spec], i) => {
        const comp = b.frame({
            name: `State=${state}`,
            x: i * 380,
            y: 0,
            width: 320,
            layout: 'vertical',
            gap: 8,
            fill: 'none',
            sizingV: 'hug',
        });
        const labelText = b.text({
            name: 'Label',
            parent: comp,
            text: 'Email',
            style: S.label,
            fill: C.ink,
        });
        const input = b.frame({
            name: 'Input',
            parent: comp,
            width: 320,
            height: 44,
            fill: C.white,
            stroke: spec.stroke,
            strokeWeight: spec.focus ? 2 : 1,
            radius: 4,
            layout: 'horizontal',
            padding: [12, 14, 12, 14],
            crossAlign: 'center',
            sizingH: 'fixed',
            sizingV: 'fixed',
        });
        const value = b.text({
            name: 'Value',
            parent: input,
            text: spec.value,
            style: S.input,
            fill: spec.valueColor,
        });
        b.text({
            name: 'Helper',
            parent: comp,
            text: spec.helper,
            style: S.caption,
            fill: spec.helperColor,
        });
        b.add('component.create', { ids: [comp] });
        variants.push(comp);
        binds.push({ value, label: labelText });
    });
    const set = b.add(
        'component.combineVariants',
        { ids: variants },
        'setField',
    );
    b.add('component.addProperty', {
        id: set,
        name: 'Value',
        type: 'text',
        default: 'Alamat email',
    });
    b.add('component.addProperty', {
        id: set,
        name: 'Label',
        type: 'text',
        default: 'Email',
    });
    for (const item of binds) {
        b.add('component.bindProperty', {
            layer: item.value,
            property: 'Value',
            field: 'characters',
        });
        b.add('component.bindProperty', {
            layer: item.label,
            property: 'Label',
            field: 'characters',
        });
    }
    // Bind every "Label" layer by walking the variants again through a find is not
    // available in a batch; labels are bound at creation time below instead.
    b.add('node.set', {
        ids: [set],
        name: 'Field / Karima',
        x: 80,
        y,
        width: 1400,
        layout: 'horizontal',
        gap: 24,
        padding: 0,
        wrap: true,
        sizingV: 'hug',
    });
    return { set, variants };
}

/* ------------------------------------------------------------------ */
/* Product card                                                        */
/* ------------------------------------------------------------------ */

function productCardFrame(b, state, i) {
    const comp = b.frame({
        name: `State=${state}`,
        x: i * 380,
        y: 0,
        width: 320,
        layout: 'vertical',
        gap: 0,
        fill: 'none',
        sizingV: 'hug',
    });
    const media = b.frame({
        name: 'Media',
        parent: comp,
        width: 320,
        height: 480,
        fill: C.base,
        clip: true,
    });
    b.rect({
        name: 'Texture',
        parent: media,
        x: 0,
        y: 0,
        width: 320,
        height: 480,
        fill: {
            type: 'linearGradient',
            stops: ['#F0EBE5', '#E3D8CC'],
            from: [0, 0],
            to: [1, 1],
        },
    });
    b.text({
        name: 'Placeholder',
        parent: media,
        x: 0,
        y: 222,
        width: 320,
        text: 'IMAGE 2:3',
        style: S.micro,
        fill: '#B9ADA4',
        align: 'center',
    });

    if (state === 'Sale') {
        b.rect({
            name: 'Badge BG',
            parent: media,
            x: 12,
            y: 12,
            width: 56,
            height: 22,
            fill: C.sale,
        });
        b.text({
            name: 'Badge',
            parent: media,
            x: 20,
            y: 16,
            text: '-30%',
            style: S.micro,
            fill: C.white,
        });
    }
    if (state === 'Sold Out') {
        b.rect({
            name: 'Sold Out Scrim',
            parent: media,
            x: 0,
            y: 0,
            width: 320,
            height: 480,
            fill: '#FFFFFF8C',
        });
        b.rect({
            name: 'Badge BG',
            parent: media,
            x: 12,
            y: 12,
            width: 92,
            height: 22,
            fill: C.brand,
        });
        b.text({
            name: 'Badge',
            parent: media,
            x: 20,
            y: 16,
            text: 'STOK HABIS',
            style: S.micro,
            fill: C.white,
        });
    }

    b.ellipse({
        name: 'Wishlist',
        parent: media,
        x: 272,
        y: 12,
        width: 36,
        height: 36,
        fill: '#FFFFFFE6',
    });
    b.vec({
        name: 'Heart',
        parent: media,
        x: 282,
        y: 22,
        path: 'M12 20 C12 20 4 15.5 4 9.5 A4.5 4.5 0 0 1 12 7 A4.5 4.5 0 0 1 20 9.5 C20 15.5 12 20 12 20 Z',
        width: 16,
        height: 16,
        stroke: C.brand,
        strokeWeight: 1.4,
    });

    const info = b.frame({
        name: 'Info',
        parent: comp,
        width: 320,
        layout: 'vertical',
        gap: 4,
        padding: [16, 0, 0, 0],
        fill: 'none',
        mainAlign: 'min',
        crossAlign: 'center',
        sizingV: 'hug',
    });
    const categoryLayer = b.text({
        name: 'Category',
        parent: info,
        text: 'ABAYA',
        style: S.micro,
        fill: C.tertiary,
        align: 'center',
        width: 320,
    });
    const nameLayer = b.text({
        name: 'Product Name',
        parent: info,
        text: 'Abaya Layla — Rosewood',
        style: S.serifProduct,
        fill: C.brand,
        align: 'center',
        width: 300,
    });
    let priceLayer;
    if (state === 'Sale') {
        const priceRow = b.frame({
            name: 'Price Row',
            parent: info,
            layout: 'horizontal',
            gap: 8,
            mainAlign: 'center',
            crossAlign: 'center',
            sizingH: 'hug',
            sizingV: 'hug',
            fill: 'none',
            padding: [2, 0, 0, 0],
        });
        priceLayer = b.text({
            name: 'Price',
            parent: priceRow,
            text: 'Rp 489.000',
            style: S.priceS,
            fill: C.sale,
        });
        b.text({
            name: 'Original',
            parent: priceRow,
            text: 'Rp 699.000',
            style: S.caption,
            fill: C.tertiary,
            textDecoration: 'strikethrough',
        });
    } else {
        priceLayer = b.text({
            name: 'Price',
            parent: info,
            text: 'Rp 699.000',
            style: S.priceS,
            fill: C.ink,
            align: 'center',
            width: 320,
            y: 2,
        });
    }
    const swatches = b.frame({
        name: 'Swatches',
        parent: info,
        layout: 'horizontal',
        gap: 6,
        padding: [6, 0, 0, 0],
        fill: 'none',
        mainAlign: 'center',
        sizingH: 'hug',
    });
    for (const c of ['#4A201E', '#8C544F', '#C5A059', '#F0EBE5']) {
        b.ellipse({
            name: 'Swatch',
            parent: swatches,
            x: 0,
            y: 0,
            width: 10,
            height: 10,
            fill: c,
            stroke: '#D6CCC2',
        });
    }
    return { comp, nameLayer, categoryLayer, priceLayer };
}

export function buildProductCardSet(b, { y = 80 } = {}) {
    const variants = [];
    const binds = { name: [], category: [], price: [] };
    ['Default', 'Sale', 'Sold Out'].forEach((state, i) => {
        const card = productCardFrame(b, state, i);
        b.add('component.create', { ids: [card.comp] });
        variants.push(card.comp);
        binds.name.push(card.nameLayer);
        binds.category.push(card.categoryLayer);
        binds.price.push(card.priceLayer);
    });
    const set = b.add(
        'component.combineVariants',
        { ids: variants },
        'setProductCard',
    );
    b.add('component.addProperty', {
        id: set,
        name: 'Product Name',
        type: 'text',
        default: 'Abaya Layla — Rosewood',
    });
    b.add('component.addProperty', {
        id: set,
        name: 'Category',
        type: 'text',
        default: 'ABAYA',
    });
    b.add('component.addProperty', {
        id: set,
        name: 'Price',
        type: 'text',
        default: 'Rp 699.000',
    });
    for (const layer of binds.name)
        b.add('component.bindProperty', {
            layer,
            property: 'Product Name',
            field: 'characters',
        });
    for (const layer of binds.category)
        b.add('component.bindProperty', {
            layer,
            property: 'Category',
            field: 'characters',
        });
    for (const layer of binds.price)
        b.add('component.bindProperty', {
            layer,
            property: 'Price',
            field: 'characters',
        });
    b.add('node.set', {
        ids: [set],
        name: 'Product Card / Karima',
        x: 80,
        y,
        layout: 'horizontal',
        gap: 48,
        padding: 0,
        wrap: true,
        sizingV: 'hug',
    });
    return set;
}

/* ------------------------------------------------------------------ */
/* Price display                                                       */
/* ------------------------------------------------------------------ */

export function buildPriceSet(b, { y = 80 } = {}) {
    const variants = [];
    const priceLabels = [];
    // Regular
    let comp = b.frame({
        name: 'State=Regular',
        layout: 'horizontal',
        gap: 8,
        fill: 'none',
        sizingH: 'hug',
        sizingV: 'hug',
        crossAlign: 'center',
    });
    priceLabels.push(
        b.text({
            name: 'Price',
            parent: comp,
            text: 'Rp 699.000',
            style: S.priceM,
            fill: C.ink,
        }),
    );
    b.add('component.create', { ids: [comp] });
    variants.push(comp);

    comp = b.frame({
        name: 'State=Discount',
        layout: 'horizontal',
        gap: 8,
        fill: 'none',
        sizingH: 'hug',
        sizingV: 'hug',
        crossAlign: 'center',
    });
    priceLabels.push(
        b.text({
            name: 'Price',
            parent: comp,
            text: 'Rp 489.000',
            style: S.priceM,
            fill: C.sale,
        }),
    );
    b.text({
        name: 'Original',
        parent: comp,
        text: 'Rp 699.000',
        style: S.caption,
        fill: C.tertiary,
        textDecoration: 'strikethrough',
    });
    const badge = b.frame({
        name: 'Discount',
        parent: comp,
        fill: '#FFF1F2',
        padding: [2, 6, 2, 6],
        radius: 2,
        layout: 'horizontal',
        sizingH: 'hug',
        sizingV: 'hug',
    });
    b.text({
        name: 'Label',
        parent: badge,
        text: '-30%',
        style: S.micro,
        fill: C.sale,
    });
    b.add('component.create', { ids: [comp] });
    variants.push(comp);

    comp = b.frame({
        name: 'State=Flash',
        width: 220,
        layout: 'vertical',
        gap: 6,
        fill: 'none',
        sizingV: 'hug',
    });
    priceLabels.push(
        b.text({
            name: 'Price',
            parent: comp,
            text: 'Rp 489.000',
            style: S.priceM,
            fill: C.sale,
        }),
    );
    const bar = b.frame({
        name: 'Quota',
        parent: comp,
        width: 180,
        height: 6,
        fill: '#FFE4E6',
        clip: true,
    });
    b.rect({
        name: 'Fill',
        parent: bar,
        x: 0,
        y: 0,
        width: 108,
        height: 6,
        fill: C.sale,
    });
    b.text({
        name: 'Quota Label',
        parent: comp,
        text: 'Tersisa 12 kuota',
        style: S.caption,
        fill: C.sale,
    });
    b.add('component.create', { ids: [comp] });
    variants.push(comp);

    const set = b.add(
        'component.combineVariants',
        { ids: variants },
        'setPrice',
    );
    b.add('component.addProperty', {
        id: set,
        name: 'Price',
        type: 'text',
        default: 'Rp 489.000',
    });
    for (const p of priceLabels) {
        b.add('component.bindProperty', {
            layer: p,
            property: 'Price',
            field: 'characters',
        });
    }
    b.add('node.set', {
        ids: [set],
        name: 'Price / Karima',
        x: 80,
        y,
        layout: 'horizontal',
        gap: 48,
        padding: 0,
        sizingH: 'hug',
        sizingV: 'hug',
    });
    b.add('node.set', {
        ids: [set],
        layout: 'horizontal',
        gap: 48,
        padding: 0,
        sizingH: 'hug',
        sizingV: 'hug',
    });
    return set;
}

/* ------------------------------------------------------------------ */
/* Collection card                                                     */
/* ------------------------------------------------------------------ */

export function buildCollectionCard(b, { y = 80 } = {}) {
    const comp = b.frame({
        name: 'Collection Card / Karima',
        width: 360,
        height: 520,
        fill: C.base,
        clip: true,
        as: 'setCollection',
    });
    b.rect({
        name: 'Image',
        parent: comp,
        x: 0,
        y: 0,
        width: 360,
        height: 520,
        fill: {
            type: 'linearGradient',
            stops: ['#E9DED3', '#8C544F33'],
            from: [0, 0],
            to: [0, 1],
        },
    });
    b.rect({
        name: 'Scrim',
        parent: comp,
        x: 0,
        y: 0,
        width: 360,
        height: 520,
        fill: {
            type: 'linearGradient',
            stops: ['#00000000', '#000000A6'],
            from: [0, 0],
            to: [0, 1],
        },
    });
    const title = b.text({
        name: 'Title',
        parent: comp,
        x: 0,
        y: 400,
        width: 360,
        text: 'Abaya Series',
        style: S.h3,
        fill: C.white,
        align: 'center',
    });
    b.text({
        name: 'CTA',
        parent: comp,
        x: 0,
        y: 456,
        width: 360,
        text: 'LIHAT KOLEKSI',
        style: S.eyebrowSm,
        fill: C.white85,
        align: 'center',
    });
    b.add('component.create', { ids: [comp] });
    b.add('component.addProperty', {
        id: comp,
        name: 'Title',
        type: 'text',
        default: 'Abaya Series',
    });
    b.add('component.bindProperty', {
        layer: title,
        property: 'Title',
        field: 'characters',
    });
    b.add('node.set', {
        ids: [comp],
        name: 'Collection Card / Karima',
        x: 80,
        y,
    });
    return comp;
}

/* ------------------------------------------------------------------ */
/* Toast                                                               */
/* ------------------------------------------------------------------ */

export function buildToastSet(b, { y = 80 } = {}) {
    const variants = [];
    const messages = [];
    for (const [state, color, text] of [
        ['Success', '#047857', 'Pesanan berhasil dibuat.'],
        ['Error', brand.sale.hex, 'Pembayaran gagal diverifikasi.'],
    ]) {
        const comp = b.frame({
            name: `State=${state}`,
            width: 420,
            layout: 'horizontal',
            gap: 12,
            padding: [16, 16, 16, 16],
            fill: C.white,
            stroke: C.border,
            radius: 2,
            mainAlign: 'min',
            crossAlign: 'min',
            sizingH: 'fixed',
            sizingV: 'hug',
            effects: [
                {
                    type: 'dropShadow',
                    color: '#4A201E1F',
                    offset: [0, 12],
                    radius: 32,
                    spread: 0,
                },
            ],
        });
        b.rect({
            name: 'Rule',
            parent: comp,
            x: 0,
            y: 0,
            width: 2,
            height: 36,
            fill: color,
        });
        const body = b.frame({
            name: 'Body',
            parent: comp,
            layout: 'vertical',
            gap: 2,
            fill: 'none',
            sizingH: 'fill',
            sizingV: 'hug',
        });
        b.text({
            name: 'Title',
            parent: body,
            text: state === 'Success' ? 'Berhasil' : 'Gagal',
            style: S.label,
            fill: color,
        });
        messages.push(
            b.text({
                name: 'Message',
                parent: body,
                text,
                style: S.caption,
                fill: C.secondary,
                width: 330,
            }),
        );
        b.add('component.create', { ids: [comp] });
        variants.push(comp);
    }
    const set = b.add(
        'component.combineVariants',
        { ids: variants },
        'setToast',
    );
    b.add('component.addProperty', {
        id: set,
        name: 'Message',
        type: 'text',
        default: 'Pesanan berhasil dibuat.',
    });
    for (const m of messages)
        b.add('component.bindProperty', {
            layer: m,
            property: 'Message',
            field: 'characters',
        });
    b.add('node.set', {
        ids: [set],
        name: 'Toast / Karima',
        x: 80,
        y,
        layout: 'vertical',
        gap: 16,
        padding: 0,
        sizingV: 'hug',
    });
    return set;
}

/* ------------------------------------------------------------------ */
/* Size chip                                                           */
/* ------------------------------------------------------------------ */

export function buildSizeChipSet(b, { y = 80 } = {}) {
    const variants = [];
    const labels = [];
    for (const state of ['Available', 'Selected', 'Disabled']) {
        const selected = state === 'Selected';
        const comp = b.frame({
            name: `State=${state}`,
            width: 48,
            height: 40,
            fill: selected ? C.brand : C.white,
            stroke: selected ? C.brand : C.border,
            layout: 'horizontal',
            mainAlign: 'center',
            crossAlign: 'center',
            sizingH: 'fixed',
            sizingV: 'fixed',
            radius: 0,
        });
        labels.push(
            b.text({
                name: 'Label',
                parent: comp,
                text: 'M',
                style: S.label,
                fill: selected ? C.white : C.ink,
            }),
        );
        b.add('component.create', { ids: [comp] });
        variants.push(comp);
    }
    const set = b.add(
        'component.combineVariants',
        { ids: variants },
        'setSizeChip',
    );
    b.add('component.addProperty', {
        id: set,
        name: 'Label',
        type: 'text',
        default: 'M',
    });
    for (const l of labels)
        b.add('component.bindProperty', {
            layer: l,
            property: 'Label',
            field: 'characters',
        });
    b.add('node.set', {
        ids: [set],
        name: 'Size Chip / Karima',
        x: 80,
        y,
        layout: 'horizontal',
        gap: 8,
        padding: 0,
        sizingH: 'hug',
        sizingV: 'hug',
    });
    b.add('node.set', {
        ids: [set],
        layout: 'horizontal',
        gap: 8,
        padding: 0,
        sizingH: 'hug',
        sizingV: 'hug',
    });
    return set;
}

/* ------------------------------------------------------------------ */
/* Announcement, header, footer, section header, feature, quantity      */
/* ------------------------------------------------------------------ */

export function buildAnnouncement(b, { y = 80 } = {}) {
    const comp = b.frame({
        name: 'Announcement Bar',
        width: 1440,
        height: 36,
        fill: C.brand,
        as: 'setAnnouncement',
    });
    const msg = b.text({
        name: 'Message',
        parent: comp,
        x: 0,
        y: 10,
        width: 1440,
        text: 'GRATIS ONGKIR UNTUK PESANAN DI ATAS Rp 500.000',
        style: S.eyebrowSm,
        fill: C.base,
        align: 'center',
    });
    b.add('component.create', { ids: [comp] });
    b.add('component.addProperty', {
        id: comp,
        name: 'Message',
        type: 'text',
        default: 'GRATIS ONGKIR UNTUK PESANAN DI ATAS Rp 500.000',
    });
    b.add('component.bindProperty', {
        layer: msg,
        property: 'Message',
        field: 'characters',
    });
    b.add('node.set', {
        ids: [comp],
        name: 'Announcement Bar / Karima',
        x: 80,
        y,
    });
    return comp;
}

export function buildHeaderSet(b, { y = 80 } = {}) {
    const variants = [];
    for (const state of ['Solid', 'Transparent']) {
        const dark = state === 'Transparent';
        const comp = b.frame({
            name: `State=${state}`,
            width: 1440,
            height: 64,
            fill: dark ? 'none' : C.white,
        });
        if (!dark) {
            b.rect({
                name: 'Divider',
                parent: comp,
                x: 0,
                y: 63,
                width: 1440,
                height: 1,
                fill: C.brand10,
            });
        }
        const fg = dark ? C.base : C.ink;
        b.text({
            name: 'Wordmark',
            parent: comp,
            x: 32,
            y: 20,
            text: 'KARIMA SYARI',
            fontFamily: 'Marcellus',
            fontSize: 18,
            lineHeight: 24,
            letterSpacing: 4.2,
            fill: dark ? C.base : C.brand,
        });
        const nav = b.frame({
            name: 'Nav',
            parent: comp,
            x: 300,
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
                fill: fg,
            });
        }
        const icons = b.frame({
            name: 'Utilities',
            parent: comp,
            x: 1230,
            y: 20,
            layout: 'horizontal',
            gap: 20,
            fill: 'none',
            mainAlign: 'max',
            crossAlign: 'center',
            sizingH: 'hug',
            sizingV: 'hug',
        });
        for (const icon of ['search', 'user', 'heart', 'bag']) {
            b.add('node.create', {
                type: 'vector',
                name: `Icon / ${icon}`,
                parent: icons,
                path: iconPath(icon),
                width: 20,
                height: 20,
                props: {
                    stroke: fg,
                    strokeWeight: 1.6,
                    strokeCap: 'round',
                    strokeJoin: 'round',
                    fill: 'none',
                },
                select: false,
            });
        }
        b.add('component.create', { ids: [comp] });
        variants.push(comp);
    }
    const set = b.add(
        'component.combineVariants',
        { ids: variants },
        'setHeader',
    );
    b.add('node.set', {
        ids: [set],
        name: 'Header / Karima',
        x: 80,
        y,
        layout: 'vertical',
        gap: 24,
        padding: 0,
        sizingV: 'hug',
    });
    return set;
}

export function buildFooter(b, { y = 80 } = {}) {
    const comp = b.frame({
        name: 'Footer / Karima',
        width: 1440,
        height: 560,
        fill: C.brand,
        as: 'setFooter',
    });
    b.text({
        name: 'Wordmark',
        parent: comp,
        x: 64,
        y: 64,
        text: 'KARIMA SYARI',
        fontFamily: 'Marcellus',
        fontSize: 24,
        lineHeight: 30,
        letterSpacing: 5,
        fill: C.base,
    });
    b.text({
        name: 'Tagline',
        parent: comp,
        x: 64,
        y: 118,
        width: 320,
        text: 'Busana syari elegan dengan bahan premium yang nyaman untuk keseharian dan momen istimewa.',
        style: S.body,
        fill: C.base80,
    });
    b.text({
        name: 'Location Label',
        parent: comp,
        x: 64,
        y: 232,
        text: 'LOKASI',
        style: S.eyebrow,
        fill: C.gold,
    });
    b.text({
        name: 'Location',
        parent: comp,
        x: 64,
        y: 258,
        text: 'JAKARTA, INDONESIA',
        style: S.eyebrowSm,
        fill: C.base80,
    });
    b.text({
        name: 'Social Label',
        parent: comp,
        x: 64,
        y: 320,
        text: 'TERHUBUNG DENGAN KAMI',
        style: S.eyebrow,
        fill: C.gold,
    });
    b.text({
        name: 'Social',
        parent: comp,
        x: 64,
        y: 346,
        text: 'INSTAGRAM    TIKTOK    SHOPEE    TOKOPEDIA',
        style: S.eyebrowSm,
        fill: C.base80,
    });

    const columns = [
        {
            title: 'INFORMASI',
            items: ['TENTANG KAMI', 'PRODUK PILIHAN', 'JOURNAL'],
            x: 520,
        },
        {
            title: 'LAYANAN PELANGGAN',
            items: [
                'CARA BELANJA',
                'PANDUAN UKURAN',
                'PENGIRIMAN',
                'PENGEMBALIAN',
                'FAQ',
                'KONTAK',
            ],
            x: 820,
        },
        {
            title: 'KETENTUAN',
            items: ['KEBIJAKAN PRIVASI', 'SYARAT & KETENTUAN'],
            x: 1120,
        },
    ];
    for (const col of columns) {
        b.text({
            name: `Heading / ${col.title}`,
            parent: comp,
            x: col.x,
            y: 64,
            text: col.title,
            style: S.eyebrow,
            fill: C.gold,
        });
        let yy = 96;
        for (const item of col.items) {
            b.text({
                name: `Link / ${item}`,
                parent: comp,
                x: col.x,
                y: yy,
                text: item,
                style: S.eyebrowSm,
                fill: C.base80,
            });
            yy += 28;
        }
    }
    b.rect({
        name: 'Divider',
        parent: comp,
        x: 64,
        y: 484,
        width: 1312,
        height: 1,
        fill: '#FFFFFF1A',
    });
    b.text({
        name: 'Copyright',
        parent: comp,
        x: 64,
        y: 510,
        text: '© 2026 KARIMA SYARI. ALL RIGHTS RESERVED.',
        style: S.eyebrowSm,
        fill: '#F0EBE5A6',
    });
    b.text({
        name: 'Credit',
        parent: comp,
        x: 1030,
        y: 510,
        width: 346,
        text: 'BUSANA SYARI ELEGAN',
        style: S.eyebrowSm,
        fill: '#C5A059CC',
        align: 'right',
    });
    b.add('component.create', { ids: [comp] });
    b.add('node.set', { ids: [comp], name: 'Footer / Karima', x: 80, y });
    return comp;
}

export function buildSectionHeader(b, { y = 80 } = {}) {
    const comp = b.frame({
        name: 'Section Header',
        width: 460,
        layout: 'vertical',
        gap: 8,
        fill: 'none',
        mainAlign: 'center',
        crossAlign: 'center',
        sizingH: 'hug',
        sizingV: 'hug',
        as: 'setSectionHeader',
    });
    const eyebrow = b.text({
        name: 'Eyebrow',
        parent: comp,
        text: 'KOLEKSI TERBARU',
        style: S.eyebrow,
        fill: C.accent,
        align: 'center',
    });
    const title = b.text({
        name: 'Title',
        parent: comp,
        text: 'The Essentials.',
        style: S.h2,
        fill: C.brand,
        align: 'center',
    });
    b.add('component.create', { ids: [comp] });
    b.add('component.addProperty', {
        id: comp,
        name: 'Eyebrow',
        type: 'text',
        default: 'KOLEKSI TERBARU',
    });
    b.add('component.addProperty', {
        id: comp,
        name: 'Title',
        type: 'text',
        default: 'The Essentials.',
    });
    b.add('component.bindProperty', {
        layer: eyebrow,
        property: 'Eyebrow',
        field: 'characters',
    });
    b.add('component.bindProperty', {
        layer: title,
        property: 'Title',
        field: 'characters',
    });
    b.add('node.set', {
        ids: [comp],
        name: 'Section Header / Karima',
        x: 80,
        y,
    });
    return comp;
}

export function buildFeatureItem(b, { y = 80 } = {}) {
    const comp = b.frame({
        name: 'Feature Item',
        width: 300,
        layout: 'horizontal',
        gap: 12,
        fill: 'none',
        crossAlign: 'center',
        sizingH: 'hug',
        sizingV: 'hug',
        as: 'setFeature',
    });
    b.add('node.create', {
        type: 'vector',
        name: 'Icon',
        parent: comp,
        path: iconPath('sparkles'),
        width: 20,
        height: 20,
        props: {
            stroke: C.gold,
            strokeWeight: 1.3,
            strokeCap: 'round',
            strokeJoin: 'round',
            fill: 'none',
        },
        select: false,
    });
    const body = b.frame({
        name: 'Text',
        parent: comp,
        layout: 'vertical',
        gap: 2,
        fill: 'none',
        sizingV: 'hug',
    });
    const title = b.text({
        name: 'Title',
        parent: body,
        text: 'MATERIAL PREMIUM PILIHAN',
        style: S.eyebrow,
        fill: C.brand,
    });
    b.text({
        name: 'Subtitle',
        parent: body,
        text: 'Lembut, adem, dan jatuh anggun',
        fontFamily: 'Marcellus',
        fontSize: 12,
        lineHeight: 18,
        fill: C.secondary,
    });
    b.add('component.create', { ids: [comp] });
    b.add('component.addProperty', {
        id: comp,
        name: 'Title',
        type: 'text',
        default: 'MATERIAL PREMIUM PILIHAN',
    });
    b.add('component.bindProperty', {
        layer: title,
        property: 'Title',
        field: 'characters',
    });
    b.add('node.set', { ids: [comp], name: 'Feature Item / Karima', x: 80, y });
    return comp;
}

export function buildQuantity(b, { y = 80 } = {}) {
    const comp = b.frame({
        name: 'Quantity Stepper',
        width: 120,
        height: 40,
        fill: C.white,
        stroke: C.brand25,
        layout: 'horizontal',
        mainAlign: 'spaceBetween',
        crossAlign: 'center',
        padding: [0, 12, 0, 12],
        radius: 0,
        sizingH: 'fixed',
        sizingV: 'fixed',
        as: 'setQuantity',
    });
    b.text({
        name: 'Minus',
        parent: comp,
        text: '−',
        style: S.label,
        fill: C.brand,
    });
    b.text({
        name: 'Value',
        parent: comp,
        text: '1',
        style: S.label,
        fill: C.ink,
    });
    b.text({
        name: 'Plus',
        parent: comp,
        text: '+',
        style: S.label,
        fill: C.brand,
    });
    b.add('component.create', { ids: [comp] });
    b.add('node.set', {
        ids: [comp],
        name: 'Quantity Stepper / Karima',
        x: 80,
        y,
    });
    return comp;
}

export function buildPagination(b, { y = 80 } = {}) {
    const comp = b.frame({
        name: 'Pagination',
        layout: 'horizontal',
        gap: 8,
        fill: 'none',
        sizingH: 'hug',
        sizingV: 'hug',
        as: 'setPagination',
    });
    for (const [label, active] of [
        ['1', true],
        ['2', false],
        ['3', false],
        ['→', false],
    ]) {
        const cell = b.frame({
            name: `Page ${label}`,
            parent: comp,
            width: 36,
            height: 36,
            fill: active ? C.brand : C.white,
            stroke: active ? C.brand : C.border,
            mainAlign: 'center',
            crossAlign: 'center',
            sizingH: 'fixed',
            sizingV: 'fixed',
        });
        b.text({
            name: 'Label',
            parent: cell,
            text: label,
            style: S.label,
            fill: active ? C.white : C.ink,
        });
    }
    b.add('component.create', { ids: [comp] });
    b.add('node.set', { ids: [comp], name: 'Pagination / Karima', x: 80, y });
    return comp;
}

/* ------------------------------------------------------------------ */
/* Icons                                                               */
/* ------------------------------------------------------------------ */

export const ICONS = {
    search: 'M10 4 A6 6 0 1 0 10 16 A6 6 0 1 0 10 4 Z M14.5 14.5 L20 20',
    bag: 'M5 8 H19 L18 20 H6 L5 8 Z M9 8 V6 A3 3 0 0 1 15 6 V8',
    heart: 'M12 20 C12 20 4 15.5 4 9.5 A4.5 4.5 0 0 1 12 7 A4.5 4.5 0 0 1 20 9.5 C20 15.5 12 20 12 20 Z',
    user: 'M12 4 A4 4 0 1 0 12 12 A4 4 0 1 0 12 4 Z M4 21 C4 16.5 7.5 14 12 14 C16.5 14 20 16.5 20 21',
    truck: 'M3 6 H14 V17 H3 Z M14 10 H18 L21 13 V17 H14 Z M7 17 A2 2 0 1 0 7 21 A2 2 0 1 0 7 17 Z M17.5 17 A2 2 0 1 0 17.5 21 A2 2 0 1 0 17.5 17 Z',
    shield: 'M12 3 L20 6 V12 C20 17 16 20.5 12 22 C8 20.5 4 17 4 12 V6 Z M9 12 L11 14 L15.5 9.5',
    sparkles:
        'M12 3 L13.8 9.2 L20 11 L13.8 12.8 L12 19 L10.2 12.8 L4 11 L10.2 9.2 Z M19 3 L19.8 5.2 L22 6 L19.8 6.8 L19 9 L18.2 6.8 L16 6 L18.2 5.2 Z',
    globe: 'M12 3 A9 9 0 1 0 12 21 A9 9 0 1 0 12 3 Z M3 12 H21 M12 3 C16 8 16 16 12 21 C8 16 8 8 12 3 Z',
    arrow: 'M5 19 L19 5 M9 5 H19 V15',
    close: 'M6 6 L18 18 M18 6 L6 18',
    chevron: 'M6 9 L12 15 L18 9',
    minus: 'M5 12 H19',
    plus: 'M12 5 V19 M5 12 H19',
    check: 'M5 12 L10 17 L19 7',
};

export function iconPath(name) {
    return ICONS[name] || ICONS.sparkles;
}

/* ------------------------------------------------------------------ */
/* Library page orchestration                                          */
/* ------------------------------------------------------------------ */

export function buildLibrary(b) {
    const sets = {};
    sets.button = buildButtonSet(b, { y: 80 });
    sets.badge = buildBadgeSet(b, { y: 420 });
    sets.field = buildFieldSet(b, { y: 620 }).set;
    sets.productCard = buildProductCardSet(b, { y: 1120 });
    sets.price = buildPriceSet(b, { y: 1900 });
    sets.collection = buildCollectionCard(b, { y: 2080 });
    sets.toast = buildToastSet(b, { y: 2720 });
    sets.sizeChip = buildSizeChipSet(b, { y: 3000 });
    sets.header = buildHeaderSet(b, { y: 3120 });
    sets.announcement = buildAnnouncement(b, { y: 3400 });
    sets.footer = buildFooter(b, { y: 3520 });
    sets.sectionHeader = buildSectionHeader(b, { y: 4180 });
    sets.feature = buildFeatureItem(b, { y: 4300 });
    sets.quantity = buildQuantity(b, { y: 4420 });
    sets.pagination = buildPagination(b, { y: 4500 });
    return sets;
}

/* ------------------------------------------------------------------ */
/* Instance helpers                                                    */
/* ------------------------------------------------------------------ */

export function instance(
    b,
    { component, parent, x, y, props, name, opacity, as },
) {
    const refId = as || b.uid('instance');
    b.add(
        'instance.create',
        { component, ...(parent ? { parent } : {}), x, y },
        refId,
    );
    if (props)
        b.add('instance.setProperties', {
            ids: [{ $ref: refId }],
            properties: props,
        });
    if (name || opacity !== undefined) {
        b.add('node.set', {
            ids: [{ $ref: refId }],
            ...(name ? { name } : {}),
            ...(opacity !== undefined ? { opacity } : {}),
        });
    }
    return { $ref: refId };
}
