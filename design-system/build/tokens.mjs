/**
 * Karima Design System — token source of truth.
 *
 * Mirrors resources/css/app.css (Tailwind v4 + shadcn/ui) and the
 * storefront palette used across resources/js/components/storefront.
 */

export const brand = {
    base: {
        name: 'brand/base',
        hex: '#F0EBE5',
        code: '--color-karima-base',
        label: 'Warm Linen',
    },
    primary: {
        name: 'brand/primary',
        hex: '#4A201E',
        code: '--color-karima-brand',
        label: 'Deep Burgundy',
    },
    accent: {
        name: 'brand/accent',
        hex: '#8C544F',
        code: '--color-karima-accent',
        label: 'Rosewood',
    },
    ink: {
        name: 'brand/ink',
        hex: '#261F1D',
        code: '--color-karima-ink',
        label: 'Espresso Ink',
    },
    gold: {
        name: 'brand/gold',
        hex: '#C5A059',
        code: '--color-karima-gold',
        label: 'Antique Gold',
    },
    sale: {
        name: 'brand/sale',
        hex: '#E7000B',
        code: '--color-karima-sale',
        label: 'Sale Red',
    },
    white: {
        name: 'brand/white',
        hex: '#FFFFFF',
        code: '--color-white',
        label: 'Paper White',
    },
};

/** Alpha steps used in the storefront markup (border-karima-brand/10, text-karima-ink/55, …). */
export const alpha = [
    ['alpha/primary-10', brand.primary.hex, 0.1, '--karima-brand-10'],
    ['alpha/primary-15', brand.primary.hex, 0.15, '--karima-brand-15'],
    ['alpha/primary-25', brand.primary.hex, 0.25, '--karima-brand-25'],
    ['alpha/ink-55', brand.ink.hex, 0.55, '--karima-ink-55'],
    ['alpha/ink-65', brand.ink.hex, 0.65, '--karima-ink-65'],
    ['alpha/ink-75', brand.ink.hex, 0.75, '--karima-ink-75'],
    ['alpha/base-80', brand.base.hex, 0.8, '--karima-base-80'],
    ['alpha/gold-40', brand.gold.hex, 0.4, '--karima-gold-40'],
    ['alpha/white-85', brand.white.hex, 0.85, '--karima-white-85'],
];

/** shadcn/ui theme tokens, exactly as defined in app.css (neutral base). */
export const theme = {
    light: {
        background: '#FFFFFF',
        foreground: '#0A0A0A',
        card: '#FFFFFF',
        'card-foreground': '#0A0A0A',
        popover: '#FFFFFF',
        'popover-foreground': '#0A0A0A',
        primary: '#171717',
        'primary-foreground': '#FAFAFA',
        secondary: '#F5F5F5',
        'secondary-foreground': '#171717',
        muted: '#F5F5F5',
        'muted-foreground': '#737373',
        accent: '#F5F5F5',
        'accent-foreground': '#171717',
        destructive: '#E7000B',
        'destructive-foreground': '#E7000B',
        border: '#E5E5E5',
        input: '#E5E5E5',
        ring: '#D4D4D4',
        sidebar: '#FAFAFA',
        'sidebar-foreground': '#0A0A0A',
        'sidebar-primary': '#171717',
        'sidebar-primary-foreground': '#FAFAFA',
        'sidebar-accent': '#F5F5F5',
        'sidebar-accent-foreground': '#171717',
        'sidebar-border': '#E5E5E5',
        'sidebar-ring': '#D4D4D4',
    },
    dark: {
        background: '#0A0A0A',
        foreground: '#FAFAFA',
        card: '#0A0A0A',
        'card-foreground': '#FAFAFA',
        popover: '#0A0A0A',
        'popover-foreground': '#FAFAFA',
        primary: '#FAFAFA',
        'primary-foreground': '#171717',
        secondary: '#262626',
        'secondary-foreground': '#FAFAFA',
        muted: '#262626',
        'muted-foreground': '#A1A1A1',
        accent: '#262626',
        'accent-foreground': '#FAFAFA',
        destructive: '#82181A',
        'destructive-foreground': '#FB2C36',
        border: '#262626',
        input: '#262626',
        ring: '#525252',
        sidebar: '#171717',
        'sidebar-foreground': '#FAFAFA',
        'sidebar-primary': '#FAFAFA',
        'sidebar-primary-foreground': '#171717',
        'sidebar-accent': '#262626',
        'sidebar-accent-foreground': '#FAFAFA',
        'sidebar-border': '#262626',
        'sidebar-ring': '#525252',
    },
};

