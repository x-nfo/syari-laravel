import { X } from 'lucide-react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { createPortal } from 'react-dom';

export interface CollectionColorOption {
    key: string;
    label: string;
    hex: string | null;
    hexes: string[];
    swatch_image_url: string | null;
    count: number;
}

export interface CollectionSizeOption {
    key: string;
    label: string;
    count: number;
}

export interface CollectionFilterOptions {
    colors: CollectionColorOption[];
    sizes: CollectionSizeOption[];
    price_range: {
        min: number;
        max: number;
    };
}

export interface ActiveCollectionFilters {
    colors: string[];
    sizes: string[];
    min_price: number | null;
    max_price: number | null;
}

interface CollectionFilterSidebarProps {
    mobileOpen: boolean;
    onCloseMobile: () => void;
    filters: ActiveCollectionFilters;
    options: CollectionFilterOptions;
    matchedCount: number;
    locale: string;
    onToggleColor: (key: string) => void;
    onToggleSize: (key: string) => void;
    onApplyPrice: (minPrice: number | null, maxPrice: number | null) => void;
    onClearAll: () => void;
}

interface PricePreset {
    id: string;
    label: string;
    min: number | null;
    max: number | null;
}

function buildSwatchBackground(
    colors: string[],
    fallbackHex: string | null,
): string {
    const clean = colors.filter((hex) => Boolean(hex && hex.trim()));
    if (clean.length === 0) {
        return fallbackHex ?? '#4A201E';
    }
    if (clean.length === 1) {
        return clean[0];
    }
    if (clean.length === 2) {
        return `linear-gradient(135deg, ${clean[0]} 0%, ${clean[0]} 50%, ${clean[1]} 50%, ${clean[1]} 100%)`;
    }
    const step = 360 / clean.length;
    const stops = clean.map((hex, index) => {
        const start = Number((index * step).toFixed(2));
        const end = Number(((index + 1) * step).toFixed(2));

        return `${hex} ${start}deg ${end}deg`;
    });

    return `conic-gradient(${stops.join(', ')})`;
}

function isVeryLightHex(colors: string[], fallbackHex: string | null): boolean {
    const first = (colors[0] ?? fallbackHex ?? '').trim().toLowerCase();
    if (!first) {
        return false;
    }
    if (['#fff', '#ffffff', '#fafafa', '#f8f6f3', 'white'].includes(first)) {
        return true;
    }
    const hexMatch = /^#([0-9a-f]{6})$/i.exec(first);
    if (!hexMatch) {
        return false;
    }
    const hex = hexMatch[1];
    const r = Number.parseInt(hex.slice(0, 2), 16);
    const g = Number.parseInt(hex.slice(2, 4), 16);
    const b = Number.parseInt(hex.slice(4, 6), 16);

    return (0.299 * r + 0.587 * g + 0.114 * b) / 255 > 0.88;
}

function buildPricePresets(
    minLimit: number,
    maxLimit: number,
    locale: string,
): PricePreset[] {
    const candidates: PricePreset[] = [
        {
            id: 'under-250k',
            label: locale === 'en' ? 'Under Rp 250K' : '< Rp 250 rb',
            min: null,
            max: 250000,
        },
        {
            id: '250k-500k',
            label: locale === 'en' ? 'Rp 250K – 500K' : 'Rp 250 rb – 500 rb',
            min: 250000,
            max: 500000,
        },
        {
            id: '500k-750k',
            label: locale === 'en' ? 'Rp 500K – 750K' : 'Rp 500 rb – 750 rb',
            min: 500000,
            max: 750000,
        },
        {
            id: 'above-750k',
            label: locale === 'en' ? 'Above Rp 750K' : '> Rp 750 rb',
            min: 750000,
            max: null,
        },
    ];

    if (maxLimit <= 0) {
        return candidates;
    }

    const relevant = candidates.filter((preset) => {
        const lower = preset.min ?? 0;
        const upper = preset.max ?? Number.POSITIVE_INFINITY;

        return upper >= minLimit && lower <= maxLimit;
    });

    return relevant.length > 0 ? relevant : candidates;
}

