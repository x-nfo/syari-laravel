import { Link, router } from '@inertiajs/react';
import { Check, Minus, Plus, ShoppingBag, Trash2, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { formatIdr } from '@/layouts/storefront-layout';

export interface CartDrawerOption {
    group: string;
    value: string;
}

export interface CartDrawerItem {
    id: number;
    variant_id: number;
    quantity: number;
    product_slug: string;
    product_name: string;
    variant_name: string;
    options: CartDrawerOption[];
    unit_price: number;
    line_total: number;
    item_discount: number;
    final_line_total: number;
    max_quantity: number;
    image_url: string | null;
}

export interface CartDrawerData {
    item_count: number;
    subtotal: number;
    discount_total: number;
    estimated_total: number;
    coupon_code: string | null;
    items: CartDrawerItem[];
}

interface CartDrawerProps {
    open: boolean;
    onClose: () => void;
    cart: CartDrawerData;
    locale: string;
    justAddedVariantId?: number | null;
    editable?: boolean;
}

export function CartDrawer({
    open,
    onClose,
    cart,
    locale,
    justAddedVariantId = null,
    editable = true,
}: CartDrawerProps) {
    const [busyItemId, setBusyItemId] = useState<number | null>(null);
    const [visible, setVisible] = useState(false);

    useEffect(() => {
        if (!open) {
            setVisible(false);

            return;
        }
        const frame = window.requestAnimationFrame(() => setVisible(true));
        const prevOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };
        window.addEventListener('keydown', onKeyDown);

        return () => {
            window.cancelAnimationFrame(frame);
            document.body.style.overflow = prevOverflow;
            window.removeEventListener('keydown', onKeyDown);
        };
    }, [open, onClose]);

    function updateQuantity(item: CartDrawerItem, nextQty: number) {
        if (busyItemId !== null) {
            return;
        }
        setBusyItemId(item.id);
        if (nextQty <= 0) {
            router.delete(`/api/cart/items/${item.id}`, {
                preserveScroll: true,
                onFinish: () => setBusyItemId(null),
            });

            return;
        }
        router.patch(
            `/api/cart/items/${item.id}`,
            { quantity: Math.min(item.max_quantity, nextQty) },
            {
                preserveScroll: true,
                onFinish: () => setBusyItemId(null),
            },
        );
    }

    function removeItem(itemId: number) {
        if (busyItemId !== null) {
            return;
        }
        setBusyItemId(itemId);
        router.delete(`/api/cart/items/${itemId}`, {
            preserveScroll: true,
            onFinish: () => setBusyItemId(null),
        });
    }

    if (!open || typeof document === 'undefined') {
        return null;
    }

    return createPortal(
        <div
            role="dialog"
            aria-modal="true"
            aria-label={locale === 'en' ? 'Shopping Bag' : 'Keranjang Belanja'}
            className="fixed inset-0 z-[100] flex justify-end overscroll-contain"
        >
            {/* Backdrop */}
            <div
                onClick={onClose}
                className={`fixed inset-0 bg-black/35 backdrop-blur-[2px] transition-opacity duration-300 ${
                    visible ? 'opacity-100' : 'opacity-0'
                }`}
            />

            {/* Slide-Over Panel */}
            <div
                className={`relative z-10 flex h-dvh w-full max-w-md flex-col bg-white shadow-2xl transition-transform duration-300 ease-out ${
                    visible ? 'translate-x-0' : 'translate-x-full'
                }`}
            >
                {/* Header */}
                <div className="flex items-center justify-between border-b border-karima-brand/10 px-6 py-5">
                    <div className="flex items-baseline gap-2.5">
                        <h2 className="font-serif text-2xl text-karima-brand">
                            {locale === 'en'
                                ? 'Shopping Bag'
                                : 'Keranjang Belanja'}
                        </h2>
                        <span className="text-[11px] font-light tracking-widest text-karima-ink/45">
                            ({cart.item_count})
                        </span>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label={
                            locale === 'en'
                                ? 'Close shopping bag'
                                : 'Tutup keranjang'
                        }
                        className="flex h-9 w-9 items-center justify-center text-karima-ink/50 transition-colors hover:bg-karima-base hover:text-karima-brand focus-visible:ring-1 focus-visible:ring-karima-brand focus-visible:outline-none"
                    >
                        <X className="h-5 w-5" strokeWidth={1.5} />
                    </button>
                </div>

                {/* Subtle Added-to-Cart Confirmation Strip */}
                {justAddedVariantId !== null && (
                    <div
                        role="status"
                        aria-live="polite"
                        className="flex items-center gap-2 border-b border-karima-brand/10 bg-karima-base/60 px-6 py-2.5 text-xs font-light text-karima-brand"
                    >
                        <span className="flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-emerald-700 text-white">
                            <Check className="h-2.5 w-2.5" strokeWidth={2.5} />
                        </span>
                        <span>
                            {locale === 'en'
                                ? 'Added to your shopping bag'
                                : 'Produk berhasil ditambahkan ke keranjang'}
                        </span>
                    </div>
                )}

                {/* Cart Items List */}
                <div className="no-scrollbar flex-1 overflow-y-auto px-6 py-5">
                    {cart.items.length === 0 ? (
                        <div className="flex h-full min-h-[260px] flex-col items-center justify-center text-center">
                            <ShoppingBag
                                className="h-10 w-10 text-karima-brand/20"
                                strokeWidth={1.25}
                            />
                            <p className="mt-4 font-serif text-lg text-karima-brand/70">
                                {locale === 'en'
                                    ? 'Your shopping bag is empty'
                                    : 'Keranjang belanja Anda masih kosong'}
                            </p>
                            <p className="mt-1 text-xs font-light text-karima-ink/50">
                                {locale === 'en'
                                    ? 'Discover our latest modest essentials.'
                                    : 'Temukan koleksi modest terbaru dari Karima.'}
                            </p>
                            <Link
                                href={`/${locale}/collections/all`}
                                onClick={onClose}
                                className="mt-6 border border-karima-brand/30 px-6 py-2.5 text-[10px] font-medium tracking-[0.25em] text-karima-brand uppercase transition hover:border-karima-brand hover:bg-karima-brand hover:text-white"
                            >
                                {locale === 'en'
                                    ? 'Explore Collection'
                                    : 'Jelajahi Koleksi'}
                            </Link>
                        </div>
                    ) : (
                        <ul
                            role="list"
                            className="divide-y divide-karima-brand/10"
                        >
                            {cart.items.map((item) => {
                                const isJustAdded =
                                    justAddedVariantId === item.variant_id;
                                const isBusy = busyItemId === item.id;
                                const hasDiscount = item.item_discount > 0;

                                return (
                                    <li
                                        key={item.id}
                                        className={`flex gap-4 py-5 transition-colors first:pt-1 ${
                                            isJustAdded
                                                ? '-mx-2 bg-karima-base/35 px-2'
                                                : ''
                                        }`}
                                    >
                                        {/* Portrait Thumbnail */}
                                        <Link
                                            href={`/${locale}/products/${item.product_slug}`}
                                            onClick={onClose}
                                            className="relative aspect-[3/4] w-20 shrink-0 overflow-hidden bg-karima-base"
                                        >
                                            {item.image_url ? (
                                                <img
                                                    src={item.image_url}
                                                    alt={item.product_name}
                                                    loading="lazy"
                                                    className="h-full w-full object-cover object-top"
                                                />
                                            ) : (
                                                <div className="flex h-full items-center justify-center font-serif text-xs text-karima-brand/40">
                                                    Karima
                                                </div>
                                            )}
                                        </Link>

                                        {/* Item Info + Controls */}
                                        <div className="flex min-w-0 flex-1 flex-col justify-between">
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="min-w-0">
                                                    <Link
                                                        href={`/${locale}/products/${item.product_slug}`}
                                                        onClick={onClose}
                                                        className="line-clamp-2 font-serif text-sm leading-snug text-karima-brand transition-colors hover:text-karima-gold"
                                                    >
                                                        {item.product_name}
                                                    </Link>

                                                    {item.options.length > 0 ? (
                                                        <div className="mt-1 space-y-0.5">
                                                            {item.options.map(
                                                                (opt, idx) => (
                                                                    <p
                                                                        key={`${item.id}-opt-${idx}`}
                                                                        className="text-[10px] font-light tracking-wider text-karima-ink/50 uppercase"
                                                                    >
                                                                        {
                                                                            opt.group
                                                                        }
                                                                        :{' '}
                                                                        <span className="text-karima-brand/75">
                                                                            {
                                                                                opt.value
                                                                            }
                                                                        </span>
                                                                    </p>
                                                                ),
                                                            )}
                                                        </div>
                                                    ) : (
                                                        item.variant_name && (
                                                            <p className="mt-1 text-[10px] font-light tracking-wider text-karima-ink/50 uppercase">
                                                                {
                                                                    item.variant_name
                                                                }
                                                            </p>
                                                        )
                                                    )}
                                                </div>

                                                {/* Line Price */}
                                                <div className="shrink-0 text-right">
                                                    {hasDiscount ? (
                                                        <div className="flex flex-col items-end">
                                                            <span className="text-[10px] font-light text-karima-ink/35 line-through">
                                                                {formatIdr(
                                                                    item.line_total,
                                                                )}
                                                            </span>
                                                            <span className="text-xs font-medium text-karima-sale">
                                                                {formatIdr(
                                                                    item.final_line_total,
                                                                )}
                                                            </span>
                                                        </div>
                                                    ) : (
                                                        <span className="text-xs font-medium text-karima-brand">
                                                            {formatIdr(
                                                                item.line_total,
                                                            )}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>

                                            {/* Quantity Stepper + Remove */}
                                            <div className="mt-3 flex items-center justify-between">
                                                {editable ? (
                                                    <div className="flex items-center gap-3">
                                                        <div className="flex h-8 w-22 items-center justify-between border border-karima-brand/15 bg-white">
                                                            <button
                                                                type="button"
                                                                disabled={
                                                                    isBusy
                                                                }
                                                                onClick={() =>
                                                                    updateQuantity(
                                                                        item,
                                                                        item.quantity -
                                                                            1,
                                                                    )
                                                                }
                                                                aria-label={
                                                                    locale ===
                                                                    'en'
                                                                        ? 'Decrease quantity'
                                                                        : 'Kurangi jumlah'
                                                                }
                                                                className="flex h-full w-7 items-center justify-center text-karima-brand transition hover:bg-karima-base disabled:opacity-35"
                                                            >
                                                                <Minus
                                                                    className="h-3 w-3"
                                                                    strokeWidth={
                                                                        1.5
                                                                    }
                                                                />
                                                            </button>
                                                            <span
                                                                className={`flex-1 text-center text-xs font-medium text-karima-brand tabular-nums ${
                                                                    isBusy
                                                                        ? 'opacity-40'
                                                                        : ''
                                                                }`}
                                                            >
                                                                {item.quantity}
                                                            </span>
                                                            <button
                                                                type="button"
                                                                disabled={
                                                                    isBusy ||
                                                                    item.quantity >=
                                                                        item.max_quantity
                                                                }
                                                                onClick={() =>
                                                                    updateQuantity(
                                                                        item,
                                                                        item.quantity +
                                                                            1,
                                                                    )
                                                                }
                                                                aria-label={
                                                                    locale ===
                                                                    'en'
                                                                        ? 'Increase quantity'
                                                                        : 'Tambah jumlah'
                                                                }
                                                                className="flex h-full w-7 items-center justify-center text-karima-brand transition hover:bg-karima-base disabled:opacity-30"
                                                            >
                                                                <Plus
                                                                    className="h-3 w-3"
                                                                    strokeWidth={
                                                                        1.5
                                                                    }
                                                                />
                                                            </button>
                                                        </div>

                                                        <button
                                                            type="button"
                                                            disabled={isBusy}
                                                            onClick={() =>
                                                                removeItem(
                                                                    item.id,
                                                                )
                                                            }
                                                            aria-label={
                                                                locale === 'en'
                                                                    ? 'Remove item'
                                                                    : 'Hapus produk'
                                                            }
                                                            className="p-1 text-karima-ink/35 transition-colors hover:text-karima-sale disabled:opacity-35"
                                                        >
                                                            <Trash2
                                                                className="h-3.5 w-3.5"
                                                                strokeWidth={
                                                                    1.5
                                                                }
                                                            />
                                                        </button>
                                                    </div>
                                                ) : (
                                                    <span className="text-xs font-light text-karima-ink/60">
                                                        {locale === 'en'
                                                            ? 'Qty:'
                                                            : 'Jumlah:'}{' '}
                                                        {item.quantity}
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </div>

                {/* Sticky Summary & Conversion Footer */}
                {cart.items.length > 0 && (
                    <div className="border-t border-karima-brand/10 bg-white px-6 py-5">
                        <div className="space-y-2 text-xs">
                            <div className="flex items-center justify-between font-light text-karima-ink/70">
                                <span>Subtotal</span>
                                <span>{formatIdr(cart.subtotal)}</span>
                            </div>

                            {cart.discount_total > 0 && (
                                <div className="flex items-center justify-between font-light text-emerald-700">
                                    <span>
                                        {locale === 'en'
                                            ? 'Discount'
                                            : 'Diskon'}
                                        {cart.coupon_code
                                            ? ` (${cart.coupon_code})`
                                            : ''}
                                    </span>
                                    <span>
                                        -{formatIdr(cart.discount_total)}
                                    </span>
                                </div>
                            )}

                            <div className="flex items-baseline justify-between border-t border-karima-brand/10 pt-2.5 text-karima-brand">
                                <span className="text-[11px] font-medium tracking-[0.2em] uppercase">
                                    {locale === 'en'
                                        ? 'Estimated Total'
                                        : 'Estimasi Total'}
                                </span>
                                <span className="font-serif text-lg">
                                    {formatIdr(cart.estimated_total)}
                                </span>
                            </div>
                        </div>

                        <p className="mt-1.5 text-[11px] font-light text-karima-ink/45">
                            {locale === 'en'
                                ? 'Shipping calculated at checkout.'
                                : 'Ongkos kirim dihitung saat checkout.'}
                        </p>

                        <div className="mt-4 space-y-2">
                            <Link
                                href={`/${locale}/checkout`}
                                onClick={onClose}
                                className="flex h-11 w-full items-center justify-center rounded-xs bg-karima-brand text-[10px] font-semibold tracking-[0.25em] text-white uppercase transition-colors hover:bg-black"
                            >
                                {locale === 'en'
                                    ? 'Checkout Now'
                                    : 'Checkout Sekarang'}
                            </Link>

                            <div className="grid grid-cols-2 gap-2">
                                <Link
                                    href={`/${locale}/cart`}
                                    onClick={onClose}
                                    className="flex h-10 items-center justify-center border border-karima-brand/20 text-[10px] font-medium tracking-[0.2em] text-karima-brand uppercase transition-colors hover:border-karima-brand"
                                >
                                    {locale === 'en'
                                        ? 'View Bag'
                                        : 'Lihat Keranjang'}
                                </Link>
                                <button
                                    type="button"
                                    onClick={onClose}
                                    className="flex h-10 items-center justify-center border border-transparent text-[10px] font-light tracking-[0.2em] text-karima-ink/60 uppercase transition-colors hover:text-karima-brand"
                                >
                                    {locale === 'en'
                                        ? 'Continue'
                                        : 'Lanjut Belanja'}
                                </button>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </div>,
        document.body,
    );
}
