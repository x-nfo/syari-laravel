/**
 * Emits the full build plan (build/plan.json) consumed by apply.py.
 *
 * Why a plan instead of direct commands: component sets are created first on
 * the Library page; showcase boards then place instances by component id,
 * which apply.py resolves from the library batch results.
 */

import fs from 'node:fs';
import { Batch } from './lib.mjs';
import {
    brand,
    alpha,
    theme,
    storefront,
    spacing,
    radii,
    layout,
    type,
    motion,
    textStyles,
    paintStyles,
} from './tokens.mjs';
import { buildLibrary } from './components.mjs';
import {
    buildCover,
    buildBrandColorBoard,
    buildAdminColorBoard,
    buildTypographyBoard,
    buildSpaceBoard,
    buildIconsMotionBoard,
} from './foundations.mjs';
import {
    buildButtonsBoard,
    buildBadgesBoard,
    buildFormsBoard,
    buildProductCardBoard,
    buildCollectionBoard,
    buildHeaderBoard,
    buildFooterBoard,
    buildFeedbackBoard,
} from './boards.mjs';
import { buildStorefront, IMG } from './storefront.mjs';
import { buildHomepage2 } from './storefront2.mjs';

/* ------------------------------------------------------------------ */
/* Tokens                                                              */
/* ------------------------------------------------------------------ */

const tokenCommands = [];
const t = (command, params) => tokenCommands.push({ command, params });

t('variable.createCollection', { name: 'Brand' });
for (const c of [
    brand.base,
    brand.primary,
    brand.accent,
    brand.ink,
    brand.gold,
    brand.sale,
    brand.white,
]) {
    t('variable.create', {
        collection: 'Brand',
        name: c.name,
        type: 'color',
        value: c.hex,
    });
}
for (const [name, hex, a] of alpha) {
    const rgb = hex.replace('#', '').slice(0, 6);
    const av = Math.round(a * 255)
        .toString(16)
        .padStart(2, '0')
        .toUpperCase();
    t('variable.create', {
        collection: 'Brand',
        name,
        type: 'color',
        value: `#${rgb}${av}`,
    });
}

t('variable.createCollection', { name: 'Theme', modes: ['Light', 'Dark'] });
for (const [key, light] of Object.entries(theme.light)) {
    t('variable.create', {
        collection: 'Theme',
        name: `theme/${key}`,
        type: 'color',
        values: { Light: light, Dark: theme.dark[key] },
    });
}

t('variable.createCollection', { name: 'Storefront' });
for (const [name, spec] of Object.entries(storefront)) {
    t('variable.create', {
        collection: 'Storefront',
        name,
        type: 'color',
        value: spec.value,
    });
}

t('variable.createCollection', { name: 'Space' });
for (const [name, value] of spacing)
    t('variable.create', { collection: 'Space', name, type: 'number', value });

t('variable.createCollection', { name: 'Radius' });
for (const [name, value] of radii)
    t('variable.create', { collection: 'Radius', name, type: 'number', value });

t('variable.createCollection', { name: 'Layout' });
for (const [name, value] of layout) {
    if (value === undefined) continue;
    if (typeof value === 'number')
        t('variable.create', {
            collection: 'Layout',
            name,
            type: 'number',
            value,
        });
}

t('variable.createCollection', { name: 'Type' });
t('variable.create', {
    collection: 'Type',
    name: 'font/sans',
    type: 'string',
    value: 'Plus Jakarta Sans',
});
t('variable.create', {
    collection: 'Type',
    name: 'font/serif',
    type: 'string',
    value: 'Marcellus',
});
for (const [name, value] of type) {
    if (typeof value === 'number')
        t('variable.create', {
            collection: 'Type',
            name,
            type: 'number',
            value,
        });
}

t('variable.createCollection', { name: 'Motion' });
for (const [name, value] of motion) {
    t('variable.create', {
        collection: 'Motion',
        name,
        type: typeof value === 'number' ? 'number' : 'string',
        value,
    });
}

for (const [name, paint] of paintStyles) {
    const value =
        typeof paint === 'string' ? { type: 'solid', color: paint } : paint;
    t('style.create', { type: 'paint', name, value });
}

for (const s of textStyles) {
    t('style.create', {
        type: 'text',
        name: s.name,
        value: {
            fontFamily: s.fontFamily,
            fontStyle: s.fontStyle,
            fontSize: s.fontSize,
            lineHeight: s.lineHeight,
            letterSpacing: s.letterSpacing,
            ...(s.textCase ? { textCase: s.textCase } : {}),
        },
    });
}

/* ------------------------------------------------------------------ */
/* Pages & board batches                                               */
/* ------------------------------------------------------------------ */

