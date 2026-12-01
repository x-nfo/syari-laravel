import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Check,
    ChevronDown,
    Copy,
    MessageCircle,
    Minus,
    Plus,
    Ruler,
    Share2,
    ShoppingBag,
    Star,
    Tag,
    Zap,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { CountdownTimer } from '@/components/storefront/countdown-timer';
import {
    type AppliedAutoPromoItem,
    type AvailablePromoItem,
    type ProductCardItem,
} from '@/components/storefront/price-display';
import { ProductGallery } from '@/components/storefront/product-gallery';
import {
    ProductReviews,
    type ProductReviewContext,
    type ProductReviewItem,
    type ProductReviewSummary,
} from '@/components/storefront/product-reviews';
import { RelatedProducts } from '@/components/storefront/related-products';
import {
    SizeGuideModal,
    type SizeGuideData,
} from '@/components/storefront/size-guide-modal';
import {
    formatIdr,
    type StorefrontSharedProps,
} from '@/layouts/storefront-layout';

interface OptionValueData {
    id: number;
    code: string;
    name: string;
    color_hex: string | null;
    color_hexes: string[];
    swatch_image_url: string | null;
    variant_image_url: string | null;
}

function buildSwatchBackground(
    colors: string[] | undefined,
    fallbackHex: string | null,
): string {
    const clean = (colors ?? []).filter((hex) => Boolean(hex && hex.trim()));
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

function isVeryLightSwatch(
    colors: string[] | undefined,
    fallbackHex: string | null,
): boolean {
    const clean = (colors ?? []).filter((hex) => Boolean(hex && hex.trim()));
    const first = (clean[0] ?? fallbackHex ?? '').trim().toLowerCase();
    if (!first) {
        return false;
    }
    if (
        first === '#fff' ||
        first === '#ffffff' ||
        first === '#fafafa' ||
        first === '#f8f6f3' ||
        first === 'white'
    ) {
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
    const luminance = (0.299 * r + 0.587 * g + 0.114 * b) / 255;

    return luminance > 0.88;
}

interface OptionGroupData {
    id: number;
    code: string;
    name: string;
    display_type: 'pill' | 'color_swatch' | 'variant_image';
    values: OptionValueData[];
}

interface ProductVariantData {
    id: number;
    sku: string;
    name: string;
    price: number;
    base_price?: number;
    compare_at_price: number | null;
    original_price?: number | null;
    has_discount?: boolean;
    discount_percent?: number | null;
    discount_amount?: number;
    promo_label?: string | null;
    is_flash_sale?: boolean;
    flash_sale_badge?: string | null;
    flash_sale_ends_at?: string | null;
    flash_sale_usage_count?: number | null;
    flash_sale_usage_limit?: number | null;
    applied_auto_promo?: AppliedAutoPromoItem | null;
    stock_on_hand: number;
    low_stock_threshold?: number;
    is_low_stock?: boolean;
    track_inventory: boolean;
    in_stock: boolean;
    weight: number;
    image_url: string | null;
    option_value_ids: number[];
}

interface ProductProps {
    product: {
        id: number;
        slug: string;
        name: string;
        description: string;
        weight: number;
        material?: string | null;
        size_guide?: SizeGuideData | null;
        size_guide_html?: string | null;
        wishlisted_variant_ids?: number[];
        cart_items?: Array<{
            id: number;
            variant_id: number;
            quantity: number;
        }>;
        images: string[];
        collections?: Array<{ slug: string; name: string }>;
        available_promos?: AvailablePromoItem[];
        option_groups: OptionGroupData[];
        variants: ProductVariantData[];
        reviews: ProductReviewItem[];
        review_summary?: ProductReviewSummary;
        review_context?: ProductReviewContext;
    };
    relatedProducts?: ProductCardItem[];
}

function buildInitialSelections(
    optionGroups: OptionGroupData[],
    firstVariant?: ProductVariantData,
): Record<number, number> {
    const selections: Record<number, number> = {};
    if (!firstVariant) {
        return selections;
    }

    for (const group of optionGroups) {
        const matched = group.values.find((val) =>
            firstVariant.option_value_ids.includes(val.id),
        );
        if (matched) {
            selections[group.id] = matched.id;
        } else if (group.values[0]) {
            selections[group.id] = group.values[0].id;
        }
    }

    return selections;
}

function EditorialAccordion({
    title,
    defaultOpen = false,
    children,
}: {
    title: string;
    defaultOpen?: boolean;
    children: ReactNode;
}) {
    const [open, setOpen] = useState(defaultOpen);

    return (
        <div className="border-t border-karima-brand/5">
            <button
                type="button"
                onClick={() => setOpen((prev) => !prev)}
                aria-expanded={open}
                className="group flex w-full cursor-pointer items-center justify-between py-4 text-left lg:py-4.5"
            >
                <span className="text-[10px] font-medium tracking-[0.28em] text-karima-brand uppercase lg:text-xs">
                    {title}
                </span>
                <ChevronDown
                    className={`h-3.5 w-3.5 text-karima-brand/40 transition-transform duration-500 group-hover:text-karima-brand lg:h-4 lg:w-4 ${
                        open ? 'rotate-180' : ''
                    }`}
                    strokeWidth={1.25}
                />
            </button>
            {open && <div className="pb-5 lg:pb-6">{children}</div>}
        </div>
    );
}

export default function ProductPage({
    product,
    relatedProducts = [],
}: ProductProps) {
    const { locale, auth, siteSettings } =
        usePage<StorefrontSharedProps>().props;
    const hasMultiDimOptions =
        product.option_groups.length > 0 &&
        product.variants.some((v) => v.option_value_ids.length > 0);

    const [selectedOptions, setSelectedOptions] = useState<
        Record<number, number>
    >(() => buildInitialSelections(product.option_groups, product.variants[0]));
    const [selectedVariantId, setSelectedVariantId] = useState<number>(
        product.variants[0]?.id ?? 0,
    );
    const [submittingAction, setSubmittingAction] = useState<
        'cart' | 'checkout' | null
    >(null);
    const [copiedCode, setCopiedCode] = useState<string | null>(null);
    const [sharedLink, setSharedLink] = useState(false);
    const [sizeGuideOpen, setSizeGuideOpen] = useState(false);
    const hasSizeGuide =
        Boolean(product.size_guide) || Boolean(product.size_guide_html);

    const sortedOptionGroups = [...product.option_groups].sort((a, b) => {
        const isAColor =
            a.display_type === 'color_swatch' ||
            /color|colour|shade|warna/i.test(`${a.code} ${a.name}`);
        const isBColor =
            b.display_type === 'color_swatch' ||
            /color|colour|shade|warna/i.test(`${b.code} ${b.name}`);
        if (isAColor && !isBColor) {
            return -1;
        }
        if (!isAColor && isBColor) {
            return 1;
        }

        return 0;
    });

    const activeVariant = hasMultiDimOptions
        ? (product.variants.find((v) =>
              product.option_groups.every((g) => {
                  const chosenId = selectedOptions[g.id];

                  return (
                      chosenId !== undefined &&
                      v.option_value_ids.includes(chosenId)
                  );
              }),
          ) ?? product.variants.find((v) => v.id === selectedVariantId))
        : (product.variants.find((v) => v.id === selectedVariantId) ??
          product.variants[0]);

    const isWishlisted = Boolean(
        activeVariant &&
        (product.wishlisted_variant_ids ?? []).includes(activeVariant.id),
    );
    const primaryCollection = product.collections?.[0] ?? null;

    const activeOriginalPrice =
        activeVariant?.original_price ??
        activeVariant?.compare_at_price ??
        null;
    const activeHasDiscount = Boolean(
        activeVariant &&
        activeOriginalPrice !== null &&
        activeOriginalPrice > activeVariant.price,
    );

    const activeCartItem = activeVariant
        ? ((product.cart_items ?? []).find(
              (item) => item.variant_id === activeVariant.id,
          ) ?? null)
        : null;
    const qtyInCart = activeCartItem?.quantity ?? 0;
    const maxAllowedQty =
        activeVariant && activeVariant.track_inventory
            ? Math.max(0, activeVariant.stock_on_hand)
            : 99;
    const canIncrementCart =
        Boolean(activeVariant?.in_stock) &&
        qtyInCart < maxAllowedQty &&
        submittingAction === null;

    const reviewCount = product.review_summary?.total ?? product.reviews.length;
    const avgRating =
        product.review_summary?.average ??
        (reviewCount > 0
            ? product.reviews.reduce((acc, r) => acc + r.rating, 0) /
              reviewCount
            : 0);

    function handleSelectOption(groupId: number, valueId: number) {
        const nextSelections = { ...selectedOptions, [groupId]: valueId };

        const exactMatch = product.variants.find((v) =>
            product.option_groups.every((g) => {
                const chosen = nextSelections[g.id];

                return (
                    chosen !== undefined && v.option_value_ids.includes(chosen)
                );
            }),
        );

        if (exactMatch) {
            setSelectedOptions(nextSelections);
            setSelectedVariantId(exactMatch.id);

            return;
        }

        const fallbackMatch = product.variants.find((v) =>
            v.option_value_ids.includes(valueId),
        );
        if (fallbackMatch) {
            setSelectedOptions(
                buildInitialSelections(product.option_groups, fallbackMatch),
            );
            setSelectedVariantId(fallbackMatch.id);
        } else {
            setSelectedOptions(nextSelections);
        }
    }

    function isOptionCombinationAvailable(
        groupId: number,
        valueId: number,
    ): boolean {
        const candidateSelections = { ...selectedOptions, [groupId]: valueId };

        return product.variants.some(
            (v) =>
                v.in_stock &&
                product.option_groups.every((g) => {
                    const chosen = candidateSelections[g.id];

                    return (
                        chosen === undefined ||
                        v.option_value_ids.includes(chosen)
                    );
                }),
        );
    }

    function addToCart(redirectToCheckout = false) {
        if (!activeVariant || !activeVariant.in_stock) {
            return;
        }
        // If this variant is already in the cart and user taps Checkout Now,
        // go directly to checkout without duplicating the item.
        if (redirectToCheckout && qtyInCart > 0) {
            setSubmittingAction('checkout');
            router.visit(`/${locale}/checkout`, {
                onFinish: () => setSubmittingAction(null),
            });

            return;
        }

        setSubmittingAction(redirectToCheckout ? 'checkout' : 'cart');
        router.post(
            '/api/cart/items',
            {
                variant_id: activeVariant.id,
                quantity: 1,
                open_drawer: !redirectToCheckout,
            },
            {
                preserveScroll: !redirectToCheckout,
                onSuccess: () => {
                    if (redirectToCheckout) {
                        router.visit(`/${locale}/checkout`);
                    }
                },
                onFinish: () => setSubmittingAction(null),
            },
        );
    }

    function updateCartQuantity(nextQuantity: number) {
        if (!activeCartItem || submittingAction !== null) {
            return;
        }

        if (nextQuantity <= 0) {
            setSubmittingAction('cart');
            router.delete(`/api/cart/items/${activeCartItem.id}`, {
                preserveScroll: true,
                onFinish: () => setSubmittingAction(null),
            });

            return;
        }

        const boundedQuantity = Math.min(maxAllowedQty, nextQuantity);
        if (boundedQuantity === qtyInCart) {
            return;
        }

        setSubmittingAction('cart');
        router.patch(
            `/api/cart/items/${activeCartItem.id}`,
            { quantity: boundedQuantity },
            {
                preserveScroll: true,
                onFinish: () => setSubmittingAction(null),
            },
        );
    }

    function toggleWishlist() {
        if (!activeVariant) {
            return;
        }
        if (!auth.user) {
            router.visit('/login');

            return;
        }
        router.post(
            '/api/wishlist/toggle',
            { variant_id: activeVariant.id },
            { preserveScroll: true },
        );
    }

    function copyPromoCode(code: string) {
        if (typeof navigator !== 'undefined' && navigator.clipboard) {
            void navigator.clipboard.writeText(code);
        }
        setCopiedCode(code);
        window.setTimeout(() => {
            setCopiedCode((current) => (current === code ? null : current));
        }, 2000);
    }

    function handleShare() {
        if (typeof window === 'undefined') {
            return;
        }
        const shareUrl = window.location.href;
        if (navigator.share) {
            void navigator
                .share({ title: product.name, url: shareUrl })
                .catch(() => {});

            return;
        }
        if (navigator.clipboard) {
            void navigator.clipboard.writeText(shareUrl);
        }
        setSharedLink(true);
        window.setTimeout(() => setSharedLink(false), 2000);
    }

    const whatsappConsultUrl = (() => {
        if (!siteSettings.whatsapp_url) {
            return null;
        }
        const variantNote = activeVariant ? ` (${activeVariant.name})` : '';
        const text =
            locale === 'en'
                ? `Assalamualaikum Karima, I would like to ask about ${product.name}${variantNote}.`
                : `Assalamualaikum Karima, saya ingin bertanya tentang ${product.name}${variantNote}.`;
        const sep = siteSettings.whatsapp_url.includes('?') ? '&' : '?';

        return `${siteSettings.whatsapp_url}${sep}text=${encodeURIComponent(text)}`;
    })();

    // Schema.org Product JSON-LD for Google Rich Snippets
    const productJsonLd = {
        '@context': 'https://schema.org',
        '@type': 'Product',
        name: product.name,
        image: product.images,
        sku: activeVariant?.sku,
        brand: {
            '@type': 'Brand',
            name: siteSettings.store_name || 'Karima Syari',
        },
        offers: activeVariant
            ? {
                  '@type': 'Offer',
                  priceCurrency: 'IDR',
                  price: activeVariant.price,
                  availability: activeVariant.in_stock
                      ? 'https://schema.org/InStock'
                      : 'https://schema.org/OutOfStock',
              }
            : undefined,
        ...(reviewCount > 0
            ? {
                  aggregateRating: {
                      '@type': 'AggregateRating',
                      ratingValue: Number(avgRating.toFixed(1)),
                      reviewCount,
                  },
              }
            : {}),
    };

    return (
        <>
            <Head title={product.name}>
                <script type="application/ld+json">
                    {JSON.stringify(productJsonLd)}
                </script>
            </Head>

            <div className="mx-auto max-w-7xl px-4 pt-4 pb-24 lg:px-8 lg:pt-5 lg:pb-16">
                {/* 60/40 Editorial Gallery + Product Info Buy Box */}
                <div className="items-start lg:grid lg:grid-cols-5 lg:gap-14 xl:gap-20">
                    {/* Left 60% — Full-Width 3:4 Gallery + Bottom Thumbnails */}
                    <div
                        data-product-gallery
                        className="relative lg:col-span-3"
                    >
                        <ProductGallery
                            images={product.images}
                            productName={product.name}
                            activeVariantImage={
                                activeVariant?.image_url ?? null
                            }
                            isFlashSale={activeVariant?.is_flash_sale}
                            flashSaleBadge={activeVariant?.flash_sale_badge}
                            hasDiscount={activeVariant?.has_discount}
                            discountPercent={activeVariant?.discount_percent}
                            isWishlisted={isWishlisted}
                            onToggleWishlist={toggleWishlist}
                            locale={locale}
                        />
                    </div>

                    {/* Right 40% — Sticky Karima Editorial Buy Box */}
                    <div className="mt-10 lg:sticky lg:top-20 lg:col-span-2 lg:mt-0">
                        <div className="space-y-5 lg:space-y-6">
                            {/* Category Eyebrow + Share + Serif Title + Serif Price */}
                            <div className="space-y-2 lg:space-y-2.5">
                                <div className="flex items-center justify-between gap-2">
                                    <span className="text-[10px] font-medium tracking-[0.35em] text-karima-accent uppercase lg:text-xs">
                                        {primaryCollection?.name ||
                                            siteSettings.store_name ||
                                            'Karima Syari'}
                                    </span>
                                    <button
                                        type="button"
                                        onClick={handleShare}
                                        className="inline-flex items-center gap-1.5 text-[10px] font-light tracking-[0.2em] text-karima-ink/50 uppercase transition-colors hover:text-karima-brand lg:text-xs"
                                    >
                                        {sharedLink ? (
                                            <>
                                                <Check className="h-3 w-3 text-emerald-700 lg:h-3.5 lg:w-3.5" />
                                                {locale === 'en'
                                                    ? 'Copied'
                                                    : 'Tersalin'}
                                            </>
                                        ) : (
                                            <>
                                                <Share2
                                                    className="h-3 w-3 lg:h-3.5 lg:w-3.5"
                                                    strokeWidth={1.5}
                                                />
                                                {locale === 'en'
                                                    ? 'Share'
                                                    : 'Bagikan'}
                                            </>
                                        )}
                                    </button>
                                </div>

                                <h1 className="font-serif text-4xl leading-[1.08] tracking-tight text-karima-brand md:text-5xl lg:text-[3.25rem] xl:text-[3.75rem]">
                                    {product.name}
                                </h1>

                                {/* Inline Rating Anchor */}
                                {reviewCount > 0 && (
                                    <a
                                        href="#reviews"
                                        className="inline-flex items-center gap-1.5 text-[11px] font-light text-karima-ink/60 hover:text-karima-brand lg:text-[13px]"
                                    >
                                        <span className="flex items-center gap-1 text-karima-gold">
                                            <Star className="h-3 w-3 fill-current lg:h-3.5 lg:w-3.5" />
                                            <span className="font-normal text-karima-brand">
                                                {avgRating.toFixed(1)}
                                            </span>
                                        </span>
                                        <span className="underline decoration-karima-brand/25 underline-offset-4">
                                            ({reviewCount}{' '}
                                            {locale === 'en'
                                                ? reviewCount === 1
                                                    ? 'review'
                                                    : 'reviews'
                                                : 'ulasan'}
                                            )
                                        </span>
                                    </a>
                                )}

                                {/* Karima Editorial Serif Price */}
                                {activeVariant && (
                                    <div className="flex flex-wrap items-baseline gap-3 pt-1 font-serif text-xl font-normal tracking-widest text-karima-brand sm:text-2xl lg:pt-1.5 lg:text-[1.75rem]">
                                        {activeHasDiscount &&
                                        activeOriginalPrice !== null &&
                                        activeVariant.in_stock ? (
                                            <>
                                                <span className="text-base text-karima-ink/35 line-through decoration-karima-ink/30 sm:text-lg lg:text-xl">
                                                    {formatIdr(
                                                        activeOriginalPrice,
                                                    )}
                                                </span>
                                                <span className="text-karima-sale">
                                                    {formatIdr(
                                                        activeVariant.price,
                                                    )}
                                                </span>
                                            </>
                                        ) : (
                                            <span>
                                                {formatIdr(activeVariant.price)}
                                            </span>
                                        )}
                                    </div>
                                )}
                            </div>

                            {/* Live Flash Sale Countdown Banner */}
                            {activeVariant?.applied_auto_promo?.is_flash_sale &&
                                activeVariant.applied_auto_promo.ends_at && (
                                    <div className="bg-karima-brand p-3.5 text-karima-base">
                                        <div className="flex flex-wrap items-center justify-between gap-3">
                                            <div className="flex items-center gap-2">
                                                <Zap className="h-3.5 w-3.5 fill-karima-gold text-karima-gold" />
                                                <div>
                                                    <p className="text-[10px] font-semibold tracking-[0.25em] text-karima-gold uppercase">
                                                        {activeVariant
                                                            .applied_auto_promo
                                                            .flash_sale_badge ||
                                                            'Flash Sale'}
                                                    </p>
                                                    <p className="text-[11px] font-light text-white/90">
                                                        {
                                                            activeVariant
                                                                .applied_auto_promo
                                                                .name
                                                        }
                                                    </p>
                                                </div>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <span className="text-[10px] font-light tracking-widest text-karima-base/75 uppercase">
                                                    {locale === 'en'
                                                        ? 'Ends in'
                                                        : 'Berakhir'}
                                                </span>
                                                <CountdownTimer
                                                    targetDate={
                                                        activeVariant
                                                            .applied_auto_promo
                                                            .ends_at
                                                    }
                                                    locale={locale}
                                                    variant="compact"
                                                    tone="light"
                                                />
                                            </div>
                                        </div>

                                        {activeVariant.applied_auto_promo
                                            .usage_limit != null && (
                                            <div className="mt-2.5">
                                                <div className="flex justify-between text-[10px] font-light text-karima-base/80">
                                                    <span>
                                                        {locale === 'en'
                                                            ? `Claimed ${activeVariant.applied_auto_promo.usage_count ?? 0}/${activeVariant.applied_auto_promo.usage_limit}`
                                                            : `Terpakai ${activeVariant.applied_auto_promo.usage_count ?? 0}/${activeVariant.applied_auto_promo.usage_limit} kuota`}
                                                    </span>
                                                    <span className="font-medium text-karima-gold">
                                                        {locale === 'en'
                                                            ? `${Math.max(0, activeVariant.applied_auto_promo.usage_limit - (activeVariant.applied_auto_promo.usage_count ?? 0))} left`
                                                            : `Tersisa ${Math.max(0, activeVariant.applied_auto_promo.usage_limit - (activeVariant.applied_auto_promo.usage_count ?? 0))}`}
                                                    </span>
                                                </div>
                                                <div className="mt-1 h-1 w-full overflow-hidden bg-white/20">
                                                    <div
                                                        className="h-full bg-karima-gold"
                                                        style={{
                                                            width: `${Math.min(100, Math.max(8, Math.round(((activeVariant.applied_auto_promo.usage_count ?? 0) / Math.max(1, activeVariant.applied_auto_promo.usage_limit)) * 100)))}%`,
                                                        }}
                                                    />
                                                </div>
                                            </div>
                                        )}
                                    </div>
                                )}

                            {/* Active Promo / Copyable Voucher Callout */}
                            {(activeVariant?.applied_auto_promo ||
                                (product.available_promos &&
                                    product.available_promos.length > 0)) && (
                                <div className="space-y-2 border border-karima-brand/10 bg-karima-base/35 p-3">
                                    {activeVariant?.applied_auto_promo && (
                                        <div className="flex items-start gap-2 text-xs font-light text-karima-brand">
                                            <Tag
                                                className="mt-0.5 h-3.5 w-3.5 shrink-0 text-karima-sale"
                                                strokeWidth={1.5}
                                            />
                                            <div>
                                                <span className="font-normal">
                                                    {locale === 'en'
                                                        ? 'Auto Promo:'
                                                        : 'Promo Otomatis:'}
                                                </span>{' '}
                                                {
                                                    activeVariant
                                                        .applied_auto_promo.name
                                                }{' '}
                                                (
                                                {
                                                    activeVariant
                                                        .applied_auto_promo
                                                        .formatted_value
                                                }
                                                )
                                            </div>
                                        </div>
                                    )}

                                    {(product.available_promos ?? [])
                                        .filter(
                                            (promo) =>
                                                promo.id !==
                                                activeVariant
                                                    ?.applied_auto_promo?.id,
                                        )
                                        .map((promo) => (
                                            <div
                                                key={promo.id}
                                                className="flex items-center justify-between gap-2 border-t border-karima-brand/5 pt-2 text-xs font-light first:border-t-0 first:pt-0"
                                            >
                                                <div className="flex items-start gap-2 text-karima-ink/75">
                                                    <Tag
                                                        className="mt-0.5 h-3.5 w-3.5 shrink-0 text-karima-accent"
                                                        strokeWidth={1.5}
                                                    />
                                                    <div>
                                                        <span className="font-normal text-karima-brand">
                                                            {promo.name}
                                                        </span>{' '}
                                                        <span>
                                                            (
                                                            {
                                                                promo.formatted_value
                                                            }
                                                            )
                                                        </span>
                                                        {promo.min_order_amount >
                                                            0 && (
                                                            <span className="ml-1 text-[10px] text-karima-ink/50">
                                                                &bull; Min.{' '}
                                                                {formatIdr(
                                                                    promo.min_order_amount,
                                                                )}
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                                {promo.code && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            copyPromoCode(
                                                                promo.code!,
                                                            )
                                                        }
                                                        className="inline-flex shrink-0 items-center gap-1 border border-karima-brand/20 bg-white px-2.5 py-1 text-[10px] font-normal tracking-widest text-karima-brand uppercase transition hover:border-karima-brand hover:bg-karima-brand hover:text-white"
                                                    >
                                                        {copiedCode ===
                                                        promo.code ? (
                                                            <>
                                                                <Check className="h-3 w-3" />
                                                                {locale === 'en'
                                                                    ? 'Copied'
                                                                    : 'Tersalin'}
                                                            </>
                                                        ) : (
                                                            <>
                                                                <Copy className="h-3 w-3" />
                                                                {promo.code}
                                                            </>
                                                        )}
                                                    </button>
                                                )}
                                            </div>
                                        ))}
                                </div>
                            )}

                            {/* Hairline Karima Divider */}
                            <div className="h-[1px] w-full bg-karima-brand/5" />

                            {/* Multi-Dimensional Variant Selector (Karima Reference Styling) */}
                            <div className="space-y-7">
                                {hasMultiDimOptions ? (
                                    <div className="space-y-6">
                                        {sortedOptionGroups.map((group) => {
                                            const activeValue =
                                                group.values.find(
                                                    (v) =>
                                                        v.id ===
                                                        selectedOptions[
                                                            group.id
                                                        ],
                                                );
                                            const isSizeGroup =
                                                /size|ukuran/i.test(
                                                    `${group.code} ${group.name}`,
                                                );

                                            return (
                                                <div
                                                    key={group.id}
                                                    className="space-y-3"
                                                >
                                                    <div className="flex items-baseline justify-between gap-2">
                                                        <div className="flex items-center gap-2">
                                                            <h4 className="text-[10px] font-semibold tracking-[0.28em] text-karima-brand uppercase lg:text-xs">
                                                                {group.name}
                                                            </h4>
                                                            {activeValue && (
                                                                <span className="text-[10px] font-light tracking-[0.18em] text-karima-ink/50 uppercase lg:text-xs">
                                                                    &mdash;{' '}
                                                                    {
                                                                        activeValue.name
                                                                    }
                                                                </span>
                                                            )}
                                                        </div>

                                                        {isSizeGroup &&
                                                            hasSizeGuide && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        setSizeGuideOpen(
                                                                            true,
                                                                        )
                                                                    }
                                                                    className="inline-flex items-center gap-1.5 text-karima-brand/65 transition-colors hover:text-karima-brand"
                                                                >
                                                                    <Ruler
                                                                        className="h-3.5 w-3.5 lg:h-4 lg:w-4"
                                                                        strokeWidth={
                                                                            1.25
                                                                        }
                                                                    />
                                                                    <span className="text-[11px] font-light tracking-wide lg:text-xs">
                                                                        {locale ===
                                                                        'en'
                                                                            ? 'Size Guide'
                                                                            : 'Panduan Ukuran'}
                                                                    </span>
                                                                </button>
                                                            )}
                                                    </div>

                                                    {/* Mode 1: Karima Delicate Circular Color Swatch */}
                                                    {group.display_type ===
                                                        'color_swatch' && (
                                                        <div className="flex flex-wrap items-center gap-3 lg:gap-3.5">
                                                            {group.values.map(
                                                                (val) => {
                                                                    const isSelected =
                                                                        selectedOptions[
                                                                            group
                                                                                .id
                                                                        ] ===
                                                                        val.id;
                                                                    const available =
                                                                        isOptionCombinationAvailable(
                                                                            group.id,
                                                                            val.id,
                                                                        );
                                                                    const isLight =
                                                                        !val.swatch_image_url &&
                                                                        isVeryLightSwatch(
                                                                            val.color_hexes,
                                                                            val.color_hex,
                                                                        );

                                                                    return (
                                                                        <button
                                                                            key={
                                                                                val.id
                                                                            }
                                                                            type="button"
                                                                            title={
                                                                                val.name
                                                                            }
                                                                            aria-label={`${group.name}: ${val.name}`}
                                                                            onClick={() =>
                                                                                handleSelectOption(
                                                                                    group.id,
                                                                                    val.id,
                                                                                )
                                                                            }
                                                                            className={`relative flex h-8 w-8 items-center justify-center rounded-full transition-all duration-300 focus-visible:ring-1 focus-visible:ring-karima-brand focus-visible:ring-offset-2 focus-visible:outline-none lg:h-9 lg:w-9 ${
                                                                                isSelected
                                                                                    ? 'scale-110 ring-1 ring-karima-brand ring-offset-[3px]'
                                                                                    : 'hover:scale-105 hover:ring-1 hover:ring-karima-brand/25 hover:ring-offset-1'
                                                                            } ${!available ? 'opacity-40' : ''}`}
                                                                        >
                                                                            <span
                                                                                className={`h-full w-full overflow-hidden rounded-full border ${
                                                                                    isLight
                                                                                        ? 'border-stone-200'
                                                                                        : 'border-transparent'
                                                                                }`}
                                                                                style={{
                                                                                    background:
                                                                                        val.swatch_image_url
                                                                                            ? undefined
                                                                                            : buildSwatchBackground(
                                                                                                  val.color_hexes,
                                                                                                  val.color_hex,
                                                                                              ),
                                                                                }}
                                                                            >
                                                                                {val.swatch_image_url && (
                                                                                    <img
                                                                                        src={
                                                                                            val.swatch_image_url
                                                                                        }
                                                                                        alt={
                                                                                            val.name
                                                                                        }
                                                                                        className="h-full w-full object-cover"
                                                                                    />
                                                                                )}
                                                                            </span>
                                                                            {!available && (
                                                                                <span className="pointer-events-none absolute inset-0 flex items-center justify-center">
                                                                                    <span className="h-px w-full -rotate-45 bg-stone-400" />
                                                                                </span>
                                                                            )}
                                                                        </button>
                                                                    );
                                                                },
                                                            )}
                                                        </div>
                                                    )}

                                                    {/* Mode 2: Variant Photo Thumbnail */}
                                                    {group.display_type ===
                                                        'variant_image' && (
                                                        <div className="flex flex-wrap items-center gap-2.5 lg:gap-3">
                                                            {group.values.map(
                                                                (val) => {
                                                                    const isSelected =
                                                                        selectedOptions[
                                                                            group
                                                                                .id
                                                                        ] ===
                                                                        val.id;
                                                                    const available =
                                                                        isOptionCombinationAvailable(
                                                                            group.id,
                                                                            val.id,
                                                                        );

                                                                    return (
                                                                        <button
                                                                            key={
                                                                                val.id
                                                                            }
                                                                            type="button"
                                                                            title={
                                                                                val.name
                                                                            }
                                                                            aria-label={`${group.name}: ${val.name}`}
                                                                            aria-pressed={
                                                                                isSelected
                                                                            }
                                                                            onClick={() =>
                                                                                handleSelectOption(
                                                                                    group.id,
                                                                                    val.id,
                                                                                )
                                                                            }
                                                                            className={`group relative block overflow-hidden rounded-xs transition-all duration-300 focus-visible:ring-1 focus-visible:ring-karima-brand focus-visible:ring-offset-2 focus-visible:outline-none ${
                                                                                isSelected
                                                                                    ? 'ring-1 ring-karima-brand'
                                                                                    : ''
                                                                            } ${!available ? 'opacity-40' : ''}`}
                                                                        >
                                                                            <div className="relative aspect-[3/4] w-16 overflow-hidden rounded-xs bg-karima-base sm:w-[68px] lg:w-[78px] xl:w-[84px]">
                                                                                {val.variant_image_url ? (
                                                                                    <img
                                                                                        src={
                                                                                            val.variant_image_url
                                                                                        }
                                                                                        alt={
                                                                                            val.name
                                                                                        }
                                                                                        className="h-full w-full object-cover object-top transition-transform duration-300 group-hover:scale-105"
                                                                                    />
                                                                                ) : (
                                                                                    <span
                                                                                        className="block h-full w-full"
                                                                                        style={{
                                                                                            background:
                                                                                                buildSwatchBackground(
                                                                                                    val.color_hexes,
                                                                                                    val.color_hex,
                                                                                                ),
                                                                                        }}
                                                                                    />
                                                                                )}
                                                                                {!available && (
                                                                                    <span className="pointer-events-none absolute inset-0 flex items-center justify-center">
                                                                                        <span className="h-px w-full -rotate-45 bg-stone-400/80" />
                                                                                    </span>
                                                                                )}
                                                                            </div>
                                                                        </button>
                                                                    );
                                                                },
                                                            )}
                                                        </div>
                                                    )}

                                                    {/* Mode 3: Karima Delicate Sharp Pill Buttons */}
                                                    {group.display_type ===
                                                        'pill' && (
                                                        <div className="flex flex-wrap gap-2.5">
                                                            {group.values.map(
                                                                (val) => {
                                                                    const isSelected =
                                                                        selectedOptions[
                                                                            group
                                                                                .id
                                                                        ] ===
                                                                        val.id;
                                                                    const available =
                                                                        isOptionCombinationAvailable(
                                                                            group.id,
                                                                            val.id,
                                                                        );

                                                                    return (
                                                                        <button
                                                                            key={
                                                                                val.id
                                                                            }
                                                                            type="button"
                                                                            onClick={() =>
                                                                                handleSelectOption(
                                                                                    group.id,
                                                                                    val.id,
                                                                                )
                                                                            }
                                                                            className={`relative flex h-10 min-w-12 items-center justify-center overflow-hidden border px-3 text-[10px] font-light tracking-widest uppercase transition-colors lg:h-11 lg:min-w-14 lg:px-4 lg:text-xs ${
                                                                                isSelected
                                                                                    ? available
                                                                                        ? 'border-karima-brand bg-karima-brand text-white shadow-xs'
                                                                                        : 'border-karima-brand/40 bg-karima-brand/40 text-white'
                                                                                    : available
                                                                                      ? 'border-karima-brand/10 bg-transparent text-karima-ink hover:border-karima-brand/40'
                                                                                      : 'border-stone-200 bg-stone-100 text-stone-400'
                                                                            }`}
                                                                        >
                                                                            <span
                                                                                className={
                                                                                    !available
                                                                                        ? 'opacity-40'
                                                                                        : ''
                                                                                }
                                                                            >
                                                                                {
                                                                                    val.name
                                                                                }
                                                                            </span>
                                                                            {!available && (
                                                                                <span className="pointer-events-none absolute inset-0 flex items-center justify-center">
                                                                                    <span className="h-px w-full scale-x-110 -rotate-45 bg-stone-400/50" />
                                                                                </span>
                                                                            )}
                                                                        </button>
                                                                    );
                                                                },
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            );
                                        })}
                                    </div>
                                ) : (
                                    product.variants.length > 1 && (
                                        <div className="space-y-4">
                                            <div className="flex items-end justify-between">
                                                <label className="text-[10px] font-semibold tracking-[0.28em] text-karima-brand uppercase lg:text-xs">
                                                    {locale === 'en'
                                                        ? 'Select Option'
                                                        : 'Pilih Varian'}
                                                </label>
                                                {hasSizeGuide && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setSizeGuideOpen(
                                                                true,
                                                            )
                                                        }
                                                        className="inline-flex items-center gap-1.5 text-karima-brand/65 transition-colors hover:text-karima-brand"
                                                    >
                                                        <Ruler
                                                            className="h-3.5 w-3.5 lg:h-4 lg:w-4"
                                                            strokeWidth={1.25}
                                                        />
                                                        <span className="text-[11px] font-light tracking-wide lg:text-xs">
                                                            {locale === 'en'
                                                                ? 'Size Guide'
                                                                : 'Panduan Ukuran'}
                                                        </span>
                                                    </button>
                                                )}
                                            </div>
                                            <div className="grid grid-cols-2 gap-2.5 lg:gap-3">
                                                {product.variants.map((v) => (
                                                    <button
                                                        key={v.id}
                                                        type="button"
                                                        onClick={() =>
                                                            setSelectedVariantId(
                                                                v.id,
                                                            )
                                                        }
                                                        className={`relative overflow-hidden border py-3.5 text-[10px] font-light tracking-widest uppercase transition-all duration-300 lg:py-4 lg:text-xs ${
                                                            v.id ===
                                                            activeVariant?.id
                                                                ? v.in_stock
                                                                    ? 'border-karima-brand bg-karima-brand text-white'
                                                                    : 'cursor-not-allowed border-stone-300 bg-stone-200 text-stone-400'
                                                                : v.in_stock
                                                                  ? 'border-karima-brand/10 bg-transparent text-karima-ink hover:border-karima-brand/40'
                                                                  : 'cursor-not-allowed border-stone-200 bg-stone-100 text-stone-400'
                                                        }`}
                                                    >
                                                        <span
                                                            className={
                                                                !v.in_stock
                                                                    ? 'opacity-40'
                                                                    : ''
                                                            }
                                                        >
                                                            {v.name}
                                                        </span>
                                                        {!v.in_stock && (
                                                            <span className="pointer-events-none absolute inset-0 flex items-center justify-center">
                                                                <span className="h-px w-full scale-x-110 -rotate-45 bg-stone-400/50" />
                                                            </span>
                                                        )}
                                                    </button>
                                                ))}
                                            </div>
                                        </div>
                                    )
                                )}

                                {/* Karima Selected Variant Summary (Clean — without In-Stock indicator) */}
                                {activeVariant && (
                                    <div className="space-y-2 py-1 lg:space-y-2.5">
                                        <div className="flex items-center justify-between gap-2">
                                            <h4 className="text-[10px] font-semibold tracking-[0.28em] text-karima-brand/45 uppercase lg:text-[11px]">
                                                {locale === 'en'
                                                    ? 'Selected Variant'
                                                    : 'Varian Terpilih'}
                                            </h4>
                                            {activeVariant.sku && (
                                                <span className="text-[10px] font-light tracking-[0.2em] text-karima-ink/35 uppercase lg:text-[11px]">
                                                    {activeVariant.sku}
                                                </span>
                                            )}
                                        </div>

                                        <div className="flex flex-col gap-1">
                                            {!hasMultiDimOptions && (
                                                <p className="font-serif text-lg leading-tight text-karima-brand md:text-xl lg:text-2xl">
                                                    {activeVariant.name}
                                                </p>
                                            )}
                                            {hasMultiDimOptions && (
                                                <div className="flex flex-col gap-1.5">
                                                    {sortedOptionGroups.map(
                                                        (group) => {
                                                            const chosen =
                                                                group.values.find(
                                                                    (v) =>
                                                                        v.id ===
                                                                        selectedOptions[
                                                                            group
                                                                                .id
                                                                        ],
                                                                );
                                                            if (!chosen) {
                                                                return null;
                                                            }

                                                            return (
                                                                <div
                                                                    key={`sel-${group.id}`}
                                                                    className="flex items-center gap-2"
                                                                >
                                                                    <span className="text-[10px] font-light tracking-widest text-karima-ink/45 uppercase lg:text-xs">
                                                                        {
                                                                            group.name
                                                                        }
                                                                        :
                                                                    </span>
                                                                    <span className="text-xs font-light text-karima-brand/80 lg:text-sm">
                                                                        {
                                                                            chosen.name
                                                                        }
                                                                    </span>
                                                                </div>
                                                            );
                                                        },
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                )}

                                {/* Karima Material Composition */}
                                {product.material && (
                                    <div>
                                        <h4 className="text-[10px] font-normal tracking-[0.28em] text-karima-ink/45 uppercase lg:text-[11px]">
                                            {locale === 'en'
                                                ? 'Material Composition'
                                                : 'Komposisi Bahan'}
                                        </h4>
                                        <p className="mt-1 font-serif text-sm text-karima-brand/70 md:text-base lg:text-lg">
                                            {product.material}
                                        </p>
                                    </div>
                                )}

                                {/* Karima Signature Dual Action Row (Add-to-Cart -> Inline - 1 + Stepper + Checkout Now) */}
                                <div className="space-y-3">
                                    <div className="flex w-full items-stretch gap-2.5 lg:gap-3">
                                        {qtyInCart > 0 && activeCartItem ? (
                                            <div
                                                role="group"
                                                aria-label={
                                                    locale === 'en'
                                                        ? 'Cart quantity'
                                                        : 'Jumlah di keranjang'
                                                }
                                                className="flex w-[84px] shrink-0 items-center justify-between rounded-[3px] border border-karima-brand/25 bg-white lg:w-[100px]"
                                            >
                                                <button
                                                    type="button"
                                                    disabled={
                                                        submittingAction !==
                                                        null
                                                    }
                                                    onClick={() =>
                                                        updateCartQuantity(
                                                            qtyInCart - 1,
                                                        )
                                                    }
                                                    aria-label={
                                                        qtyInCart === 1
                                                            ? locale === 'en'
                                                                ? 'Remove from cart'
                                                                : 'Hapus dari keranjang'
                                                            : locale === 'en'
                                                              ? 'Decrease quantity'
                                                              : 'Kurangi jumlah'
                                                    }
                                                    title={
                                                        qtyInCart === 1
                                                            ? locale === 'en'
                                                                ? 'Remove from cart'
                                                                : 'Hapus dari keranjang'
                                                            : locale === 'en'
                                                              ? 'Decrease quantity'
                                                              : 'Kurangi jumlah'
                                                    }
                                                    className="flex h-full w-7 items-center justify-center text-karima-brand transition-colors hover:bg-karima-brand/10 disabled:cursor-not-allowed disabled:opacity-35 lg:w-9"
                                                >
                                                    <Minus
                                                        className="h-3 w-3 lg:h-3.5 lg:w-3.5"
                                                        strokeWidth={1.5}
                                                    />
                                                </button>
                                                <span
                                                    aria-live="polite"
                                                    className={`flex-1 text-center text-xs font-medium text-karima-brand tabular-nums transition-opacity lg:text-sm ${
                                                        submittingAction ===
                                                        'cart'
                                                            ? 'opacity-45'
                                                            : 'opacity-100'
                                                    }`}
                                                >
                                                    {qtyInCart}
                                                </span>
                                                <button
                                                    type="button"
                                                    disabled={!canIncrementCart}
                                                    onClick={() =>
                                                        updateCartQuantity(
                                                            qtyInCart + 1,
                                                        )
                                                    }
                                                    aria-label={
                                                        locale === 'en'
                                                            ? 'Increase quantity'
                                                            : 'Tambah jumlah'
                                                    }
                                                    title={
                                                        qtyInCart >=
                                                        maxAllowedQty
                                                            ? locale === 'en'
                                                                ? 'Maximum available stock reached'
                                                                : 'Batas stok maksimal tercapai'
                                                            : locale === 'en'
                                                              ? 'Increase quantity'
                                                              : 'Tambah jumlah'
                                                    }
                                                    className="flex h-full w-7 items-center justify-center text-karima-brand transition-colors hover:bg-karima-brand/10 disabled:cursor-not-allowed disabled:opacity-30 lg:w-9"
                                                >
                                                    <Plus
                                                        className="h-3 w-3 lg:h-3.5 lg:w-3.5"
                                                        strokeWidth={1.5}
                                                    />
                                                </button>
                                            </div>
                                        ) : (
                                            <button
                                                type="button"
                                                disabled={
                                                    !activeVariant?.in_stock ||
                                                    submittingAction !== null
                                                }
                                                onClick={() => addToCart(false)}
                                                aria-label={
                                                    locale === 'en'
                                                        ? 'Add to Cart'
                                                        : 'Tambah ke Keranjang'
                                                }
                                                title={
                                                    locale === 'en'
                                                        ? 'Add to Cart'
                                                        : 'Tambah ke Keranjang'
                                                }
                                                className={`flex w-14 shrink-0 items-center justify-center rounded-[3px] py-4 transition-all duration-500 sm:w-16 lg:w-20 lg:py-6 ${
                                                    !activeVariant?.in_stock
                                                        ? 'cursor-not-allowed border border-stone-200 bg-stone-200 text-stone-400'
                                                        : 'bg-karima-brand/10 text-karima-brand hover:bg-karima-brand hover:text-white'
                                                }`}
                                            >
                                                {submittingAction === 'cart' ? (
                                                    <span className="animate-pulse text-xs lg:text-sm">
                                                        ...
                                                    </span>
                                                ) : (
                                                    <ShoppingBag
                                                        className="h-4.5 w-4.5 lg:h-5 lg:w-5"
                                                        strokeWidth={1.5}
                                                    />
                                                )}
                                            </button>
                                        )}

                                        <button
                                            type="button"
                                            disabled={
                                                !activeVariant?.in_stock ||
                                                submittingAction !== null
                                            }
                                            onClick={() => addToCart(true)}
                                            className={`flex flex-1 items-center justify-center rounded-[3px] px-6 py-4 text-xs font-semibold tracking-[0.25em] uppercase transition-all duration-500 lg:py-6 lg:text-[13px] ${
                                                !activeVariant?.in_stock
                                                    ? 'cursor-not-allowed border border-stone-200 bg-stone-200 text-stone-400'
                                                    : 'bg-karima-brand text-white hover:bg-black'
                                            }`}
                                        >
                                            {submittingAction === 'checkout' ? (
                                                <span className="animate-pulse">
                                                    {locale === 'en'
                                                        ? 'Processing...'
                                                        : 'Memproses...'}
                                                </span>
                                            ) : activeVariant?.in_stock ? (
                                                locale === 'en' ? (
                                                    'Checkout Now'
                                                ) : (
                                                    'Checkout Sekarang'
                                                )
                                            ) : locale === 'en' ? (
                                                'Sold Out'
                                            ) : (
                                                'Stok Habis'
                                            )}
                                        </button>
                                    </div>

                                    {whatsappConsultUrl && (
                                        <a
                                            href={whatsappConsultUrl}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="inline-flex items-center gap-2 text-[11px] font-light tracking-wide text-karima-ink/60 transition-colors hover:text-karima-brand lg:text-xs"
                                        >
                                            <MessageCircle
                                                className="h-3.5 w-3.5 lg:h-4 lg:w-4"
                                                strokeWidth={1.5}
                                            />
                                            <span className="underline decoration-karima-brand/20 underline-offset-4">
                                                {locale === 'en'
                                                    ? 'Consult sizing or colour via WhatsApp'
                                                    : 'Konsultasi ukuran atau warna via WhatsApp'}
                                            </span>
                                        </a>
                                    )}
                                </div>
                            </div>

                            {/* Collapsible Editorial Accordions (Karima Minimal Style) */}
                            <div className="pt-4">
                                {product.description && (
                                    <EditorialAccordion
                                        title={
                                            locale === 'en'
                                                ? 'Description'
                                                : 'Deskripsi'
                                        }
                                        defaultOpen
                                    >
                                        <div
                                            className="prose prose-sm max-w-none text-[13px] leading-relaxed font-light text-karima-ink/65 lg:text-sm [&_b]:font-normal [&_h1]:font-normal [&_h2]:font-normal [&_h3]:font-normal [&_strong]:font-normal"
                                            dangerouslySetInnerHTML={{
                                                __html: product.description,
                                            }}
                                        />
                                    </EditorialAccordion>
                                )}

                                <EditorialAccordion
                                    title={
                                        locale === 'en'
                                            ? 'Shipping & Garment Care'
                                            : 'Pengiriman & Perawatan'
                                    }
                                >
                                    <ul className="list-disc space-y-1.5 pl-4 text-xs leading-relaxed font-light text-karima-ink/65 lg:text-[13px]">
                                        <li>
                                            {locale === 'en'
                                                ? 'Orders verified before 14:00 WIB are dispatched the same working day.'
                                                : 'Pesanan terverifikasi sebelum pukul 14.00 WIB dikirim pada hari kerja yang sama.'}
                                        </li>
                                        <li>
                                            {locale === 'en'
                                                ? 'Hand wash gently with mild detergent and iron on low heat to preserve fabric drape.'
                                                : 'Cuci lembut dengan tangan menggunakan detergen halus dan setrika suhu rendah agar tekstur kain tetap terjaga.'}
                                        </li>
                                    </ul>
                                </EditorialAccordion>

                                <EditorialAccordion
                                    title={
                                        locale === 'en'
                                            ? 'Size Guide & Returns'
                                            : 'Panduan Ukuran & Pengembalian'
                                    }
                                >
                                    <div className="space-y-2 text-xs font-light text-karima-ink/65 lg:text-[13px]">
                                        <p>
                                            {locale === 'en'
                                                ? 'Need help picking the right size? View our fit chart or check our return policy.'
                                                : 'Butuh bantuan memilih ukuran? Lihat tabel ukuran kami atau kebijakan pengembalian.'}
                                        </p>
                                        <div className="flex flex-wrap gap-4 pt-1 font-normal text-karima-brand">
                                            {hasSizeGuide && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setSizeGuideOpen(true)
                                                    }
                                                    className="underline decoration-karima-brand/30 underline-offset-4 hover:text-karima-gold"
                                                >
                                                    {locale === 'en'
                                                        ? 'Open Size Chart'
                                                        : 'Buka Tabel Ukuran'}
                                                </button>
                                            )}
                                            <Link
                                                href={`/${locale}/returns`}
                                                className="underline decoration-karima-brand/30 underline-offset-4 hover:text-karima-gold"
                                            >
                                                {locale === 'en'
                                                    ? 'Return Policy'
                                                    : 'Kebijakan Pengembalian'}
                                            </Link>
                                        </div>
                                    </div>
                                </EditorialAccordion>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Related Products Carousel (Complete The Look / You Might Also Like) */}
                <RelatedProducts products={relatedProducts} locale={locale} />

                {/* Ratings & Customer Reviews + Submission Form */}
                <ProductReviews
                    productId={product.id}
                    productName={product.name}
                    reviews={product.reviews}
                    reviewSummary={product.review_summary}
                    reviewContext={product.review_context}
                    locale={locale}
                />
            </div>

            {/* Sticky Mobile Bottom Conversion Bar */}
            {activeVariant && (
                <div className="fixed right-0 bottom-0 left-0 z-30 border-t border-karima-brand/15 bg-white/95 px-4 py-3 shadow-[0_-6px_20px_rgba(0,0,0,0.06)] backdrop-blur lg:hidden">
                    <div className="flex items-center justify-between gap-3">
                        <div className="min-w-0">
                            <p className="truncate text-[11px] text-karima-ink/65">
                                {activeVariant.name}
                            </p>
                            <p className="text-sm font-bold text-karima-brand">
                                {formatIdr(activeVariant.price)}
                            </p>
                        </div>
                        <div className="flex shrink-0 items-center gap-2">
                            {qtyInCart > 0 && activeCartItem ? (
                                <div
                                    role="group"
                                    aria-label={
                                        locale === 'en'
                                            ? 'Cart quantity'
                                            : 'Jumlah di keranjang'
                                    }
                                    className="flex h-10 w-20 items-center justify-between border border-karima-brand/25 bg-white"
                                >
                                    <button
                                        type="button"
                                        disabled={submittingAction !== null}
                                        onClick={() =>
                                            updateCartQuantity(qtyInCart - 1)
                                        }
                                        aria-label={
                                            qtyInCart === 1
                                                ? locale === 'en'
                                                    ? 'Remove from cart'
                                                    : 'Hapus dari keranjang'
                                                : locale === 'en'
                                                  ? 'Decrease quantity'
                                                  : 'Kurangi jumlah'
                                        }
                                        className="flex h-full w-6 items-center justify-center text-karima-brand disabled:opacity-35"
                                    >
                                        <Minus className="h-3 w-3" />
                                    </button>
                                    <span className="flex-1 text-center text-xs font-medium text-karima-brand tabular-nums">
                                        {qtyInCart}
                                    </span>
                                    <button
                                        type="button"
                                        disabled={!canIncrementCart}
                                        onClick={() =>
                                            updateCartQuantity(qtyInCart + 1)
                                        }
                                        aria-label={
                                            locale === 'en'
                                                ? 'Increase quantity'
                                                : 'Tambah jumlah'
                                        }
                                        className="flex h-full w-6 items-center justify-center text-karima-brand disabled:opacity-30"
                                    >
                                        <Plus className="h-3 w-3" />
                                    </button>
                                </div>
                            ) : (
                                <button
                                    type="button"
                                    disabled={
                                        !activeVariant.in_stock ||
                                        submittingAction !== null
                                    }
                                    onClick={() => addToCart(false)}
                                    aria-label={
                                        locale === 'en'
                                            ? 'Add to Cart'
                                            : 'Tambah Keranjang'
                                    }
                                    className="flex h-10 w-12 items-center justify-center border border-karima-brand/25 text-karima-brand disabled:opacity-40"
                                >
                                    <ShoppingBag
                                        className="h-4 w-4"
                                        strokeWidth={1.5}
                                    />
                                </button>
                            )}
                            <button
                                type="button"
                                disabled={
                                    !activeVariant.in_stock ||
                                    submittingAction !== null
                                }
                                onClick={() => addToCart(true)}
                                className="h-10 bg-karima-brand px-4 text-[10px] font-semibold tracking-[0.2em] text-white uppercase disabled:bg-stone-300"
                            >
                                {activeVariant.in_stock
                                    ? locale === 'en'
                                        ? 'Buy Now'
                                        : 'Beli Sekarang'
                                    : locale === 'en'
                                      ? 'Sold Out'
                                      : 'Habis'}
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* Quick Size Guide Modal */}
            <SizeGuideModal
                open={sizeGuideOpen}
                onClose={() => setSizeGuideOpen(false)}
                sizeGuide={product.size_guide ?? null}
                contentHtml={product.size_guide_html}
                locale={locale}
            />
        </>
    );
}
