import { Link } from '@inertiajs/react';
import { Check, Copy, Tag, X } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';

export interface PopupBannerData {
    id: number;
    title: string;
    description: string | null;
    image_url: string;
    link_url: string | null;
    cta_text: string | null;
    coupon_code: string | null;
    frequency: 'once_per_session' | 'once_per_day' | 'once_ever' | 'always';
    delay: number;
    show_on_pages?: string;
}

const ONE_DAY_MS = 24 * 60 * 60 * 1000;

function storageKey(bannerId: number): string {
    return `karima_popup_seen_${bannerId}`;
}

function shouldShowBanner(banner: PopupBannerData): boolean {
    if (typeof window === 'undefined') {
        return false;
    }

    if (banner.frequency === 'always') {
        return true;
    }

    const key = storageKey(banner.id);

    try {
        if (banner.frequency === 'once_per_session') {
            return window.sessionStorage.getItem(key) === null;
        }

        if (banner.frequency === 'once_ever') {
            return window.localStorage.getItem(key) === null;
        }

        if (banner.frequency === 'once_per_day') {
            const raw = window.localStorage.getItem(key);
            if (!raw) {
                return true;
            }
            const seenAt = Number(raw);
            if (Number.isNaN(seenAt)) {
                return true;
            }

            return Date.now() - seenAt >= ONE_DAY_MS;
        }
    } catch {
        // Storage disabled (private mode / strict cookies) -> fall back to showing once in memory
        return true;
    }

    return true;
}

function markBannerSeen(banner: PopupBannerData): void {
    if (typeof window === 'undefined' || banner.frequency === 'always') {
        return;
    }

    const key = storageKey(banner.id);

    try {
        if (banner.frequency === 'once_per_session') {
            window.sessionStorage.setItem(key, String(Date.now()));
        } else if (
            banner.frequency === 'once_per_day' ||
            banner.frequency === 'once_ever'
        ) {
            window.localStorage.setItem(key, String(Date.now()));
        }
    } catch {
        // Ignore storage errors gracefully
    }
}

function resolveLinkHref(
    linkUrl: string,
    locale: string,
): {
    href: string;
    external: boolean;
} {
    const trimmed = linkUrl.trim();
    if (/^https?:\/\//i.test(trimmed)) {
        return { href: trimmed, external: true };
    }

    if (/^\/(id|en)(\/|$)/.test(trimmed)) {
        return { href: trimmed, external: false };
    }

    const normalized = trimmed.startsWith('/') ? trimmed : `/${trimmed}`;

    return { href: `/${locale}${normalized}`, external: false };
}

interface PopupBannerModalProps {
    banner: PopupBannerData | null | undefined;
    locale: string;
}