const pages = [
    { name: '00 · Cover', background: '#F7F3EE' },
    { name: '01 · Foundations', background: '#F7F3EE' },
    { name: '02 · Components', background: '#F7F3EE' },
    { name: '03 · Storefront', background: '#FFFFFF' },
    { name: '90 · Library', background: '#F7F3EE' },
];

const batches = [];

// 00 · Cover
{
    const b = new Batch('Cover');
    buildCover(b, { imagePath: IMG.hero });
    batches.push({
        label: 'Cover',
        page: '00 · Cover',
        commands: b.commands,
        preview: { file: '00-cover.png', scale: 1 },
    });
}

// 01 · Foundations
{
    const boards = [
        {
            build: buildBrandColorBoard,
            h: 1420,
            preview: '01-colour-brand.png',
        },
        { build: buildAdminColorBoard, h: 660, preview: '01-colour-admin.png' },
        { build: buildTypographyBoard, h: 1080, preview: '01-typography.png' },
        { build: buildSpaceBoard, h: 980, preview: '01-space-radius.png' },
        {
            build: buildIconsMotionBoard,
            h: 700,
            preview: '01-icons-motion.png',
        },
    ];
    let y = 0;
    for (const board of boards) {
        const b = new Batch(`Foundations · ${board.preview}`);
        board.build(b, { y });
        batches.push({
            label: `Foundations ${board.preview}`,
            page: '01 · Foundations',
            commands: b.commands,
            preview: { file: board.preview, scale: 1 },
        });
        y += board.h + 120;
    }
}

// 02 · Components
{
    const boards = [
        { build: buildButtonsBoard, h: 680, preview: '02-buttons.png' },
        { build: buildBadgesBoard, h: 620, preview: '02-badges-price.png' },
        { build: buildFormsBoard, h: 800, preview: '02-forms.png' },
        {
            build: buildProductCardBoard,
            h: 930,
            preview: '02-product-card.png',
        },
        { build: buildCollectionBoard, h: 820, preview: '02-collections.png' },
        { build: buildHeaderBoard, h: 520, preview: '02-navigation.png' },
        { build: buildFooterBoard, h: 880, preview: '02-footer.png' },
        { build: buildFeedbackBoard, h: 580, preview: '02-feedback.png' },
    ];
    let y = 0;
    for (const board of boards) {
        const b = new Batch(`Components · ${board.preview}`);
        board.build(b, { y });
        batches.push({
            label: `Components ${board.preview}`,
            page: '02 · Components',
            commands: b.commands,
            preview: { file: board.preview, scale: 1 },
        });
        y += board.h + 96;
    }
}

// 03 · Storefront
{
    const b = new Batch('Storefront');
    buildStorefront(b);
    batches.push({
        label: 'Storefront',
        page: '03 · Storefront',
        commands: b.commands,
        preview: { file: '03-storefront.png', scale: 1 },
    });
}

// 03 · Storefront — variant 2 (dusty rose)
{
    const b = new Batch('Storefront · Dusty Rose');
    buildHomepage2(b, { y: 5450 });
    batches.push({
        label: 'Storefront · Dusty Rose',
        page: '03 · Storefront',
        commands: b.commands,
        preview: { file: '03-storefront-2.png', scale: 1 },
    });
}

// 90 · Library
const lib = new Batch('Components · Library');
buildLibrary(lib);

const plan = {
    file: 'Karima Design System',
    pages,
    tokens: { label: 'Tokens & styles', commands: tokenCommands },
    library: { label: 'Library', page: '90 · Library', commands: lib.commands },
    batches,
    libraryPreviews: [
        ['setButton', 'library-button.png', 1],
        ['setBadge', 'library-badge.png', 1],
        ['setField', 'library-field.png', 1],
        ['setProductCard', 'library-product-card.png', 1],
        ['setPrice', 'library-price.png', 1],
        ['setCollection', 'library-collection-card.png', 1],
        ['setToast', 'library-toast.png', 1],
        ['setSizeChip', 'library-size-chip.png', 1],
        ['setHeader', 'library-header.png', 1],
        ['setFooter', 'library-footer.png', 1],
        ['setSectionHeader', 'library-section-header.png', 1],
        ['setFeature', 'library-feature.png', 1],
        ['setQuantity', 'library-quantity.png', 1],
        ['setPagination', 'library-pagination.png', 1],
        ['setAnnouncement', 'library-announcement.png', 1],
    ],
};

fs.writeFileSync(
    new URL('./plan.json', import.meta.url),
    JSON.stringify(plan, null, 1),
);
console.log(
    `plan: ${tokenCommands.length} tokens, ${lib.commands.length} library cmds, ${batches.length} board batches, ${batches.reduce((n, b) => n + b.commands.length, 0)} board cmds`,
);
