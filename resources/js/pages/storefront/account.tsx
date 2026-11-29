import { Head, Link, usePage } from '@inertiajs/react';
import { Tag } from 'lucide-react';
import { PriceDisplay } from '@/components/storefront/price-display';
import {
    formatIdr,
    type StorefrontSharedProps,
} from '@/layouts/storefront-layout';

interface AccountProps {
    tab: 'profile' | 'history' | 'wishlist';
    orders: Array<{
        code: string;
        state: string;
        state_label: string;
        shipping_tracking_number?: string | null;
        grand_total: number;
        placed_at: string;
        payment_expires_at?: string | null;
        is_payment_expired?: boolean;
    }>;
    wishlist: Array<{
        id: number;
        product_slug: string;
        product_name: string;
        variant_name: string;
        price: number;
        original_price?: number | null;
        has_discount?: boolean;
        discount_percent?: number | null;
        promo_label?: string | null;
        image_url: string | null;
    }>;
}

export default function AccountPage({ tab, orders, wishlist }: AccountProps) {
    const { locale, auth } = usePage<StorefrontSharedProps>().props;

    return (
        <>
            <Head title={locale === 'en' ? 'My Account' : 'Akun Saya'} />
            <div className="mx-auto max-w-7xl px-4 py-12 lg:px-8">
                <h1 className="font-serif text-3xl text-karima-brand">
                    {locale === 'en' ? 'My Account' : 'Akun Saya'}
                </h1>

                <div className="mt-6 flex gap-4 border-b border-karima-base pb-3 text-sm">
                    <Link
                        href={`/${locale}/account`}
                        className={
                            tab === 'profile'
                                ? 'font-semibold text-karima-brand'
                                : 'text-karima-ink/60'
                        }
                    >
                        {locale === 'en' ? 'Profile' : 'Profil'}
                    </Link>
                    <Link
                        href={`/${locale}/account/history`}
                        className={
                            tab === 'history'
                                ? 'font-semibold text-karima-brand'
                                : 'text-karima-ink/60'
                        }
                    >
                        {locale === 'en' ? 'Order History' : 'Riwayat Pesanan'}
                    </Link>
                    <Link
                        href={`/${locale}/account/wishlist`}
                        className={
                            tab === 'wishlist'
                                ? 'font-semibold text-karima-brand'
                                : 'text-karima-ink/60'
                        }
                    >
                        Wishlist
                    </Link>
                </div>

                {tab === 'profile' && auth.user && (
                    <div className="mt-6 rounded-lg border border-karima-base p-6 text-sm">
                        <p>
                            <strong>Nama:</strong> {auth.user.name}
                        </p>
                        <p className="mt-2">
                            <strong>Email:</strong> {auth.user.email}
                        </p>
                    </div>
                )}

                {tab === 'history' && (
                    <div className="mt-6 space-y-3">
                        {orders.map((order) => (
                            <Link
                                key={order.code}
                                href={`/${locale}/checkout/confirmation/${order.code}`}
                                className="flex items-center justify-between rounded-lg border border-karima-base p-4 hover:border-karima-brand"
                            >
                                <div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="font-semibold text-karima-brand">
                                            #{order.code}
                                        </p>
                                        <span className="rounded-full bg-karima-base px-2.5 py-0.5 text-[11px] font-semibold text-karima-brand">
                                            {order.state_label}
                                        </span>
                                    </div>
                                    <p className="mt-0.5 text-xs text-karima-ink/60">
                                        {order.placed_at}
                                        {order.shipping_tracking_number
                                            ? ` • Resi: ${order.shipping_tracking_number}`
                                            : ''}
                                    </p>
                                    {order.state === 'awaiting_payment' &&
                                        order.payment_expires_at && (
                                            <p
                                                className={`mt-1 text-[11px] font-medium ${
                                                    order.is_payment_expired
                                                        ? 'text-red-700'
                                                        : 'text-amber-700'
                                                }`}
                                            >
                                                {order.is_payment_expired
                                                    ? locale === 'en'
                                                        ? `Payment expired (${order.payment_expires_at})`
                                                        : `Melewati batas bayar (${order.payment_expires_at})`
                                                    : locale === 'en'
                                                      ? `Pay before ${order.payment_expires_at}`
                                                      : `Bayar sebelum ${order.payment_expires_at}`}
                                            </p>
                                        )}
                                </div>
                                <span className="font-semibold">
                                    {formatIdr(order.grand_total)}
                                </span>
                            </Link>
                        ))}
                    </div>
                )}

                {tab === 'wishlist' && (
                    <div className="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {wishlist.map((item) => (
                            <Link
                                key={item.id}
                                href={`/${locale}/products/${item.product_slug}`}
                                className="rounded-lg border border-karima-base p-4"
                            >
                                <p className="font-medium">
                                    {item.product_name}
                                </p>
                                <p className="text-xs text-karima-ink/60">
                                    {item.variant_name}
                                </p>
                                <PriceDisplay
                                    price={item.price}
                                    originalPrice={item.original_price}
                                    discountPercent={item.discount_percent}
                                    size="sm"
                                    locale={locale}
                                    className="mt-2"
                                />
                                {item.promo_label && (
                                    <p className="mt-1 inline-flex items-center gap-1 text-[11px] font-medium text-karima-accent">
                                        <Tag className="h-3 w-3 shrink-0" />
                                        <span>{item.promo_label}</span>
                                    </p>
                                )}
                            </Link>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}
