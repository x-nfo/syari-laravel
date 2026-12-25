import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Tag, Trash2, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { PriceDisplay } from '@/components/storefront/price-display';
import { QuantityInput } from '@/components/storefront/quantity-input';
import { useCartQuantitySync } from '@/hooks/use-cart-quantity-sync';
import {
    formatIdr,
    formatTaxRate,
    type StorefrontSharedProps,
} from '@/layouts/storefront-layout';

interface AppliedPromotionData {
    id?: number;
    name: string;
    code: string | null;
    bucket?: string;
    is_automatic: boolean;
    type: string;
    discount_value: number;
    discount_amount?: number;
    summary: string;
}

interface CartProps {
    cart: {
        id: number;
        coupon_code: string | null;
        coupon_codes?: string[];
        items: Array<{
            id: number;
            quantity: number;
            max_quantity: number;
            sku: string;
            product_slug: string;
            product_name: string;
            variant_name: string;
            unit_price: number;
            compare_at_price?: number | null;
            line_total: number;
            item_discount?: number;
            final_line_total?: number;
            image_url: string | null;
        }>;
    };
    summary: {
        subtotal: number;
        product_discount?: number;
        order_discount?: number;
        discount_total: number;
        shipping_discount: number;
        shipping_total: number;
        tax_enabled?: boolean;
        tax_name?: string;
        tax_rate?: number;
        tax_inclusive?: boolean;
        tax_on_shipping?: boolean;
        taxable_amount?: number;
        tax_total?: number;
        grand_total: number;
        total_weight: number;
        item_count: number;
        applied_promotion: AppliedPromotionData | null;
        applied_promotions?: AppliedPromotionData[];
    };
}