export const storefront = {
    'surface/canvas': {
        value: '#FFFFFF',
        code: '--sf-canvas',
        note: 'Page background',
    },
    'surface/muted': {
        value: '#F0EBE5',
        code: '--sf-surface-muted',
        note: 'Linen blocks, image backdrops',
    },
    'surface/subtle': {
        value: '#F7F3EE',
        code: '--sf-surface-subtle',
        note: 'Tinted panels, category chips',
    },
    'surface/inverse': {
        value: '#4A201E',
        code: '--sf-surface-inverse',
        note: 'Footer, flash sale, announcement',
    },
    'text/primary': {
        value: '#261F1D',
        code: '--sf-text-primary',
        note: 'Body copy on light surfaces',
    },
    'text/brand': {
        value: '#4A201E',
        code: '--sf-text-brand',
        note: 'Headlines, nav, prices',
    },
    'text/secondary': {
        value: '#5E5652',
        code: '--sf-text-secondary',
        note: 'Product subtitles, meta',
    },
    'text/tertiary': {
        value: '#8C817B',
        code: '--sf-text-tertiary',
        note: 'Captions, placeholders',
    },
    'text/on-brand': {
        value: '#F0EBE5',
        code: '--sf-text-on-brand',
        note: 'Copy on deep burgundy',
    },
    'text/gold': {
        value: '#C5A059',
        code: '--sf-text-gold',
        note: 'Eyebrows inside dark sections',
    },
    'border/subtle': {
        value: '#E7DED4',
        code: '--sf-border-subtle',
        note: 'Hairlines, card outlines',
    },
    'border/strong': {
        value: '#4A201E',
        code: '--sf-border-strong',
        note: 'Outlined buttons, focus',
    },
    'focus/ring': {
        value: '#4A201E',
        code: '--sf-focus-ring',
        note: 'Keyboard focus ring',
    },
    'state/sale': {
        value: '#E7000B',
        code: '--sf-state-sale',
        note: 'Discount price, flash sale',
    },
    'state/success': {
        value: '#047857',
        code: '--sf-state-success',
        note: 'Order confirmation',
    },
    'state/warning': {
        value: '#B45309',
        code: '--sf-state-warning',
        note: 'Payment reminder',
    },
};

export const spacing = [
    ['space/0', 0, '0'],
    ['space/1', 4, '1'],
    ['space/2', 8, '2'],
    ['space/3', 12, '3'],
    ['space/4', 16, '4'],
    ['space/5', 20, '5'],
    ['space/6', 24, '6'],
    ['space/8', 32, '8'],
    ['space/10', 40, '10'],
    ['space/12', 48, '12'],
    ['space/16', 64, '16'],
    ['space/20', 80, '20'],
    ['space/24', 96, '24'],
    ['space/32', 128, '32'],
];

export const radii = [
    ['radius/none', 0, 'none'],
    ['radius/xs', 2, '2'],
    ['radius/sm', 4, '4'],
    ['radius/md', 6, '6'],
    ['radius/lg', 8, '8'],
    ['radius/xl', 10, '10'],
    ['radius/2xl', 12, '12'],
    ['radius/3xl', 16, '16'],
    ['radius/full', 999, 'full'],
];

export const layout = [
    ['layout/container-wide', 1280, 'max-w-7xl'],
    ['layout/container-storefront', 1024, '80% of 1280 on xl'],
    ['layout/header-height', 64, 'h-16'],
    ['layout/announcement-height', 36, 'announcement bar'],
    ['layout/input-height', 44, 'form control'],
    ['layout/button-height', 40, 'md'],
    ['layout/button-height-lg', 48, 'lg'],
    ['layout/media-ratio', 1.5, '2:3 portrait'],
    ['layout/grid-gutter', 24, '24px'],
];

