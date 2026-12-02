/**
 * Small builder DSL over FigCraft batch commands.
 * Every node gets a stable `as` name so later steps can reference it with $ref.
 */

import { textStyles } from './tokens.mjs';

const STYLE_PROPS = {};
for (const s of textStyles) {
    STYLE_PROPS[s.name] = {
        fontFamily: s.fontFamily,
        fontStyle: s.fontStyle,
        fontSize: s.fontSize,
        lineHeight: s.lineHeight,
        letterSpacing: s.letterSpacing,
        ...(s.textCase ? { textCase: s.textCase } : {}),
    };
}

export class Batch {
    constructor(label) {
        this.label = label;
        this.commands = [];
        this.seq = 0;
    }

    uid(prefix = 'n') {
        this.seq += 1;
        return `${prefix}_${this.seq}`;
    }

    add(command, params = {}, as) {
        const step = { command, params };
        if (as) step.as = as;
        this.commands.push(step);
        return as ? { $ref: as } : null;
    }

    ref(as) {
        return { $ref: as };
    }

    /** Absolute frame — used for boards and for precise documentation grids. */
    frame({
        name,
        parent,
        x = 0,
        y = 0,
        width,
        height,
        fill = '#FFFFFF',
        stroke,
        strokeWeight = 1,
        radius = 0,
        strokeSides,
        layout,
        gap = 0,
        crossGap,
        padding,
        mainAlign,
        crossAlign,
        sizingH,
        sizingV,
        clip,
        effects,
        as = this.uid('frame'),
    }) {
        const props = {};
        if (fill !== undefined) {
            if (typeof fill === 'object' && fill.type) props.fills = [fill];
            else props.fill = fill;
        }
        if (stroke) {
            props.stroke = stroke;
            props.strokeWeight = strokeWeight;
            props.strokeAlign = 'inside';
        }
        if (strokeSides) props.strokeSides = strokeSides;
        if (radius !== undefined) props.cornerRadius = radius;
        if (layout) {
            props.layout = layout;
            if (!sizingH) props.sizingH = width !== undefined ? 'fixed' : 'hug';
            if (!sizingV)
                props.sizingV = height !== undefined ? 'fixed' : 'hug';
        }
        if (gap) props.gap = gap;
        if (crossGap) props.crossGap = crossGap;
        if (padding) props.padding = padding;
        if (mainAlign) props.mainAlign = mainAlign;
        if (crossAlign) props.crossAlign = crossAlign;
        if (sizingH) props.sizingH = sizingH;
        if (sizingV) props.sizingV = sizingV;
        if (clip !== undefined) props.clip = clip;
        if (effects) props.effects = effects;

        return this.add(
            'node.create',
            {
                type: 'frame',
                name,
                x,
                y,
                ...(width !== undefined ? { width } : {}),
                ...(height !== undefined ? { height } : {}),
                ...(parent ? { parent } : {}),
                props,
                select: false,
            },
            as,
        );
    }

    rect({
        name,
        parent,
        x = 0,
        y = 0,
        width,
        height,
        fill = '#FFFFFF',
        stroke,
        strokeWeight = 1,
        radius = 0,
        effects,
        as = this.uid('rect'),
    }) {
        const props = {};
        if (fill !== undefined) {
            if (typeof fill === 'object' && fill.type) props.fills = [fill];
            else props.fill = fill;
        }
        if (stroke) {
            props.stroke = stroke;
            props.strokeWeight = strokeWeight;
            props.strokeAlign = 'inside';
        }
        if (radius !== undefined) props.cornerRadius = radius;
        if (effects) props.effects = effects;
        return this.add(
            'node.create',
            {
                type: 'rectangle',
                name,
                ...(parent ? { parent } : {}),
                x,
                y,
                width,
                height,
                props,
                select: false,
            },
            as,
        );
    }

    ellipse({
        name,
        parent,
        x,
        y,
        width,
        height,
        fill,
        stroke,
        strokeWeight = 1,
        as = this.uid('ellipse'),
    }) {
        const props = {};
        if (fill !== undefined) {
            if (typeof fill === 'object' && fill.type) props.fills = [fill];
            else props.fill = fill;
        }
        if (stroke) {
            props.stroke = stroke;
            props.strokeWeight = strokeWeight;
        }
        return this.add(
            'node.create',
            {
                type: 'ellipse',
                name,
                parent,
                x,
                y,
                width,
                height,
                props,
                select: false,
            },
            as,
        );
    }

    text({
        name,
        parent,
        x = 0,
        y = 0,
        text,
        style,
        fill = '#261F1D',
        width,
        align = 'left',
        textCase,
        lineHeight,
        fontSize,
        letterSpacing,
        fontStyle,
        fontFamily,
        opacity,
        textDecoration,
        as = this.uid('text'),
    }) {
        const props = { fill, textAlign: align };
        if (textDecoration) props.textDecoration = textDecoration;
        if (style && STYLE_PROPS[style]) {
            // Typography is set at creation so auto-layout parents hug the real
            // metrics; the style is linked afterwards for design-system parity.
            Object.assign(props, STYLE_PROPS[style]);
        } else {
            if (fontFamily) props.fontFamily = fontFamily;
            if (fontStyle) props.fontStyle = fontStyle;
            if (fontSize) props.fontSize = fontSize;
            if (lineHeight) props.lineHeight = lineHeight;
            if (letterSpacing !== undefined)
                props.letterSpacing = letterSpacing;
            if (textCase) props.textCase = textCase;
        }
        if (opacity !== undefined) props.opacity = opacity;
        const ref = this.add(
            'node.create',
            {
                type: 'text',
                name,
                ...(parent ? { parent } : {}),
                x,
                y,
                text,
                ...(width ? { width } : {}),
                props,
                select: false,
            },
            as,
        );
        if (style) {
            this.add('style.apply', { ids: [ref], style });
        }
        return ref;
    }

    vec({
        name,
        parent,
        x = 0,
        y = 0,
        path,
        width,
        height,
        stroke,
        strokeWeight = 1.5,
        fill = 'none',
        as = this.uid('vec'),
    }) {
        const props = {
            stroke,
            strokeWeight,
            strokeCap: 'round',
            strokeJoin: 'round',
            fill,
        };
        return this.add(
            'node.create',
            {
                type: 'vector',
                name,
                ...(parent ? { parent } : {}),
                x,
                y,
                path,
                ...(width ? { width } : {}),
                ...(height ? { height } : {}),
                props,
                select: false,
            },
            as,
        );
    }

    image({
        name,
        parent,
        x,
        y,
        width,
        height,
        path,
        mode = 'fill',
        as = this.uid('image'),
    }) {
        return this.add(
            'image.place',
            {
                name,
                ...(parent ? { parent } : {}),
                x,
                y,
                width,
                height,
                path,
                mode,
            },
            as,
        );
    }

    set(id, props) {
        return this.add('node.set', { ids: [id], ...props });
    }

    setMode(ids, collection, mode) {
        return this.add('variable.setMode', { ids, collection, mode });
    }
}

export const paint = (hex) => hex;

export const varFill = (name) => ({ $var: name });

export function gradient(stops, from = [0, 0], to = [0, 1]) {
    return { type: 'linearGradient', stops, from, to };
}

/** Deterministic pseudo-random for subtle texture. */
export function seeded(seed) {
    let s = seed;
    return () => {
        s = (s * 1664525 + 1013904223) % 4294967296;
        return s / 4294967296;
    };
}