export function PopupBannerModal({ banner, locale }: PopupBannerModalProps) {
    const [open, setOpen] = useState(false);
    const [copied, setCopied] = useState(false);

    const dismiss = useCallback(() => {
        if (banner) {
            markBannerSeen(banner);
        }
        setOpen(false);
    }, [banner]);

    useEffect(() => {
        if (!banner || !shouldShowBanner(banner)) {
            return;
        }

        const delayMs = Math.max(0, Math.min(60, banner.delay ?? 4)) * 1000;
        const timer = window.setTimeout(() => {
            setOpen(true);
            markBannerSeen(banner);
        }, delayMs);

        return () => window.clearTimeout(timer);
    }, [banner]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                dismiss();
            }
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => {
            document.body.style.overflow = previousOverflow;
            window.removeEventListener('keydown', handleKeyDown);
        };
    }, [open, dismiss]);

    if (!banner || !open) {
        return null;
    }

    const resolvedLink = banner.link_url
        ? resolveLinkHref(banner.link_url, locale)
        : null;
    const ctaLabel =
        banner.cta_text ||
        (locale === 'en' ? 'Explore Offer' : 'Lihat Penawaran');

    function copyCoupon() {
        if (!banner?.coupon_code) {
            return;
        }
        if (typeof navigator !== 'undefined' && navigator.clipboard) {
            void navigator.clipboard.writeText(banner.coupon_code);
        }
        setCopied(true);
        window.setTimeout(() => setCopied(false), 2000);
    }

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby={`popup-banner-title-${banner.id}`}
            className="fixed inset-0 z-50 flex items-center justify-center bg-black/55 p-4 backdrop-blur-[2px]"
            onClick={dismiss}
        >
            <div
                className="relative max-h-[90vh] w-full max-w-md overflow-y-auto rounded-none border border-karima-brand/25 bg-karima-base"
                onClick={(e) => e.stopPropagation()}
            >
                <button
                    type="button"
                    onClick={dismiss}
                    aria-label={
                        locale === 'en' ? 'Close popup' : 'Tutup pop-up'
                    }
                    className="absolute top-3 right-3 z-10 flex h-10 w-10 items-center justify-center rounded-none border border-karima-brand/20 bg-karima-base/95 text-karima-ink transition hover:bg-karima-brand hover:text-karima-ivory"
                >
                    <X className="h-5 w-5" />
                </button>

                {banner.image_url && (
                    <div className="aspect-[4/3] w-full overflow-hidden bg-karima-base">
                        <img
                            src={banner.image_url}
                            alt={banner.title}
                            loading="lazy"
                            decoding="async"
                            className="h-full w-full object-cover"
                        />
                    </div>
                )}

                <div className="p-6 text-center">
                    <h2
                        id={`popup-banner-title-${banner.id}`}
                        className="font-serif text-2xl text-karima-brand"
                    >
                        {banner.title}
                    </h2>

                    {banner.description && (
                        <p className="mt-2 text-sm leading-relaxed text-karima-ink/80">
                            {banner.description}
                        </p>
                    )}

                    {banner.coupon_code && (
                        <div className="mt-4 flex items-center justify-between gap-2 rounded-none border border-dashed border-karima-brand/40 bg-karima-base px-3.5 py-2.5 text-left">
                            <div className="flex items-center gap-2">
                                <Tag className="h-4 w-4 shrink-0 text-karima-brand" />
                                <div>
                                    <p className="text-[10px] tracking-widest text-karima-ink/70 uppercase">
                                        {locale === 'en'
                                            ? 'Promo Code'
                                            : 'Kode Kupon'}
                                    </p>
                                    <p className="font-mono text-sm font-bold tracking-wider text-karima-brand">
                                        {banner.coupon_code}
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={copyCoupon}
                                className="inline-flex items-center gap-1 rounded-none border border-karima-brand/30 bg-transparent px-3 py-1.5 text-xs font-semibold text-karima-brand transition hover:bg-karima-brand hover:text-karima-ivory"
                            >
                                {copied ? (
                                    <>
                                        <Check className="h-3.5 w-3.5" />
                                        {locale === 'en'
                                            ? 'Copied'
                                            : 'Tersalin'}
                                    </>
                                ) : (
                                    <>
                                        <Copy className="h-3.5 w-3.5" />
                                        {locale === 'en' ? 'Copy' : 'Salin'}
                                    </>
                                )}
                            </button>
                        </div>
                    )}

                    <div className="mt-5 flex flex-col gap-2">
                        {resolvedLink &&
                            (resolvedLink.external ? (
                                <a
                                    href={resolvedLink.href}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    onClick={dismiss}
                                    className="block w-full rounded bg-karima-brand px-6 py-3 text-xs font-semibold tracking-widest text-[#edd3db] uppercase transition hover:bg-karima-accent"
                                >
                                    {ctaLabel}
                                </a>
                            ) : (
                                <Link
                                    href={resolvedLink.href}
                                    onClick={dismiss}
                                    className="block w-full rounded bg-karima-brand px-6 py-3 text-xs font-semibold tracking-widest text-[#edd3db] uppercase transition hover:bg-karima-accent"
                                >
                                    {ctaLabel}
                                </Link>
                            ))}

                        <button
                            type="button"
                            onClick={dismiss}
                            className="py-1.5 text-xs font-medium text-karima-ink/60 hover:text-karima-brand"
                        >
                            {locale === 'en' ? 'Maybe later' : 'Nanti saja'}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}