function FilterAccordion({
    title,
    defaultOpen = true,
    children,
}: {
    title: string;
    defaultOpen?: boolean;
    children: ReactNode;
}) {
    const [open, setOpen] = useState(defaultOpen);

    return (
        <div className="border-b border-karima-brand/10 pb-6">
            <button
                type="button"
                onClick={() => setOpen((prev) => !prev)}
                aria-expanded={open}
                className="group flex w-full cursor-pointer items-center justify-between py-2 text-left focus-visible:ring-1 focus-visible:ring-karima-brand focus-visible:outline-none"
            >
                <span className="text-[10px] font-medium tracking-[0.25em] text-karima-brand uppercase">
                    {title}
                </span>
                <span className="flex items-center" aria-hidden="true">
                    {open ? (
                        <span className="h-[1.5px] w-2.5 bg-karima-brand/60 transition-colors group-hover:bg-karima-brand" />
                    ) : (
                        <span className="relative flex h-2.5 w-2.5 items-center justify-center">
                            <span className="absolute h-[1.5px] w-2.5 bg-karima-brand/60 transition-colors group-hover:bg-karima-brand" />
                            <span className="absolute h-2.5 w-[1.5px] bg-karima-brand/60 transition-colors group-hover:bg-karima-brand" />
                        </span>
                    )}
                </span>
            </button>
            {open && <div className="mt-4">{children}</div>}
        </div>
    );
}

