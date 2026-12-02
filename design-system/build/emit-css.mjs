/**
 * Emit design-system/tokens.css from tokens.mjs.
 */

import fs from 'node:fs';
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
} from './tokens.mjs';

const hex = (h) => h.replace('#', '').slice(0, 6);
const rgb = (h) =>
    [0, 2, 4].map((i) => parseInt(hex(h).slice(i, i + 2), 16) / 255);
const lum = (h) => {
    const [r, g, b] = rgb(h).map((v) =>
        v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4,
    );
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};
const ratio = (a, b) => {
    const [l1, l2] = [lum(a), lum(b)].sort((x, y) => y - x);
    return ((l1 + 0.05) / (l2 + 0.05)).toFixed(2);
};

const lines = [];
const push = (s = '') => lines.push(s);

push(
    '/* ==========================================================================',
);
push('   KARIMA SYARI — DESIGN TOKENS');
push('   Source of truth: resources/css/app.css + storefront components.');
push('   Companion: karima-design-system.figcraft (FigCraft variables use the');
push('   same names, with / in place of -).');
push('');
push('   Storefront: editorial, sharp corners (0–4px), warm linen / burgundy.');
push('   Admin: shadcn/ui neutral, 10px radius — see the .admin-theme block.');
push(
    '   ========================================================================== */',
);
push();
push(':root {');
push('    /* ----------------------------------------------------------------');
push('       BRAND — CORE');
push(
    '       ---------------------------------------------------------------- */',
);
for (const c of [
    brand.base,
    brand.primary,
    brand.accent,
    brand.ink,
    brand.gold,
    brand.sale,
    brand.white,
]) {
    push(`    --karima-${c.name.split('/')[1]}: ${c.hex}; /* ${c.label} */`);
}
push();
push('    /* Alpha steps used across the storefront markup. */');
for (const [name, h, a] of alpha) {
    const key = name.replace('alpha/', '').replace(/-(?=\d)/, '-');
    const rgba = `${hex(h)}${Math.round(a * 255)
        .toString(16)
        .padStart(2, '0')
        .toUpperCase()}`;
    push(`    --karima-${key}: #${rgba};`);
}
push();
push('    /* ----------------------------------------------------------------');
push('       STOREFRONT — SEMANTIC ROLES');
push(
    '       ---------------------------------------------------------------- */',
);
for (const [name, spec] of Object.entries(storefront)) {
    push(
        `    --sf-${name.replace('/', '-')}: ${spec.value}; /* ${spec.note} */`,
    );
}
push();
push('    /* ----------------------------------------------------------------');
push('       SPACING — 4PX BASE (space/N = N × 4px)');
push(
    '       ---------------------------------------------------------------- */',
);
for (const [name, value] of spacing)
    push(`    --${name.replace('/', '-')}: ${value}px;`);
push();
push('    /* ----------------------------------------------------------------');
push('       RADIUS — STOREFRONT USES 0–4PX');
push(
    '       ---------------------------------------------------------------- */',
);
for (const [name, value] of radii)
    push(
        `    --${name.replace('/', '-')}: ${value === 999 ? '999px' : `${value}px`};`,
    );
push();
push('    /* ----------------------------------------------------------------');
push('       LAYOUT');
push(
    '       ---------------------------------------------------------------- */',
);
for (const [name, value] of layout) {
    if (value === undefined) continue;
    const unit = name.includes('ratio') ? '' : 'px';
    push(
        `    --${name.replace('layout/', '')}: ${typeof value === 'number' ? `${value}${unit}` : value};`,
    );
}
push();
push('    /* ----------------------------------------------------------------');
push('       TYPE — FAMILIES & SCALE');
push(
    '       ---------------------------------------------------------------- */',
);
push(
    `    --font-sans: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif;`,
);
push(`    --font-serif: 'Marcellus', ui-serif, Georgia, serif;`);
for (const [name, value] of type) {
    if (typeof value === 'number')
        push(`    --${name.replace('type/', 'text-')}: ${value}px;`);
}
push();
push('    /* Text style line-heights, for documentation parity. */');
for (const s of textStyles.filter((s) =>
    [
        'Display/Hero',
        'Display/H1',
        'Display/H2',
        'Display/H3',
        'Display/H4',
        'Serif/Product',
        'Sans/Eyebrow',
        'Sans/Nav',
        'Sans/Button',
        'Sans/Body-L',
        'Sans/Body',
        'Sans/Caption',
    ].includes(s.name),
)) {
    const key = s.name.toLowerCase().replace(/[/\s]+/g, '-');
    push(`    --lh-${key}: ${s.lineHeight}px;`);
}
push();
push('    /* ----------------------------------------------------------------');
push('       MOTION');
push(
    '       ---------------------------------------------------------------- */',
);
for (const [name, value] of motion) {
    const key = name.replace('motion/', '');
    push(
        `    --${key.startsWith('duration') ? key : `ease-${key.replace('ease-', '')}`}: ${typeof value === 'number' ? `${value}ms` : value};`,
    );
}
push('}');
push();
push(
    '/* ==========================================================================',
);
push('   ADMIN THEME — shadcn/ui neutral (matches resources/css/app.css)');
push('   Dark mode: add class="dark" on <html>.');
push(
    '   ========================================================================== */',
);
push(':root {');
for (const [key, value] of Object.entries(theme.light))
    push(`    --theme-${key}: ${value};`);
push('}');
push();
push('.dark {');
for (const [key, value] of Object.entries(theme.dark))
    push(`    --theme-${key}: ${value};`);
push('}');
push();
push(
    '/* ==========================================================================',
);
push('   CONTRAST NOTES (WCAG 2.1)');
push(
    '   ========================================================================== */',
);
const pairs = [
    ['Brand on linen', brand.primary.hex, brand.base.hex],
    ['Linen on brand', brand.base.hex, brand.primary.hex],
    ['Rosewood on white', brand.accent.hex, brand.white.hex],
    ['Gold on brand', brand.gold.hex, brand.primary.hex],
    ['Ink on white', brand.ink.hex, brand.white.hex],
    ['Secondary on white', storefront['text/secondary'].value, brand.white.hex],
    ['Sale on white', brand.sale.hex, brand.white.hex],
    ['Tertiary on white', '#8C817B', brand.white.hex],
];
for (const [label, fg, bg] of pairs) {
    push(`/* ${label.padEnd(22)} ${fg} on ${bg}: ${ratio(fg, bg)}:1 */`);
}
push();
push(
    '/* Gold is decorative: never body copy, only rules, eyebrows and icons. */',
);
push();

fs.writeFileSync(
    '/home/sandi/projects/karima-laravel/design-system/tokens.css',
    lines.join('\n'),
);
console.log('tokens.css written', lines.length, 'lines');
for (const [label, fg, bg] of pairs) console.log(label, ratio(fg, bg));