export default function CartPage({ cart, summary }: CartProps) {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const couponForm = useForm({ coupon_code: '' });
    const {
        updateItemQuantity,
        removeItem,
        getDisplayQuantity,
        pendingItems,
        itemErrors,
    } = useCartQuantitySync();

    const activeCouponCodes: string[] =
        cart.coupon_codes && cart.coupon_codes.length > 0
            ? cart.coupon_codes
            : cart.coupon_code
              ? [cart.coupon_code]
              : [];

    function applyCoupon(e: FormEvent) {
        e.preventDefault();
        couponForm.post('/api/cart/coupon', {
            preserveScroll: true,
            onSuccess: () => couponForm.setData('coupon_code', ''),
        });
    }

    function removeCoupon(code?: string) {
        router.delete('/api/cart/coupon', {
            data: code ? { coupon_code: code } : {},
            preserveScroll: true,
            onSuccess: () => couponForm.setData('coupon_code', ''),
        });
    }

    const appliedList: AppliedPromotionData[] =
        summary.applied_promotions && summary.applied_promotions.length > 0
            ? summary.applied_promotions
            : summary.applied_promotion
              ? [summary.applied_promotion]
              : [];
    const nonShippingDiscount = Math.max(
        0,
        summary.discount_total - summary.shipping_discount,
    );

    return (
        <>
            <Head
                title={locale === 'en' ? 'Shopping Cart' : 'Keranjang Belanja'}
            />
            <div className="mx-auto max-w-7xl px-4 py-12 lg:px-8">
                <h1 className="font-serif text-3xl text-karima-brand">
                    {locale === 'en' ? 'Shopping Cart' : 'Keranjang Belanja'}
                </h1>

                {cart.items.length === 0 ? (
                    <div className="mt-10 rounded-lg border border-karima-base bg-karima-base/20 p-12 text-center">
                        <p className="text-sm text-karima-ink/70">
                            {locale === 'en'
                                ? 'Your cart is currently empty.'
                                : 'Keranjang belanja Anda masih kosong.'}
                        </p>
                        <Link
                            href={`/${locale}/collections/all`}
                            className="mt-5 inline-block rounded bg-karima-brand px-6 py-3 text-xs font-semibold tracking-widest text-[#edd3db] uppercase"
                        >
                            {locale === 'en'
                                ? 'Start Shopping'
                                : 'Mulai Belanja'}
                        </Link>
                    </div>
                ) : (
                    <div className="mt-8 grid gap-10 lg:grid-cols-3">
                        <div className="space-y-4 lg:col-span-2">
                            {cart.items.map((item) => {
                                const maxQty = Math.max(
                                    1,
                                    item.max_quantity ?? 99,
                                );
                                const displayQty = getDisplayQuantity(
                                    item.id,
                                    item.quantity,
                                );
                                const isBusy = Boolean(pendingItems[item.id]);
                                const itemError = itemErrors[item.id];

                                return (
                                    <div
                                        key={item.id}
                                        className="flex items-center justify-between gap-4 rounded-lg border border-karima-base p-4"
                                    >
                                        <div className="flex items-center gap-4">
                                            <div className="h-20 w-16 overflow-hidden rounded bg-karima-base">
                                                {item.image_url && (
                                                    <img
                                                        src={item.image_url}
                                                        alt={item.product_name}
                                                        className="h-full w-full object-cover"
                                                    />
                                                )}
                                            </div>
                                            <div>
                                                <Link
                                                    href={`/${locale}/products/${item.product_slug}`}
                                                    className="font-medium hover:text-karima-brand"
                                                >
                                                    {item.product_name}
                                                </Link>
                                                <p className="text-xs text-karima-ink/60">
                                                    {item.variant_name} &bull;{' '}
                                                    {item.sku}
                                                </p>
                                                <PriceDisplay
                                                    price={item.unit_price}
                                                    originalPrice={
                                                        item.compare_at_price
                                                    }
                                                    size="sm"
                                                    locale={locale}
                                                    className="mt-1"
                                                />
                                                {(item.item_discount ?? 0) >
                                                    0 && (
                                                    <div className="mt-1 flex flex-wrap items-center gap-2 text-xs">
                                                        <span className="font-semibold text-rose-700">
                                                            {formatIdr(
                                                                item.final_line_total ??
                                                                    Math.max(
                                                                        0,
                                                                        item.line_total -
                                                                            (item.item_discount ??
                                                                                0),
                                                                    ),
                                                            )}
                                                        </span>
                                                        <span className="text-karima-ink/45 line-through">
                                                            {formatIdr(
                                                                item.line_total,
                                                            )}
                                                        </span>
                                                        <span className="rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700">
                                                            -
                                                            {formatIdr(
                                                                item.item_discount ??
                                                                    0,
                                                            )}
                                                        </span>
                                                    </div>
                                                )}
                                            </div>
                                        </div>

                                        <div className="flex flex-col items-end gap-1">
                                            <div className="flex items-center gap-3">
                                                <QuantityInput
                                                    value={displayQty}
                                                    min={1}
                                                    max={maxQty}
                                                    busy={isBusy}
                                                    locale={locale}
                                                    size="md"
                                                    ariaLabel={
                                                        locale === 'en'
                                                            ? `Quantity for ${item.product_name}`
                                                            : `Jumlah untuk ${item.product_name}`
                                                    }
                                                    onChange={(
                                                        nextQty,
                                                        { source },
                                                    ) =>
                                                        updateItemQuantity(
                                                            item.id,
                                                            nextQty,
                                                            {
                                                                mode:
                                                                    source ===
                                                                    'step'
                                                                        ? 'debounce'
                                                                        : 'immediate',
                                                                maxQuantity:
                                                                    maxQty,
                                                            },
                                                        )
                                                    }
                                                />
                                                <button
                                                    type="button"
                                                    disabled={isBusy}
                                                    onClick={() =>
                                                        removeItem(item.id)
                                                    }
                                                    aria-label="Remove"
                                                    className="ml-2 text-red-600 hover:text-red-800 disabled:opacity-40"
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </button>
                                            </div>
                                            {itemError && (
                                                <p className="text-xs text-red-600">
                                                    {itemError}
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>

                        <div className="rounded-lg border border-karima-base bg-karima-base/30 p-6">
                            <h2 className="font-serif text-xl text-karima-brand">
                                {locale === 'en'
                                    ? 'Order Summary'
                                    : 'Ringkasan Pesanan'}
                            </h2>

                            <form
                                onSubmit={applyCoupon}
                                className="mt-4 flex gap-2"
                            >
                                <input
                                    type="text"
                                    value={couponForm.data.coupon_code}
                                    onChange={(e) =>
                                        couponForm.setData(
                                            'coupon_code',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    placeholder={
                                        locale === 'en'
                                            ? 'Coupon code'
                                            : 'Kode kupon'
                                    }
                                    className="w-full rounded-none border border-karima-brand/25 bg-transparent px-3 py-2 text-sm text-karima-ink uppercase placeholder:text-karima-ink/60 focus:border-karima-brand focus:outline-none"
                                />
                                <button
                                    type="submit"
                                    disabled={couponForm.processing}
                                    className="rounded border border-karima-brand px-4 py-2 text-xs font-semibold text-karima-brand uppercase hover:bg-karima-brand hover:text-[#edd3db] disabled:opacity-50"
                                >
                                    {locale === 'en' ? 'Apply' : 'Pakai'}
                                </button>
                            </form>

                            {(activeCouponCodes.length > 0 ||
                                appliedList.length > 0) && (
                                <div className="mt-3 space-y-2">
                                    {appliedList.map((promo, index) => (
                                        <div
                                            key={promo.id ?? index}
                                            className="flex items-center justify-between gap-2 rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-900"
                                        >
                                            <div className="flex items-center gap-2">
                                                <Tag className="h-3.5 w-3.5 shrink-0" />
                                                <div>
                                                    <span className="font-semibold">
                                                        {promo.is_automatic
                                                            ? locale === 'en'
                                                                ? 'Auto Promo:'
                                                                : 'Promo Otomatis:'
                                                            : promo.code ||
                                                              cart.coupon_code}
                                                    </span>{' '}
                                                    <span>
                                                        &mdash; {promo.name} (
                                                        {promo.summary})
                                                    </span>
                                                    {(promo.discount_amount ??
                                                        0) > 0 && (
                                                        <span className="ml-1 font-semibold text-emerald-700">
                                                            -
                                                            {formatIdr(
                                                                promo.discount_amount ??
                                                                    0,
                                                            )}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                            {!promo.is_automatic &&
                                                promo.code && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            removeCoupon(
                                                                promo.code ??
                                                                    undefined,
                                                            )
                                                        }
                                                        aria-label={
                                                            locale === 'en'
                                                                ? `Remove coupon ${promo.code}`
                                                                : `Hapus kupon ${promo.code}`
                                                        }
                                                        className="inline-flex shrink-0 items-center gap-1 rounded px-1.5 py-0.5 text-emerald-800 hover:bg-emerald-100"
                                                    >
                                                        <X className="h-3.5 w-3.5" />
                                                        <span>
                                                            {locale === 'en'
                                                                ? 'Remove'
                                                                : 'Hapus'}
                                                        </span>
                                                    </button>
                                                )}
                                        </div>
                                    ))}

                                    {activeCouponCodes
                                        .filter(
                                            (code) =>
                                                !appliedList.some(
                                                    (p) =>
                                                        !p.is_automatic &&
                                                        p.code?.toUpperCase() ===
                                                            code.toUpperCase(),
                                                ),
                                        )
                                        .map((code) => (
                                            <div
                                                key={code}
                                                className="flex items-center justify-between gap-2 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900"
                                            >
                                                <span>
                                                    {locale === 'en'
                                                        ? `Coupon ${code} is not currently eligible for this cart.`
                                                        : `Kupon ${code} belum memenuhi syarat keranjang saat ini.`}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        removeCoupon(code)
                                                    }
                                                    className="inline-flex shrink-0 items-center gap-1 font-semibold hover:underline"
                                                >
                                                    <X className="h-3.5 w-3.5" />
                                                    {locale === 'en'
                                                        ? 'Remove'
                                                        : 'Hapus'}
                                                </button>
                                            </div>
                                        ))}
                                </div>
                            )}

                            <dl className="mt-6 space-y-2 text-sm">
                                <div className="flex justify-between">
                                    <dt>Subtotal</dt>
                                    <dd>{formatIdr(summary.subtotal)}</dd>
                                </div>
                                {nonShippingDiscount > 0 && (
                                    <div className="flex justify-between text-emerald-700">
                                        <dt>
                                            {locale === 'en'
                                                ? 'Promo Discount'
                                                : 'Diskon Promo'}
                                        </dt>
                                        <dd>
                                            -{formatIdr(nonShippingDiscount)}
                                        </dd>
                                    </div>
                                )}
                                {summary.shipping_discount > 0 && (
                                    <div className="flex justify-between text-emerald-700">
                                        <dt>
                                            {locale === 'en'
                                                ? 'Shipping Discount'
                                                : 'Potongan Ongkir'}
                                        </dt>
                                        <dd>
                                            -
                                            {formatIdr(
                                                summary.shipping_discount,
                                            )}
                                        </dd>
                                    </div>
                                )}
                                {summary.tax_enabled &&
                                    !summary.tax_inclusive &&
                                    (summary.tax_total ?? 0) > 0 && (
                                        <div className="flex justify-between">
                                            <dt>
                                                {summary.tax_name ?? 'PPN'} (
                                                {formatTaxRate(
                                                    summary.tax_rate ?? 0,
                                                )}
                                                %)
                                            </dt>
                                            <dd>
                                                {formatIdr(
                                                    summary.tax_total ?? 0,
                                                )}
                                            </dd>
                                        </div>
                                    )}
                                <div className="flex justify-between text-xs text-karima-ink/60">
                                    <dt>
                                        {locale === 'en'
                                            ? 'Est. Weight'
                                            : 'Estimasi Berat'}
                                    </dt>
                                    <dd>{summary.total_weight}g</dd>
                                </div>
                                <div className="flex items-baseline justify-between border-t border-karima-accent/20 pt-3 text-base font-bold text-karima-brand">
                                    <dt>Total</dt>
                                    <dd className="flex items-baseline gap-2">
                                        {summary.discount_total > 0 && (
                                            <span className="text-xs font-normal text-karima-ink/45 line-through">
                                                {formatIdr(
                                                    summary.subtotal +
                                                        summary.shipping_total +
                                                        (summary.tax_enabled &&
                                                        !summary.tax_inclusive
                                                            ? (summary.tax_total ??
                                                              0)
                                                            : 0),
                                                )}
                                            </span>
                                        )}
                                        <span>
                                            {formatIdr(summary.grand_total)}
                                        </span>
                                    </dd>
                                </div>
                                {summary.tax_enabled &&
                                    summary.tax_inclusive &&
                                    (summary.tax_total ?? 0) > 0 && (
                                        <p className="text-right text-[11px] text-karima-ink/65">
                                            {locale === 'en'
                                                ? `Includes ${summary.tax_name ?? 'PPN'} ${formatTaxRate(summary.tax_rate ?? 0)}%: ${formatIdr(summary.tax_total ?? 0)}`
                                                : `Termasuk ${summary.tax_name ?? 'PPN'} ${formatTaxRate(summary.tax_rate ?? 0)}%: ${formatIdr(summary.tax_total ?? 0)}`}
                                        </p>
                                    )}
                            </dl>

                            <Link
                                href={`/${locale}/checkout`}
                                className="mt-6 block w-full rounded bg-karima-brand px-6 py-3 text-center text-xs font-semibold tracking-widest text-[#edd3db] uppercase hover:bg-karima-accent"
                            >
                                {locale === 'en'
                                    ? 'Proceed to Checkout'
                                    : 'Lanjut ke Checkout'}
                            </Link>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}