function FilterBody({
    filters,
    options,
    locale,
    onToggleColor,
    onToggleSize,
    onApplyPrice,
    onClearAll,
}: Omit<
    CollectionFilterSidebarProps,
    'mobileOpen' | 'onCloseMobile' | 'matchedCount'
>) {
    const [minInput, setMinInput] = useState(
        filters.min_price !== null ? String(filters.min_price) : '',
    );
    const [maxInput, setMaxInput] = useState(
        filters.max_price !== null ? String(filters.max_price) : '',
    );
    const [showAllColors, setShowAllColors] = useState(false);

    useEffect(() => {
        setMinInput(
            filters.min_price !== null ? String(filters.min_price) : '',
        );
        setMaxInput(
            filters.max_price !== null ? String(filters.max_price) : '',
        );
    }, [filters.min_price, filters.max_price]);

    const presets = buildPricePresets(
        options.price_range.min,
        options.price_range.max,
        locale,
    );

    const hasActiveFilters =
        filters.colors.length > 0 ||
        filters.sizes.length > 0 ||
        filters.min_price !== null ||
        filters.max_price !== null;

    const visibleColors = showAllColors
        ? options.colors
        : options.colors.slice(0, 8);

    function handlePriceSubmit(e: FormEvent) {
        e.preventDefault();
        const parsedMin = minInput.trim() !== '' ? Number(minInput) : null;
        const parsedMax = maxInput.trim() !== '' ? Number(maxInput) : null;
        onApplyPrice(
            parsedMin !== null && Number.isFinite(parsedMin) && parsedMin >= 0
                ? Math.round(parsedMin)
                : null,
            parsedMax !== null && Number.isFinite(parsedMax) && parsedMax >= 0
                ? Math.round(parsedMax)
                : null,
        );
    }

    return (
        <div className="space-y-6">
            {/* Price Filter (Presets + Min/Max Inputs) */}
            <FilterAccordion
                title={locale === 'en' ? 'Price' : 'Harga'}
                defaultOpen
            >
                <div className="space-y-4">
                    {/* Quick Price Presets */}
                    <div className="flex flex-wrap gap-1.5">
                        {presets.map((preset) => {
                            const isActive =
                                filters.min_price === preset.min &&
                                filters.max_price === preset.max;

                            return (
                                <button
                                    key={preset.id}
                                    type="button"
                                    aria-pressed={isActive}
                                    onClick={() =>
                                        isActive
                                            ? onApplyPrice(null, null)
                                            : onApplyPrice(
                                                  preset.min,
                                                  preset.max,
                                              )
                                    }
                                    className={`border px-2.5 py-1.5 text-[10px] font-light tracking-wider transition-colors ${
                                        isActive
                                            ? 'border-karima-brand bg-karima-brand text-[#edd3db]'
                                            : 'border-karima-brand/20 bg-transparent text-karima-ink/75 hover:border-karima-brand'
                                    }`}
                                >
                                    {preset.label}
                                </button>
                            );
                        })}
                    </div>

                    {/* Min / Max Custom Inputs */}
                    <form onSubmit={handlePriceSubmit} className="space-y-2.5">
                        <div className="grid grid-cols-2 gap-2">
                            <div>
                                <label
                                    htmlFor="filter-min-price"
                                    className="mb-1 block text-[9px] font-light tracking-[0.2em] text-karima-ink/45 uppercase"
                                >
                                    Min (Rp)
                                </label>
                                <input
                                    id="filter-min-price"
                                    type="number"
                                    min={0}
                                    step={10000}
                                    inputMode="numeric"
                                    value={minInput}
                                    onChange={(e) =>
                                        setMinInput(e.target.value)
                                    }
                                    placeholder={String(
                                        options.price_range.min,
                                    )}
                                    className="w-full border border-karima-brand/20 bg-transparent px-2.5 py-2 text-xs font-light text-karima-ink placeholder:text-karima-ink/40 focus:border-karima-brand focus:outline-none"
                                />
                            </div>
                            <div>
                                <label
                                    htmlFor="filter-max-price"
                                    className="mb-1 block text-[9px] font-light tracking-[0.2em] text-karima-ink/45 uppercase"
                                >
                                    Max (Rp)
                                </label>
                                <input
                                    id="filter-max-price"
                                    type="number"
                                    min={0}
                                    step={10000}
                                    inputMode="numeric"
                                    value={maxInput}
                                    onChange={(e) =>
                                        setMaxInput(e.target.value)
                                    }
                                    placeholder={String(
                                        options.price_range.max,
                                    )}
                                    className="w-full border border-karima-brand/20 bg-transparent px-2.5 py-2 text-xs font-light text-karima-ink placeholder:text-karima-ink/40 focus:border-karima-brand focus:outline-none"
                                />
                            </div>
                        </div>

                        <button
                            type="submit"
                            className="w-full border border-karima-brand/25 py-2 text-[10px] font-medium tracking-[0.25em] text-karima-brand uppercase transition-colors hover:border-karima-brand hover:bg-karima-brand hover:text-[#edd3db]"
                        >
                            {locale === 'en' ? 'Apply Price' : 'Terapkan Harga'}
                        </button>
                    </form>
                </div>
            </FilterAccordion>

            {/* Color Filter (Swatches + Labels + Counts) */}
            {options.colors.length > 0 && (
                <FilterAccordion
                    title={locale === 'en' ? 'Color' : 'Warna'}
                    defaultOpen
                >
                    <div className="space-y-2.5">
                        {visibleColors.map((col) => {
                            const isSelected = filters.colors.includes(col.key);
                            const isLight =
                                !col.swatch_image_url &&
                                isVeryLightHex(col.hexes, col.hex);

                            return (
                                <button
                                    key={col.key}
                                    type="button"
                                    aria-pressed={isSelected}
                                    onClick={() => onToggleColor(col.key)}
                                    className="group flex w-full items-center justify-between gap-2.5 py-0.5 text-left focus-visible:ring-1 focus-visible:ring-karima-brand focus-visible:outline-none"
                                >
                                    <span className="flex min-w-0 items-center gap-3">
                                        <span
                                            className={`relative flex h-5 w-5 shrink-0 items-center justify-center rounded-full transition-all duration-200 ${
                                                isSelected
                                                    ? 'scale-105 ring-1 ring-karima-brand ring-offset-2'
                                                    : 'group-hover:ring-1 group-hover:ring-karima-brand/30 group-hover:ring-offset-1'
                                            }`}
                                        >
                                            <span
                                                className={`h-full w-full overflow-hidden rounded-full border ${
                                                    isLight
                                                        ? 'border-stone-200'
                                                        : 'border-transparent'
                                                }`}
                                                style={{
                                                    background:
                                                        col.swatch_image_url
                                                            ? undefined
                                                            : buildSwatchBackground(
                                                                  col.hexes,
                                                                  col.hex,
                                                              ),
                                                }}
                                            >
                                                {col.swatch_image_url && (
                                                    <img
                                                        src={
                                                            col.swatch_image_url
                                                        }
                                                        alt={col.label}
                                                        className="h-full w-full object-cover"
                                                    />
                                                )}
                                            </span>
                                        </span>
                                        <span
                                            className={`truncate text-xs transition-colors ${
                                                isSelected
                                                    ? 'font-normal text-karima-brand'
                                                    : 'font-light text-karima-ink/70 group-hover:text-karima-brand'
                                            }`}
                                        >
                                            {col.label}
                                        </span>
                                    </span>
                                    <span className="shrink-0 text-[10px] font-light text-karima-ink/40 tabular-nums">
                                        ({col.count})
                                    </span>
                                </button>
                            );
                        })}

                        {options.colors.length > 8 && (
                            <button
                                type="button"
                                onClick={() =>
                                    setShowAllColors((prev) => !prev)
                                }
                                className="pt-1 text-[10px] font-light tracking-[0.2em] text-karima-brand/70 uppercase underline decoration-karima-brand/20 underline-offset-4 hover:text-karima-brand"
                            >
                                {showAllColors
                                    ? locale === 'en'
                                        ? 'Show fewer'
                                        : 'Tampilkan lebih sedikit'
                                    : locale === 'en'
                                      ? `Show all (+${options.colors.length - 8})`
                                      : `Lihat semua (+${options.colors.length - 8})`}
                            </button>
                        )}
                    </div>
                </FilterAccordion>
            )}

            {/* Size Filter (Fashion-Ordered Sharp Karima Pills) */}
            {options.sizes.length > 0 && (
                <FilterAccordion
                    title={locale === 'en' ? 'Size' : 'Ukuran'}
                    defaultOpen
                >
                    <div className="grid grid-cols-3 gap-2">
                        {options.sizes.map((size) => {
                            const isSelected = filters.sizes.includes(size.key);

                            return (
                                <button
                                    key={size.key}
                                    type="button"
                                    aria-pressed={isSelected}
                                    onClick={() => onToggleSize(size.key)}
                                    className={`flex h-9 items-center justify-center gap-1 border px-2 text-[10px] tracking-widest uppercase transition-colors ${
                                        isSelected
                                            ? 'border-karima-brand bg-karima-brand font-medium text-[#edd3db]'
                                            : 'border-karima-brand/20 bg-transparent font-light text-karima-ink hover:border-karima-brand'
                                    }`}
                                >
                                    <span className="truncate">
                                        {size.label}
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                </FilterAccordion>
            )}

            {/* Clear All Link (Desktop) */}
            {hasActiveFilters && (
                <button
                    type="button"
                    onClick={onClearAll}
                    className="hidden w-full py-2 text-center text-[10px] font-light tracking-[0.25em] text-karima-ink/50 uppercase transition-colors hover:text-karima-brand lg:block"
                >
                    {locale === 'en'
                        ? 'Clear All Filters'
                        : 'Reset Semua Filter'}
                </button>
            )}
        </div>
    );
}

export function CollectionFilterSidebar(props: CollectionFilterSidebarProps) {
    const { mobileOpen, onCloseMobile, matchedCount, locale, onClearAll } =
        props;

    useEffect(() => {
        if (!mobileOpen) {
            return;
        }
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const onKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                onCloseMobile();
            }
        };
        window.addEventListener('keydown', onKeyDown);

        return () => {
            document.body.style.overflow = prev;
            window.removeEventListener('keydown', onKeyDown);
        };
    }, [mobileOpen, onCloseMobile]);

    return (
        <>
            {/* Desktop Sticky Sidebar */}
            <aside
                aria-label={
                    locale === 'en' ? 'Product filters' : 'Filter produk'
                }
                className="no-scrollbar hidden w-60 shrink-0 lg:sticky lg:top-24 lg:block lg:max-h-[calc(100vh-7rem)] lg:overflow-y-auto lg:pr-1 xl:w-64"
            >
                <FilterBody {...props} />
            </aside>

            {/* Mobile Off-Canvas Filter Drawer (Portaled to document.body) */}
            {mobileOpen &&
                typeof document !== 'undefined' &&
                createPortal(
                    <div
                        role="dialog"
                        aria-modal="true"
                        aria-label={
                            locale === 'en'
                                ? 'Filter products'
                                : 'Filter produk'
                        }
                        className="fixed inset-0 z-[100] flex lg:hidden"
                    >
                        <div
                            onClick={onCloseMobile}
                            className="fixed inset-0 bg-black/50 backdrop-blur-[2px]"
                        />

                        <div className="relative z-10 flex h-full w-[86vw] max-w-sm flex-col border-r border-karima-brand/20 bg-karima-base">
                            <div className="flex items-center justify-between border-b border-karima-brand/10 px-6 py-5">
                                <h2 className="font-serif text-xl text-karima-brand">
                                    {locale === 'en' ? 'Filters' : 'Filter'}
                                </h2>
                                <button
                                    type="button"
                                    onClick={onCloseMobile}
                                    aria-label={
                                        locale === 'en' ? 'Close' : 'Tutup'
                                    }
                                    className="flex h-9 w-9 items-center justify-center text-karima-brand hover:bg-karima-base"
                                >
                                    <X className="h-5 w-5" strokeWidth={1.5} />
                                </button>
                            </div>

                            <div className="no-scrollbar flex-1 overflow-y-auto px-6 py-6">
                                <FilterBody {...props} />
                            </div>

                            <div className="flex items-center gap-3 border-t border-karima-brand/15 bg-karima-base px-6 py-4">
                                <button
                                    type="button"
                                    onClick={() => {
                                        onClearAll();
                                        onCloseMobile();
                                    }}
                                    className="border border-karima-brand/25 px-4 py-3 text-[10px] font-medium tracking-[0.2em] text-karima-brand uppercase transition hover:border-karima-brand"
                                >
                                    {locale === 'en' ? 'Reset' : 'Reset'}
                                </button>
                                <button
                                    type="button"
                                    onClick={onCloseMobile}
                                    className="flex-1 bg-karima-brand px-4 py-3 text-[10px] font-semibold tracking-[0.25em] text-[#edd3db] uppercase transition hover:bg-black"
                                >
                                    {locale === 'en'
                                        ? `Show ${matchedCount} Product${matchedCount === 1 ? '' : 's'}`
                                        : `Tampilkan ${matchedCount} Produk`}
                                </button>
                            </div>
                        </div>
                    </div>,
                    document.body,
                )}
        </>
    );
}
