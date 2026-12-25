import { Head, Link, router, usePage } from '@inertiajs/react';
import { Heart, Power, ShoppingBag, Tag, UserCircle } from 'lucide-react';
import { useState } from 'react';
import {
    AccountProfile,
    type AccountAddress,
} from '@/components/storefront/account-profile';
import { KarimaButton } from '@/components/storefront/karima-button';
import { PriceDisplay } from '@/components/storefront/price-display';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
    addresses?: AccountAddress[];
}

export default function AccountPage({
    tab,
    orders,
    wishlist,
    addresses = [],
}: AccountProps) {
    const { locale, auth } = usePage<StorefrontSharedProps>().props;
    const isEn = locale === 'en';
    const [logoutOpen, setLogoutOpen] = useState(false);

    const tabs = [
        {
            key: 'profile' as const,
            label: isEn ? 'Account Details' : 'Detail Akun',
            href: `/${locale}/account`,
            Icon: UserCircle,
        },
        {
            key: 'history' as const,
            label: isEn ? 'Purchase History' : 'Riwayat Pesanan',
            href: `/${locale}/account/history`,
            Icon: ShoppingBag,
        },
        {
            key: 'wishlist' as const,
            label: 'Wishlist',
            href: `/${locale}/account/wishlist`,
            Icon: Heart,
        },
    ];

    return (
        <>
            <Head title={isEn ? 'My Account' : 'Akun Saya'} />
            <div className="mx-auto max-w-7xl px-4 py-12 lg:px-8">
                <h1 className="my-8 font-serif text-3xl text-karima-brand sm:text-5xl">
                    {isEn ? 'My Account' : 'Akun Saya'}
                </h1>

                <div className="-mt-4 mb-4 flex flex-wrap items-center justify-between gap-4">
                    <p className="text-lg font-light text-karima-ink">
                        {isEn
                            ? `Welcome back, ${auth.user?.name ?? ''}`
                            : `Selamat datang kembali, ${auth.user?.name ?? ''}`}
                    </p>
                    <button
                        type="button"
                        onClick={() => setLogoutOpen(true)}
                        title={isEn ? 'Sign out' : 'Keluar'}
                        aria-label={isEn ? 'Sign out' : 'Keluar'}
                        className="p-1 text-karima-accent transition-colors duration-300 hover:text-karima-brand"
                    >
                        <Power className="h-5 w-5" />
                    </button>
                </div>

                <div className="mt-4 overflow-x-auto border-b border-karima-brand/10">
                    <ul className="flex w-full items-center justify-between text-sm font-medium">
                        {tabs.map(({ key, label, href, Icon }) => (
                            <li key={key}>
                                <Link
                                    href={href}
                                    className={`group inline-flex shrink-0 items-center justify-center gap-x-2 border-b-2 px-2 py-4 whitespace-nowrap transition-colors duration-300 sm:justify-start ${
                                        tab === key
                                            ? 'border-karima-brand text-karima-brand'
                                            : 'border-transparent text-gray-500 hover:border-karima-base hover:text-karima-brand'
                                    }`}
                                >
                                    <Icon
                                        className={`h-5 w-5 transition-colors duration-300 ${
                                            tab === key
                                                ? 'text-karima-brand'
                                                : 'text-gray-400 group-hover:text-karima-brand'
                                        }`}
                                    />
                                    <span className="hidden sm:block">
                                        {label}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </div>

                {tab === 'profile' && auth.user && (
                    <AccountProfile locale={locale} addresses={addresses} />
                )}

                {tab === 'history' && (
                    <div className="mt-6 space-y-3">
                        {orders.length === 0 && (
                            <div className="rounded-lg border border-karima-base bg-karima-base/20 p-12 text-center">
                                <p className="text-sm text-karima-ink/60">
                                    {isEn
                                        ? 'You have no orders yet.'
                                        : 'Belum ada pesanan.'}
                                </p>
                                <Link
                                    href={`/${locale}/collections/all`}
                                    className="mt-5 inline-block rounded bg-karima-brand px-6 py-3 text-xs font-semibold tracking-widest text-[#edd3db] uppercase"
                                >
                                    {isEn ? 'Start Shopping' : 'Mulai Belanja'}
                                </Link>
                            </div>
                        )}
                        {orders.map((order) => (
                            <Link
                                key={order.code}
                                href={`/${locale}/checkout/confirmation/${order.code}`}
                                className="flex items-center justify-between rounded-lg border border-karima-base p-4 transition-colors hover:border-karima-brand"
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
                                                    ? isEn
                                                        ? `Payment expired (${order.payment_expires_at})`
                                                        : `Melewati batas bayar (${order.payment_expires_at})`
                                                    : isEn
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
                    <div className="mt-6">
                        {wishlist.length === 0 && (
                            <div className="rounded-lg border border-karima-base bg-karima-base/20 p-12 text-center">
                                <p className="text-sm text-karima-ink/60">
                                    {isEn
                                        ? 'Your wishlist is empty.'
                                        : 'Wishlist Anda masih kosong.'}
                                </p>
                            </div>
                        )}
                        <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                            {wishlist.map((item) => (
                                <Link
                                    key={item.id}
                                    href={`/${locale}/products/${item.product_slug}`}
                                    className="group flex items-center gap-4 rounded-lg border border-karima-base p-4 transition-colors hover:border-karima-brand"
                                >
                                    <div className="h-20 w-16 shrink-0 overflow-hidden rounded bg-karima-base/30">
                                        {item.image_url ? (
                                            <img
                                                src={item.image_url}
                                                alt={item.product_name}
                                                className="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
                                                loading="lazy"
                                            />
                                        ) : (
                                            <div className="flex h-full w-full items-center justify-center text-center text-[10px] text-karima-ink/40">
                                                {isEn ? 'No image' : 'No img'}
                                            </div>
                                        )}
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate font-medium">
                                            {item.product_name}
                                        </p>
                                        <p className="truncate text-xs text-karima-ink/60">
                                            {item.variant_name}
                                        </p>
                                        <PriceDisplay
                                            price={item.price}
                                            originalPrice={item.original_price}
                                            discountPercent={
                                                item.discount_percent
                                            }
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
                                    </div>
                                </Link>
                            ))}
                        </div>
                    </div>
                )}
            </div>

            <Dialog open={logoutOpen} onOpenChange={setLogoutOpen}>
                <DialogContent className="gap-0 rounded-none border-karima-brand/15 bg-white p-0 sm:max-w-sm">
                    <DialogHeader className="border-b border-karima-brand/10 px-6 py-5 text-left">
                        <DialogTitle className="font-serif text-xl text-karima-brand">
                            {isEn ? 'Sign out' : 'Keluar'}
                        </DialogTitle>
                        <DialogDescription className="text-sm text-karima-ink/70">
                            {isEn
                                ? 'Are you sure you want to sign out?'
                                : 'Yakin ingin keluar dari akun Anda?'}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="px-6 py-4">
                        <KarimaButton
                            type="button"
                            onClick={() => setLogoutOpen(false)}
                        >
                            {isEn ? 'Cancel' : 'Batal'}
                        </KarimaButton>
                        <KarimaButton
                            type="button"
                            variant="danger"
                            onClick={() => router.post('/logout')}
                        >
                            {isEn ? 'Yes, Sign Out' : 'Ya, Keluar'}
                        </KarimaButton>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
