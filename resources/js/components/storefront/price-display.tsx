import { formatIdr } from '@/layouts/storefront-layout';

export interface AppliedAutoPromoItem {
    id: number;
    name: string;
    formatted_value: string;
    min_order_amount: number;
    ends_at: string | null;
    is_flash_sale?: boolean;
    flash_sale_badge?: string | null;
    usage_count?: number;
    usage_limit?: number | null;
}

export interface AvailablePromoItem {
    id: number;
    name: string;
    description: string | null;
    code: string | null;
    is_automatic: boolean;
    type: string;
    formatted_value: string;
    min_order_amount: number;
    ends_at: string | null;
}

export interface ProductCardItem {
    id: number;
    slug: string;
    name: string;
    category?: string | null;
    price: number;
    base_price?: number;
    compare_at_price?: number | null;
    original_price?: number | null;
    has_discount?: boolean;
    discount_percent?: number | null;
    promo_label?: string | null;
    promo_badge?: string | null;
    is_flash_sale?: boolean;
    flash_sale_badge?: string | null;
    flash_sale_ends_at?: string | null;
    flash_sale_usage_count?: number | null;
    flash_sale_usage_limit?: number | null;
    in_stock: boolean;
    image_url: string | null;
    secondary_image_url?: string | null;
    colors?: string[];
    default_variant_id?: number | null;
}

interface PriceDisplayProps {
    price: number;
    originalPrice?: number | null;
    discountPercent?: number | null;
    size?: 'sm' | 'md' | 'lg';
    align?: 'left' | 'center';
    locale?: string;
    showSavings?: boolean;
    className?: string;
}

export function PriceDisplay({
    price,
    originalPrice = null,
    discountPercent = null,
    size = 'sm',
    align = 'left',
    locale = 'id',
    showSavings = false,
    className = '',
}: PriceDisplayProps) {
    const hasDiscount = originalPrice !== null && originalPrice > price;
    const computedPercent = hasDiscount
        ? (discountPercent ??
          Math.max(
              1,
              Math.round(((originalPrice - price) / originalPrice) * 100),
          ))
        : null;
    const savingsAmount = hasDiscount ? originalPrice - price : 0;

    const currentPriceClass =
        size === 'lg'
            ? 'text-2xl font-semibold'
            : size === 'md'
              ? 'text-base font-semibold'
              : 'text-xs sm:text-sm font-semibold';

    const originalPriceClass =
        size === 'lg' ? 'text-base' : size === 'md' ? 'text-xs' : 'text-xs';

    const badgeClass =
        size === 'lg' ? 'px-2 py-0.5 text-xs' : 'px-1.5 py-0.5 text-[10px]';

    return (
        <div className={className}>
            <div
                className={`flex flex-wrap items-baseline gap-x-2 gap-y-1 ${
                    align === 'center' ? 'justify-center' : 'justify-start'
                }`}
            >
                <span
                    className={`${currentPriceClass} ${
                        hasDiscount ? 'text-karima-sale' : 'text-karima-ink/90'
                    }`}
                >
                    {formatIdr(price)}
                </span>

                {hasDiscount && (
                    <>
                        <span
                            className={`${originalPriceClass} text-karima-ink/45 line-through`}
                        >
                            {formatIdr(originalPrice)}
                        </span>
                        {computedPercent !== null && (
                            <span
                                className={`inline-flex items-center bg-rose-50 font-semibold text-karima-sale ring-1 ring-rose-200/80 ${badgeClass}`}
                            >
                                -{computedPercent}%
                            </span>
                        )}
                    </>
                )}
            </div>

            {showSavings && hasDiscount && savingsAmount > 0 && (
                <p className="mt-1 text-xs font-medium text-emerald-700">
                    {locale === 'en' ? 'You save' : 'Hemat'}{' '}
                    {formatIdr(savingsAmount)}
                </p>
            )}
        </div>
    );
}
