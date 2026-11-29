import { Link, router, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Heart } from 'lucide-react';
import { useEffect, useRef, useState, type MouseEvent } from 'react';
import { type ProductCardItem } from '@/components/storefront/price-display';
import {
    formatIdr,
    type StorefrontSharedProps,
} from '@/layouts/storefront-layout';

interface RelatedProductsProps {
    products: ProductCardItem[];
    locale: string;
}

export function RelatedProducts({ products, locale }: RelatedProductsProps) {
    const scrollRef = useRef<HTMLDivElement>(null);

    if (products.length === 0) {
        return null;
    }

    function scroll(direction: 'left' | 'right') {
        const container = scrollRef.current;
        if (!container) {
            return;
        }
        const scrollAmount = 350;
        container.scrollBy({
            left: direction === 'left' ? -scrollAmount : scrollAmount,
            behavior: 'smooth',
        });
    }

    return (
        <section
            aria-roledescription="carousel"
            aria-label={
                locale === 'en'
                    ? 'You Might Also Like'
                    : 'Mungkin Anda Juga Suka'
            }
            className="mt-8 py-12 lg:mt-16"
        >
            {/* Header with Navigation */}
            <div className="mb-8 flex items-end justify-between gap-4">
                <div>
                    <span className="mb-2 block text-xxs font-bold tracking-[0.25em] text-karima-accent uppercase">
                        {locale === 'en'
                            ? 'Complete The Look'
                            : 'Lengkapi Penampilan'}
                    </span>
                    <h2 className="font-serif text-2xl text-karima-brand md:text-3xl">
                        {locale === 'en'
                            ? 'You Might Also Like'
                            : 'Mungkin Anda Juga Suka'}
                    </h2>
                </div>
                <div className="flex shrink-0 gap-3">
                    <button
                        type="button"
                        onClick={() => scroll('left')}
                        aria-label={
                            locale === 'en' ? 'Scroll left' : 'Geser ke kiri'
                        }
                        className="flex h-10 w-10 items-center justify-center border border-karima-brand/20 text-karima-brand transition-all hover:border-karima-brand hover:bg-karima-brand hover:text-white focus-visible:ring-1 focus-visible:ring-karima-brand focus-visible:outline-none disabled:opacity-50"
                    >
                        <ChevronLeft size={18} strokeWidth={1} />
                    </button>
                    <button
                        type="button"
                        onClick={() => scroll('right')}
                        aria-label={
                            locale === 'en' ? 'Scroll right' : 'Geser ke kanan'
                        }
                        className="flex h-10 w-10 items-center justify-center border border-karima-brand/20 text-karima-brand transition-all hover:border-karima-brand hover:bg-karima-brand hover:text-white focus-visible:ring-1 focus-visible:ring-karima-brand focus-visible:outline-none disabled:opacity-50"
                    >
                        <ChevronRight size={18} strokeWidth={1} />
                    </button>
                </div>
            </div>

            {/* Scrollable Container */}
            <div
                ref={scrollRef}
                className="no-scrollbar flex snap-x snap-mandatory gap-4 overflow-x-auto scroll-smooth pb-6 md:gap-5"
            >
                {products.map((product) => (
                    <RelatedProductItem
                        key={product.id}
                        product={product}
                        locale={locale}
                    />
                ))}
            </div>
        </section>
    );
}

