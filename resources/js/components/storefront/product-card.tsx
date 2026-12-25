import { Link, router, usePage } from '@inertiajs/react';
import { Heart, Tag, Zap } from 'lucide-react';
import { useEffect, useState, type MouseEvent } from 'react';
import {
    PriceDisplay,
    type ProductCardItem,
} from '@/components/storefront/price-display';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';

interface ProductCardProps {
    product: ProductCardItem;
    locale: string;
    headingLevel?: 'h2' | 'h3';
    priority?: boolean;
}

export function ProductCard({
    product,
    locale,
    headingLevel = 'h2',
    priority = false,
}: ProductCardProps) {
    const Heading = headingLevel;
    const inStock = product.in_stock;
    const hasDiscount =
        Boolean(product.has_discount) &&
        product.original_price !== null &&
        product.original_price !== undefined &&
        product.original_price > product.price;
    const isFlashSale = Boolean(product.is_flash_sale);
    const promoText = product.promo_label || product.promo_badge;
    const quotaLimit = product.flash_sale_usage_limit ?? null;
    const quotaUsed = product.flash_sale_usage_count ?? 0;
    const quotaPercent =
        quotaLimit && quotaLimit > 0
            ? Math.min(100, Math.round((quotaUsed / quotaLimit) * 100))
            : null;
    const quotaRemaining =
        quotaLimit && quotaLimit > 0
            ? Math.max(0, quotaLimit - quotaUsed)
            : null;
    const colors = product.colors ?? [];

    const { auth, wishlistVariantIds = [] } =
        usePage<StorefrontSharedProps>().props;
    const variantId = product.default_variant_id ?? null;
    const serverWishlisted =
        variantId !== null && wishlistVariantIds.includes(variantId);
    const [wishlisted, setWishlisted] = useState(serverWishlisted);
    const [wishlistPending, setWishlistPending] = useState(false);
    const [loadSecondary, setLoadSecondary] = useState(false);

    useEffect(() => {
        setWishlisted(serverWishlisted);
    }, [serverWishlisted]);

    function handleWishlist(event: MouseEvent<HTMLButtonElement>) {
        event.preventDefault();
        event.stopPropagation();

        if (variantId === null) {
            return;
        }

        if (!auth?.user) {
            router.visit('/login');

            return;
        }

        const next = !wishlisted;
        setWishlisted(next);
        setWishlistPending(true);

        router.post(
            '/api/wishlist/toggle',
            { variant_id: variantId },
            {
                preserveScroll: true,
                preserveState: true,
                onError: () => setWishlisted(!next),
                onFinish: () => setWishlistPending(false),
            },
        );
    }

    return (
        <div
            className="group relative"
            onMouseEnter={() => {
                if (product.secondary_image_url && !loadSecondary) {
                    setLoadSecondary(true);
                }
            }}
            onFocus={() => {
                if (product.secondary_image_url && !loadSecondary) {
                    setLoadSecondary(true);
                }
            }}
        >
            <Link
                href={`/${locale}/products/${product.slug}`}
                className={`block focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:ring-offset-2 focus-visible:outline-none ${
                    !inStock ? 'opacity-85' : ''
                }`}
            >
                {/* Editorial 2:3 Portrait Frame */}
                <div
                    className={`relative mb-4 aspect-[2/3] w-full overflow-hidden rounded-none border border-karima-brand/15 bg-karima-base transition-colors duration-500 ${
                        inStock
                            ? 'group-hover:border-karima-brand/40'
                            : ''
                    }`}
                >
                    {product.image_url ? (
                        <img
                            src={product.image_url}
                            alt={product.name}
                            width={800}
                            height={1200}
                            loading={priority ? 'eager' : 'lazy'}
                            fetchPriority={priority ? 'high' : undefined}
                            decoding={priority ? 'sync' : 'async'}
                            className={`h-full w-full object-cover object-top transition-all duration-700 ease-out group-hover:scale-105 ${
                                product.secondary_image_url
                                    ? 'group-hover:opacity-0'
                                    : ''
                            }`}
                        />
                    ) : (
                        <div className="flex h-full items-center justify-center font-serif text-lg tracking-widest text-karima-brand/40 uppercase">
                            Karima
                        </div>
                    )}

                    {/* Instant Secondary Gallery Image Crossfade (Mounted on Hover/Focus) */}
                    {product.secondary_image_url && loadSecondary && (
                        <img
                            src={product.secondary_image_url}
                            alt={`${product.name} — Alternate`}
                            width={800}
                            height={1200}
                            loading="lazy"
                            decoding="async"
                            className="absolute inset-0 h-full w-full scale-105 object-cover object-top opacity-0 transition-all duration-700 ease-out group-hover:scale-100 group-hover:opacity-100"
                        />
                    )}

                    {/* Top-Left Editorial Badges */}
                    {!inStock ? (
                        <>
                            <div className="pointer-events-none absolute inset-0 z-10 bg-karima-base/60 backdrop-blur-[1px]" />
                            <span className="pointer-events-none absolute top-3 left-3 z-20 rounded-none bg-karima-brand px-2.5 py-1 text-[10px] font-bold tracking-widest text-karima-ivory uppercase">
                                {locale === 'en' ? 'Sold Out' : 'Stok Habis'}
                            </span>
                        </>
                    ) : isFlashSale ? (
                        <span className="absolute top-3 left-3 z-20 inline-flex items-center gap-1 rounded-none bg-karima-sale px-2.5 py-1 text-[10px] font-bold tracking-widest text-[#edd3db] uppercase">
                            <Zap className="h-3 w-3 fill-current" />
                            {product.flash_sale_badge || 'Flash Sale'}
                            {hasDiscount && product.discount_percent
                                ? ` -${product.discount_percent}%`
                                : ''}
                        </span>
                    ) : hasDiscount && product.discount_percent ? (
                        <span className="absolute top-3 left-3 z-20 rounded-none bg-karima-sale px-2.5 py-1 text-[10px] font-bold tracking-widest text-[#edd3db] uppercase">
                            {product.discount_percent}% OFF
                        </span>
                    ) : promoText ? (
                        <span className="absolute top-3 left-3 z-20 rounded-none bg-karima-brand px-2.5 py-1 text-[10px] font-bold tracking-widest text-karima-ivory uppercase">
                            Promo
                        </span>
                    ) : null}

                    {/* Subtle Editorial Quick View Reveal (Desktop Hover) */}
                    {inStock && (
                        <div className="pointer-events-none absolute inset-0 hidden bg-black/5 opacity-0 transition-opacity duration-500 group-hover:opacity-100 md:block">
                            <div className="absolute bottom-5 left-0 w-full text-center">
                                <span className="inline-block border border-white/85 bg-black/15 px-6 py-2.5 text-[10px] font-semibold tracking-[0.25em] text-[#edd3db] uppercase backdrop-blur-sm transition-colors duration-300 group-hover:bg-white/95 group-hover:text-karima-brand">
                                    {locale === 'en'
                                        ? 'Quick View'
                                        : 'Lihat Detail'}
                                </span>
                            </div>
                        </div>
                    )}
                </div>

                {/* Clean Centered Editorial Product Info */}
                <div className="flex flex-col items-center gap-1 px-1 text-center">
                    {product.category && (
                        <p className="text-[10px] font-medium tracking-[0.2em] text-karima-ink/70 uppercase">
                            {product.category}
                        </p>
                    )}

                    <Heading className="line-clamp-2 font-serif text-base leading-snug text-karima-heading transition-colors duration-300 group-hover:text-karima-accent sm:text-lg">
                        {product.name}
                    </Heading>

                    <PriceDisplay
                        price={product.price}
                        originalPrice={
                            inStock
                                ? (product.original_price ??
                                  product.compare_at_price)
                                : null
                        }
                        discountPercent={
                            inStock ? product.discount_percent : null
                        }
                        size="sm"
                        align="center"
                        locale={locale}
                        className="pt-0.5"
                    />

                    {/* Color Swatch Preview Dots */}
                    {colors.length > 0 && (
                        <div className="mt-1.5 flex items-center justify-center gap-1.5">
                            {colors.slice(0, 6).map((hex, idx) => (
                                <span
                                    key={`${hex}-${idx}`}
                                    className="h-2.5 w-2.5 rounded-full border border-stone-300 shadow-xs"
                                    style={{ backgroundColor: hex }}
                                />
                            ))}
                        </div>
                    )}

                    {/* Flash Sale Quota Progress or Subtle Promo Label */}
                    {isFlashSale &&
                    quotaPercent !== null &&
                    quotaRemaining !== null ? (
                        <div className="mt-2 w-full max-w-[180px]">
                            <div className="h-1.5 w-full overflow-hidden bg-rose-100">
                                <div
                                    className="h-full bg-karima-sale transition-all"
                                    style={{
                                        width: `${Math.max(8, quotaPercent)}%`,
                                    }}
                                />
                            </div>
                            <p className="mt-1 text-[10px] font-medium text-karima-sale">
                                {locale === 'en'
                                    ? `${quotaRemaining} promo slots left`
                                    : `Tersisa ${quotaRemaining} kuota`}
                            </p>
                        </div>
                    ) : promoText ? (
                        <p className="mt-1 inline-flex max-w-full items-center gap-1 text-[11px] font-medium text-karima-accent">
                            <Tag className="h-3 w-3 shrink-0" />
                            <span className="truncate">{promoText}</span>
                        </p>
                    ) : null}
                </div>
            </Link>

            <button
                type="button"
                onClick={handleWishlist}
                disabled={wishlistPending || variantId === null}
                aria-label={
                    wishlisted
                        ? locale === 'en'
                            ? 'Remove from wishlist'
                            : 'Hapus dari wishlist'
                        : locale === 'en'
                          ? 'Save to wishlist'
                          : 'Simpan ke wishlist'
                }
                aria-pressed={wishlisted}
                className="absolute top-3 right-3 z-30 flex h-8 w-8 items-center justify-center rounded-full bg-white text-karima-brand transition hover:scale-105 focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60 sm:h-9 sm:w-9"
            >
                <Heart
                    className={`h-4 w-4 transition-colors ${
                        wishlisted ? 'fill-rose-600 text-rose-600' : ''
                    }`}
                    strokeWidth={1.75}
                />
            </button>
        </div>
    );
}
