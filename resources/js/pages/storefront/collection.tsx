import { Head, router, usePage } from '@inertiajs/react';
import { Grid3x3, LayoutGrid, SlidersHorizontal, X } from 'lucide-react';
import { useState } from 'react';
import {
    CollectionFilterSidebar,
    type ActiveCollectionFilters,
    type CollectionFilterOptions,
} from '@/components/storefront/collection-filter-sidebar';
import { type ProductCardItem } from '@/components/storefront/price-display';
import { ProductCard } from '@/components/storefront/product-card';
import {
    formatIdr,
    type StorefrontSharedProps,
} from '@/layouts/storefront-layout';

interface CollectionProps {
    collection: {
        slug: string;
        name: string;
        description: string | null;
    };
    baseUrl?: string;
    products: ProductCardItem[];
    totalProducts?: number;
    sort: string;
    filters?: ActiveCollectionFilters;
    filterOptions?: CollectionFilterOptions;
}

const EMPTY_FILTERS: ActiveCollectionFilters = {
    colors: [],
    sizes: [],
    min_price: null,
    max_price: null,
};

const EMPTY_OPTIONS: CollectionFilterOptions = {
    colors: [],
    sizes: [],
    price_range: { min: 0, max: 1000000 },
};

export default function CollectionPage({
    collection,
    baseUrl,
    products,
    totalProducts,
    sort,
    filters = EMPTY_FILTERS,
    filterOptions = EMPTY_OPTIONS,
}: CollectionProps) {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const [mobileFilterOpen, setMobileFilterOpen] = useState(false);
    const [desktopCols, setDesktopCols] = useState<3 | 4>(3);

    const targetUrl = baseUrl || `/${locale}/collections/${collection.slug}`;
    const totalCount = totalProducts ?? products.length;

    const activeFilterCount =
        filters.colors.length +
        filters.sizes.length +
        (filters.min_price !== null || filters.max_price !== null ? 1 : 0);

    function navigateWithQuery(
        nextFilters: ActiveCollectionFilters,
        nextSort: string,
    ) {
        const params: Record<string, string> = {};
        if (nextSort && nextSort !== 'latest') {
            params.sort = nextSort;
        }
        if (nextFilters.colors.length > 0) {
            params.colors = nextFilters.colors.join(',');
        }
        if (nextFilters.sizes.length > 0) {
            params.sizes = nextFilters.sizes.join(',');
        }
        if (nextFilters.min_price !== null) {
            params.min_price = String(nextFilters.min_price);
        }
        if (nextFilters.max_price !== null) {
            params.max_price = String(nextFilters.max_price);
        }

        router.get(targetUrl, params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    function handleSortChange(nextSort: string) {
        navigateWithQuery(filters, nextSort);
    }

    function handleToggleColor(colorKey: string) {
        const nextColors = filters.colors.includes(colorKey)
            ? filters.colors.filter((c) => c !== colorKey)
            : [...filters.colors, colorKey];
        navigateWithQuery({ ...filters, colors: nextColors }, sort);
    }

    function handleToggleSize(sizeKey: string) {
        const nextSizes = filters.sizes.includes(sizeKey)
            ? filters.sizes.filter((s) => s !== sizeKey)
            : [...filters.sizes, sizeKey];
        navigateWithQuery({ ...filters, sizes: nextSizes }, sort);
    }

    function handleApplyPrice(
        minPrice: number | null,
        maxPrice: number | null,
    ) {
        navigateWithQuery(
            { ...filters, min_price: minPrice, max_price: maxPrice },
            sort,
        );
    }

    function handleClearAll() {
        navigateWithQuery(EMPTY_FILTERS, sort);
    }

    const colorLabelMap = new Map(
        filterOptions.colors.map((c) => [c.key, c.label]),
    );
    const sizeLabelMap = new Map(
        filterOptions.sizes.map((s) => [s.key, s.label]),
    );

    const priceChipLabel = (() => {
        if (filters.min_price !== null && filters.max_price !== null) {
            return `${formatIdr(filters.min_price)} – ${formatIdr(filters.max_price)}`;
        }
        if (filters.min_price !== null) {
            return `≥ ${formatIdr(filters.min_price)}`;
        }
        if (filters.max_price !== null) {
            return `≤ ${formatIdr(filters.max_price)}`;
        }

        return null;
    })();

    return (
        <>
            <Head title={collection.name} />
            <div className="mx-auto max-w-7xl px-4 py-10 lg:px-8 lg:py-14">
                {/* Editorial Collection Header */}
                <div className="border-b border-karima-brand/10 pb-8 text-center">
                    <span className="mb-3 block text-[10px] font-medium tracking-[0.4em] text-karima-accent uppercase">
                        {locale === 'en' ? 'Collection' : 'Koleksi'}
                    </span>
                    <h1 className="font-serif text-3xl text-karima-brand md:text-5xl">
                        {collection.name}
                    </h1>
                    {collection.description && (
                        <div
                            className="mx-auto mt-4 max-w-2xl text-sm leading-relaxed font-light text-karima-ink/70"
                            dangerouslySetInnerHTML={{
                                __html: collection.description,
                            }}
                        />
                    )}
                </div>

                {/* Sticky Editorial Toolbar */}
                <div className="sticky top-[60px] z-30 mt-2 flex items-center justify-between gap-4 border-b border-karima-brand/15 bg-karima-base/95 py-4 backdrop-blur-sm">
                    <div className="flex items-center gap-4">
                        {/* Mobile Filter Trigger */}
                        <button
                            type="button"
                            onClick={() => setMobileFilterOpen(true)}
                            className="inline-flex items-center gap-2 border border-karima-brand/20 px-3.5 py-2 text-[10px] font-medium tracking-[0.2em] text-karima-brand uppercase transition hover:border-karima-brand lg:hidden"
                        >
                            <SlidersHorizontal
                                className="h-3.5 w-3.5"
                                strokeWidth={1.5}
                            />
                            <span>{locale === 'en' ? 'Filter' : 'Filter'}</span>
                            {activeFilterCount > 0 && (
                                <span className="flex h-4 min-w-4 items-center justify-center bg-karima-brand px-1 text-[9px] text-[#edd3db]">
                                    {activeFilterCount}
                                </span>
                            )}
                        </button>

                        <p className="text-[11px] font-light tracking-[0.2em] text-karima-ink/55 uppercase">
                            {activeFilterCount > 0 ? (
                                <>
                                    <span className="font-normal text-karima-brand">
                                        {products.length}
                                    </span>{' '}
                                    / {totalCount}{' '}
                                    {locale === 'en' ? 'Products' : 'Produk'}
                                </>
                            ) : (
                                <>
                                    {products.length}{' '}
                                    {locale === 'en' ? 'Products' : 'Produk'}
                                </>
                            )}
                        </p>
                    </div>

                    <div className="flex items-center gap-5">
                        {/* Sort Selector */}
                        <div className="flex items-center gap-2">
                            <label
                                htmlFor="collection-sort"
                                className="hidden text-[10px] font-light tracking-[0.2em] text-karima-ink/45 uppercase sm:inline"
                            >
                                {locale === 'en' ? 'Sort' : 'Urutkan'}
                            </label>
                            <select
                                id="collection-sort"
                                value={sort}
                                onChange={(e) =>
                                    handleSortChange(e.target.value)
                                }
                                aria-label={
                                    locale === 'en' ? 'Sort by' : 'Urutkan'
                                }
                                className="border border-karima-brand/20 bg-transparent px-3 py-1.5 text-[11px] font-light tracking-wider text-karima-brand uppercase focus:border-karima-brand focus:outline-none"
                            >
                                <option value="latest">
                                    {locale === 'en' ? 'Newest' : 'Terbaru'}
                                </option>
                                <option value="price_asc">
                                    {locale === 'en'
                                        ? 'Price: Low to High'
                                        : 'Harga: Termurah'}
                                </option>
                                <option value="price_desc">
                                    {locale === 'en'
                                        ? 'Price: High to Low'
                                        : 'Harga: Termahal'}
                                </option>
                            </select>
                        </div>

                        {/* Desktop Grid Density Toggle (3 vs 4 Cols) */}
                        <div className="hidden items-center gap-1.5 border-l border-karima-brand/10 pl-5 lg:flex">
                            <button
                                type="button"
                                onClick={() => setDesktopCols(3)}
                                aria-label="3 column grid"
                                aria-pressed={desktopCols === 3}
                                className={`p-1 transition-colors ${
                                    desktopCols === 3
                                        ? 'text-karima-brand'
                                        : 'text-karima-ink/30 hover:text-karima-brand'
                                }`}
                            >
                                <LayoutGrid
                                    className="h-4 w-4"
                                    strokeWidth={1.5}
                                />
                            </button>
                            <button
                                type="button"
                                onClick={() => setDesktopCols(4)}
                                aria-label="4 column grid"
                                aria-pressed={desktopCols === 4}
                                className={`p-1 transition-colors ${
                                    desktopCols === 4
                                        ? 'text-karima-brand'
                                        : 'text-karima-ink/30 hover:text-karima-brand'
                                }`}
                            >
                                <Grid3x3
                                    className="h-4 w-4"
                                    strokeWidth={1.5}
                                />
                            </button>
                        </div>
                    </div>
                </div>

                {/* Active Filter Chips Bar */}
                {activeFilterCount > 0 && (
                    <div className="mt-5 flex flex-wrap items-center gap-2">
                        {priceChipLabel && (
                            <button
                                type="button"
                                onClick={() => handleApplyPrice(null, null)}
                                className="inline-flex items-center gap-1.5 border border-karima-brand/20 bg-karima-base/45 px-3 py-1 text-[10px] font-light tracking-wider text-karima-brand transition hover:border-karima-brand"
                            >
                                <span>
                                    {locale === 'en' ? 'Price' : 'Harga'}:{' '}
                                    {priceChipLabel}
                                </span>
                                <X className="h-3 w-3" strokeWidth={1.5} />
                            </button>
                        )}

                        {filters.colors.map((colorKey) => (
                            <button
                                key={`chip-color-${colorKey}`}
                                type="button"
                                onClick={() => handleToggleColor(colorKey)}
                                className="inline-flex items-center gap-1.5 border border-karima-brand/20 bg-karima-base/45 px-3 py-1 text-[10px] font-light tracking-wider text-karima-brand transition hover:border-karima-brand"
                            >
                                <span>
                                    {locale === 'en' ? 'Color' : 'Warna'}:{' '}
                                    {colorLabelMap.get(colorKey) ?? colorKey}
                                </span>
                                <X className="h-3 w-3" strokeWidth={1.5} />
                            </button>
                        ))}

                        {filters.sizes.map((sizeKey) => (
                            <button
                                key={`chip-size-${sizeKey}`}
                                type="button"
                                onClick={() => handleToggleSize(sizeKey)}
                                className="inline-flex items-center gap-1.5 border border-karima-brand/20 bg-karima-base/45 px-3 py-1 text-[10px] font-light tracking-wider text-karima-brand transition hover:border-karima-brand"
                            >
                                <span>
                                    {locale === 'en' ? 'Size' : 'Ukuran'}:{' '}
                                    {sizeLabelMap.get(sizeKey) ??
                                        sizeKey.toUpperCase()}
                                </span>
                                <X className="h-3 w-3" strokeWidth={1.5} />
                            </button>
                        ))}

                        <button
                            type="button"
                            onClick={handleClearAll}
                            className="ml-1 text-[10px] font-light tracking-[0.2em] text-karima-ink/50 uppercase underline decoration-karima-brand/20 underline-offset-4 hover:text-karima-brand"
                        >
                            {locale === 'en' ? 'Clear All' : 'Hapus Semua'}
                        </button>
                    </div>
                )}

                {/* Sidebar + Product Grid Layout */}
                <div className="mt-8 flex flex-col gap-10 lg:flex-row lg:items-start">
                    <CollectionFilterSidebar
                        mobileOpen={mobileFilterOpen}
                        onCloseMobile={() => setMobileFilterOpen(false)}
                        filters={filters}
                        options={filterOptions}
                        matchedCount={products.length}
                        locale={locale}
                        onToggleColor={handleToggleColor}
                        onToggleSize={handleToggleSize}
                        onApplyPrice={handleApplyPrice}
                        onClearAll={handleClearAll}
                    />

                    <div className="min-w-0 flex-1">
                        {products.length === 0 ? (
                            <div className="border-t border-karima-brand/5 py-24 text-center">
                                <p className="font-serif text-xl text-karima-brand/60">
                                    {activeFilterCount > 0
                                        ? locale === 'en'
                                            ? 'No products match your selected filters.'
                                            : 'Tidak ada produk yang cocok dengan filter Anda.'
                                        : locale === 'en'
                                          ? 'No products found in this collection.'
                                          : 'Belum ada produk di koleksi ini.'}
                                </p>
                                {activeFilterCount > 0 && (
                                    <button
                                        type="button"
                                        onClick={handleClearAll}
                                        className="mt-6 border border-karima-brand/30 px-6 py-2.5 text-[10px] font-medium tracking-[0.25em] text-karima-brand uppercase transition hover:border-karima-brand hover:bg-karima-brand hover:text-[#edd3db]"
                                    >
                                        {locale === 'en'
                                            ? 'Reset Filters'
                                            : 'Reset Filter'}
                                    </button>
                                )}
                            </div>
                        ) : (
                            <div
                                className={`grid grid-cols-2 gap-x-4 gap-y-12 md:gap-x-7 md:gap-y-16 ${
                                    desktopCols === 4
                                        ? 'lg:grid-cols-4'
                                        : 'lg:grid-cols-3'
                                }`}
                            >
                                {products.map((product, index) => (
                                    <ProductCard
                                        key={product.id}
                                        product={product}
                                        locale={locale}
                                        headingLevel="h2"
                                        priority={index < 4}
                                    />
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}