function RelatedProductItem({
    product,
    locale,
}: {
    product: ProductCardItem;
    locale: string;
}) {
    const inStock = product.in_stock;
    const originalPrice =
        product.original_price ?? product.compare_at_price ?? null;
    const hasDiscount =
        Boolean(product.has_discount) &&
        originalPrice !== null &&
        originalPrice > product.price;
    const isFlashSale = Boolean(product.is_flash_sale);
    const discountPercent =
        hasDiscount && originalPrice !== null
            ? (product.discount_percent ??
              Math.max(
                  1,
                  Math.round(
                      ((originalPrice - product.price) / originalPrice) * 100,
                  ),
              ))
            : null;

    const { auth, wishlistVariantIds = [] } =
        usePage<StorefrontSharedProps>().props;
    const variantId = product.default_variant_id ?? null;
    const serverWishlisted =
        variantId !== null && wishlistVariantIds.includes(variantId);
    const [wishlisted, setWishlisted] = useState(serverWishlisted);
    const [wishlistPending, setWishlistPending] = useState(false);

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
            className={`group relative w-[45%] min-w-[45%] shrink-0 snap-start md:w-[calc(25%-1rem)] md:min-w-[calc(25%-1rem)] ${
                !inStock ? 'opacity-80' : ''
            }`}
        >
            <Link
                href={`/${locale}/products/${product.slug}`}
                className="block cursor-pointer focus-visible:ring-1 focus-visible:ring-karima-brand focus-visible:ring-offset-2 focus-visible:outline-none"
            >
                {/* Image Container */}
                <div
                    className={`relative mb-4 aspect-[2/3] w-full overflow-hidden bg-stone-100 ${
                        inStock
                            ? 'group-hover:shadow-2xl group-hover:shadow-karima-brand/5'
                            : ''
                    }`}
                >
                    {product.image_url ? (
                        <img
                            src={product.image_url}
                            alt={product.name}
                            loading="lazy"
                            decoding="async"
                            className={`h-full w-full object-cover object-top transition-all duration-1000 group-hover:scale-105 ${
                                product.secondary_image_url
                                    ? 'group-hover:opacity-0'
                                    : ''
                            }`}
                        />
                    ) : (
                        <div className="flex h-full items-center justify-center font-serif text-sm tracking-widest text-karima-brand/40 uppercase">
                            Karima
                        </div>
                    )}

                    {/* Secondary Image Crossfade on Hover */}
                    {product.secondary_image_url && (
                        <img
                            src={product.secondary_image_url}
                            alt={`${product.name} — Alternate`}
                            loading="lazy"
                            decoding="async"
                            className="absolute inset-0 h-full w-full scale-105 object-cover object-top opacity-0 transition-all duration-1000 group-hover:scale-100 group-hover:opacity-100"
                        />
                    )}

                    {/* Promo / Flash Sale Badge */}
                    {inStock && isFlashSale ? (
                        <span className="pointer-events-none absolute top-2 left-2 z-30 bg-karima-sale px-1.5 py-0.5 text-[8px] font-bold tracking-widest text-white uppercase shadow-sm">
                            {product.flash_sale_badge || 'FLASH SALE'}
                        </span>
                    ) : inStock && hasDiscount && discountPercent ? (
                        <span className="pointer-events-none absolute top-2 left-2 z-30 bg-karima-sale px-1.5 py-0.5 text-[8px] font-bold tracking-widest text-white uppercase shadow-sm">
                            {discountPercent}% OFF
                        </span>
                    ) : inStock && product.promo_badge ? (
                        <span className="pointer-events-none absolute top-2 left-2 z-30 bg-orange-600 px-1.5 py-0.5 text-[8px] font-bold tracking-widest text-white uppercase shadow-sm">
                            {product.promo_badge}
                        </span>
                    ) : null}

                    {/* Subtle Warm Hover Overlay */}
                    <div className="pointer-events-none absolute inset-0 bg-karima-brand/5 opacity-0 transition-opacity group-hover:opacity-100" />

                    {/* Out of Stock Overlay & Badge */}
                    {!inStock && (
                        <>
                            <div className="pointer-events-none absolute inset-0 z-20 bg-white/60 backdrop-blur-[1px] transition-opacity duration-300" />
                            <span className="pointer-events-none absolute top-3 left-3 z-30 border border-karima-brand bg-karima-brand px-2 py-1 text-[9px] font-bold tracking-widest text-white uppercase shadow-sm">
                                {locale === 'en' ? 'SOLD OUT' : 'STOK HABIS'}
                            </span>
                        </>
                    )}
                </div>

                {/* Product Info */}
                <div className="space-y-1 text-center md:text-left">
                    <h3 className="font-serif text-base text-karima-brand transition-colors duration-500 group-hover:text-karima-gold">
                        {product.name}
                    </h3>

                    <div
                        className={`pt-0.5 text-xs font-bold ${
                            inStock
                                ? 'text-karima-ink'
                                : 'text-karima-ink/40 line-through decoration-karima-ink/30'
                        }`}
                    >
                        {hasDiscount && inStock && originalPrice !== null ? (
                            <div className="flex items-center justify-center gap-2 md:justify-start">
                                <span className="text-[10px] font-normal text-karima-ink/30 line-through decoration-karima-ink/20">
                                    {formatIdr(originalPrice)}
                                </span>
                                <span className="text-karima-sale">
                                    {formatIdr(product.price)}
                                </span>
                            </div>
                        ) : (
                            <span>{formatIdr(product.price)}</span>
                        )}
                    </div>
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
                className="absolute top-2 right-2 z-40 flex h-8 w-8 items-center justify-center rounded-full bg-white/90 text-karima-brand shadow-sm backdrop-blur-sm transition hover:bg-white focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
            >
                <Heart
                    className={`h-3.5 w-3.5 transition-colors ${
                        wishlisted ? 'fill-rose-600 text-rose-600' : ''
                    }`}
                    strokeWidth={1.75}
                />
            </button>
        </div>
    );
}