export const type = [
    ['font/sans', 'Plus Jakarta Sans', '--font-sans'],
    ['font/serif', 'Marcellus', '--font-serif'],
    ['type/hero', 72, '--text-hero'],
    ['type/h1', 60, '--text-h1'],
    ['type/h2', 48, '--text-h2'],
    ['type/h3', 36, '--text-h3'],
    ['type/body', 14, '--text-body'],
    ['type/caption', 12, '--text-caption'],
    ['type/micro', 10, '--text-micro'],
];

export const motion = [
    ['motion/duration-fast', 200, '--motion-fast'],
    ['motion/duration-base', 300, '--motion-base'],
    ['motion/duration-slow', 500, '--motion-slow'],
    ['motion/duration-reveal', 1100, '--motion-reveal'],
    [
        'motion/ease-editorial',
        'cubic-bezier(0.19, 1, 0.22, 1)',
        '--ease-editorial',
    ],
    ['motion/ease-standard', 'cubic-bezier(0.4, 0, 0.2, 1)', '--ease-standard'],
];

export const textStyles = [
    // Marcellus — editorial display
    {
        name: 'Display/Hero',
        fontFamily: 'Marcellus',
        fontStyle: 'Regular',
        fontSize: 72,
        lineHeight: 76,
        letterSpacing: -1,
    },
    {
        name: 'Display/H1',
        fontFamily: 'Marcellus',
        fontStyle: 'Regular',
        fontSize: 60,
        lineHeight: 64,
        letterSpacing: -0.8,
    },
    {
        name: 'Display/H2',
        fontFamily: 'Marcellus',
        fontStyle: 'Regular',
        fontSize: 48,
        lineHeight: 52,
        letterSpacing: -0.6,
    },
    {
        name: 'Display/H3',
        fontFamily: 'Marcellus',
        fontStyle: 'Regular',
        fontSize: 36,
        lineHeight: 40,
        letterSpacing: -0.4,
    },
    {
        name: 'Display/H4',
        fontFamily: 'Marcellus',
        fontStyle: 'Regular',
        fontSize: 28,
        lineHeight: 34,
        letterSpacing: -0.2,
    },
    {
        name: 'Serif/Product',
        fontFamily: 'Marcellus',
        fontStyle: 'Regular',
        fontSize: 18,
        lineHeight: 24,
        letterSpacing: 0,
    },
    {
        name: 'Serif/Nav',
        fontFamily: 'Marcellus',
        fontStyle: 'Regular',
        fontSize: 28,
        lineHeight: 32,
        letterSpacing: 0,
    },
    // Plus Jakarta Sans — interface
    {
        name: 'Sans/Eyebrow',
        fontFamily: 'Plus Jakarta Sans',
        fontStyle: 'Medium',
        fontSize: 11,
        lineHeight: 16,
        letterSpacing: 4.4,
        textCase: 'upper',
    },
    {
        name: 'Sans/Eyebrow-Sm',
        fontFamily: 'Plus Jakarta Sans',
        fontStyle: 'Medium',
        fontSize: 10,
        lineHeight: 14,
        letterSpacing: 4.5,
        textCase: 'upper',
    },
    {
        name: 'Sans/Nav',
        fontFamily: 'Plus Jakarta Sans',
        fontStyle: 'Medium',
        fontSize: 12,
        lineHeight: 16,
        letterSpacing: 2.4,
        textCase: 'upper',
    },
    {
        name: 'Sans/Button',
        fontFamily: 'Plus Jakarta Sans',
        fontStyle: 'SemiBold',
        fontSize: 12,
        lineHeight: 16,
        letterSpacing: 2.4,
        textCase: 'upper',
    },
    {
        name: 'Sans/Button-Sm',
        fontFamily: 'Plus Jakarta Sans',
        fontStyle: 'SemiBold',
        fontSize: 11,
        lineHeight: 16,
        letterSpacing: 2.75,
        textCase: 'upper',
    },
    {
        name: 'Sans/Body-L',
        fontFamily: 'Plus Jakarta Sans',
        fontStyle: 'Regular',
        fontSize: 16,
        lineHeight: 26,
        letterSpacing: 0,
    },
    {
        name: 'Sans/Body',
        fontFamily: 'Plus Jakarta Sans',
        fontStyle: 'Regular',
        fontSize: 14,
        lineHeight: 22,
        letterSpacing: 0,
    },
    {
        name: 'Sans/Body-Light',
        fontFamily: 'Plus Jakarta Sans',
        fontStyle: 'Light',
        fontSize: 14,
        lineHeight: 22,
        letterSpacing: 0,
    },
    {
        name: 'Sans/Caption',
        fontFamily: 'Plus Jakarta Sans',
        fontStyle: 'Regular',
        fontSize: 12,
        lineHeight: 18,
        letterSpacing: 0,
    },
    {
        name: 'Sans/Micro',
        fontFamily: 'Plus Jakarta Sans',
        fontStyle: 'Bold',
        fontSize: 10,
        lineHeight: 14,
        letterSpacing: 1.5,
        textCase: 'upper',
    },
    {
        name: 'Sans/Label',
        fontFamily: 'Plus Jakarta Sans',
        fontStyle: 'Medium',
        fontSize: 12,
        lineHeight: 16,
        letterSpacing: 0,
    },
    {
        name: 'Sans/Input',
        fontFamily: 'Plus Jakarta Sans',
        fontStyle: 'Regular',
        fontSize: 14,
        lineHeight: 20,
        letterSpacing: 0,
    },
    {
        name: 'Sans/Price-S',
        fontFamily: 'Plus Jakarta Sans',
        fontStyle: 'SemiBold',
        fontSize: 14,
        lineHeight: 18,
        letterSpacing: 0,
    },
    {
        name: 'Sans/Price-M',
        fontFamily: 'Plus Jakarta Sans',
        fontStyle: 'SemiBold',
        fontSize: 16,
        lineHeight: 20,
        letterSpacing: 0,
    },
    {
        name: 'Sans/Price-L',
        fontFamily: 'Plus Jakarta Sans',
        fontStyle: 'SemiBold',
        fontSize: 24,
        lineHeight: 28,
        letterSpacing: 0,
    },
];

export const paintStyles = [
    ['Brand/Primary', brand.primary.hex],
    ['Brand/Base', brand.base.hex],
    ['Brand/Accent', brand.accent.hex],
    ['Brand/Ink', brand.ink.hex],
    ['Brand/Gold', brand.gold.hex],
    ['State/Sale', brand.sale.hex],
    ['State/Success', '#047857'],
    ['Surface/Canvas', '#FFFFFF'],
    ['Surface/Muted', '#F7F3EE'],
    ['Border/Subtle', '#E7DED4'],
    ['Border/Brand-10', { r: 74, g: 32, b: 30, a: 0.1 }],
    [
        'Overlay/Scrim',
        {
            type: 'linearGradient',
            stops: ['#00000000', '#000000B3'],
            from: [0, 0],
            to: [0, 1],
        },
    ],
    ['Overlay/Hero', { r: 0, g: 0, b: 0, a: 0.35 }],
];

export const easingCurves = [
    {
        name: 'Editorial',
        value: 'cubic-bezier(0.19, 1, 0.22, 1)',
        p1: [0.19, 1],
        p2: [0.22, 1],
    },
    {
        name: 'Standard',
        value: 'cubic-bezier(0.4, 0, 0.2, 1)',
        p1: [0.4, 0],
        p2: [0.2, 1],
    },
    { name: 'Linear', value: 'linear', p1: [0.33, 0.33], p2: [0.66, 0.66] },
];

export function hexToRgb(hex) {
    const h = hex.replace('#', '');
    return {
        r: parseInt(h.slice(0, 2), 16),
        g: parseInt(h.slice(2, 4), 16),
        b: parseInt(h.slice(4, 6), 16),
        a: 1,
    };
}
