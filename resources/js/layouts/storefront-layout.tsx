import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    ChevronDown,
    Heart,
    Menu,
    Search,
    ShoppingBag,
    User,
    X,
    Zap,
} from 'lucide-react';
import {
    lazy,
    Suspense,
    useEffect,
    useRef,
    useState,
    type FormEvent,
    type ReactNode,
} from 'react';
import type { CartDrawerData } from '@/components/storefront/cart-drawer';
import { FeaturesBar } from '@/components/storefront/features-bar';
import { FlashToast } from '@/components/storefront/flash-toast';
import { useMetaPixelFlash } from '@/hooks/use-meta-pixel';
import type { MetaPixelFlash } from '@/lib/meta-pixel';
import type { PopupBannerData } from '@/components/storefront/popup-banner-modal';

const CartDrawer = lazy(() =>
    import('@/components/storefront/cart-drawer').then((mod) => ({
        default: mod.CartDrawer,
    })),
);
const PopupBannerModal = lazy(() =>
    import('@/components/storefront/popup-banner-modal').then((mod) => ({
        default: mod.PopupBannerModal,
    })),
);

export interface StorefrontSharedProps {
    [key: string]: unknown;
    locale: string;
    cartCount: number;
    cartDrawer?: CartDrawerData;
    wishlistVariantIds?: number[];
    hasActiveFlashSale?: boolean;
    activePopupBanner?: PopupBannerData | null;
    navCollections: Array<{ id: number; slug: string; name: string }>;
    siteSettings: {
        store_name: string;
        store_tagline: string;
        logo_url: string | null;
        logo_white_url: string | null;
        footer_logo_url: string | null;
        favicon_url: string | null;
        announcement_enabled: boolean;
        announcement_text: string;
        announcement_url: string | null;
        under_construction: boolean;
        bank_name: string;
        bank_account_number: string;
        bank_account_holder: string;
        payment_expiry_hours: number;
        payment_instructions: string | null;
        tax_enabled?: boolean;
        tax_name?: string;
        tax_rate?: number;
        tax_inclusive?: boolean;
        tax_on_shipping?: boolean;
        tax_id_number?: string | null;
        contact_whatsapp: string | null;
        whatsapp_url: string | null;
        cs_hours: string | null;
        store_address: string | null;
        instagram_url: string | null;
        tiktok_url: string | null;
        shopee_url: string | null;
        tokopedia_url: string | null;
        seo_meta_title: string | null;
        seo_meta_description: string | null;
        seo_og_image_url: string | null;
    };
    flash: {
        success: string | null;
        error: string | null;
        cart_added?: {
            variant_id: number;
            timestamp: number;
        } | null;
        meta_pixel?: MetaPixelFlash | null;
    };
    auth: {
        user: { id: number; name: string; email: string } | null;
    };
}

export function formatIdr(amount: number): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(amount);
}

export function formatTaxRate(rate: number): string {
    return Number(rate.toFixed(2)).toString();
}

function FooterAccordion({
    title,
    links,
    children,
}: {
    title: string;
    links?: Array<{ label: string; href: string }>;
    children?: ReactNode;
}) {
    const [open, setOpen] = useState(false);

    return (
        <div className="border-b border-white/10 lg:border-none">
            <button
                type="button"
                onClick={() => setOpen((prev) => !prev)}
                aria-expanded={open}
                className="flex w-full items-center justify-between py-4 text-left lg:pointer-events-none lg:py-0"
            >
                <h3 className="text-xs font-medium tracking-[0.2em] text-karima-gold uppercase">
                    {title}
                </h3>
                <ChevronDown
                    className={`h-4 w-4 text-white transition-transform duration-300 lg:hidden ${
                        open ? 'rotate-180' : ''
                    }`}
                    strokeWidth={1.25}
                />
            </button>
            <div
                className={`overflow-hidden transition-all duration-300 lg:mt-4 lg:max-h-none lg:overflow-visible lg:opacity-100 ${
                    open
                        ? 'max-h-96 pb-5 opacity-100'
                        : 'max-h-0 opacity-0 lg:pb-0'
                }`}
            >
                {links && (
                    <ul className="space-y-3 pt-1 text-xs font-medium tracking-widest text-white uppercase lg:pt-0">
                        {links.map((item) => (
                            <li key={item.href}>
                                <Link
                                    href={item.href}
                                    className="transition-colors hover:text-white"
                                >
                                    {item.label}
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                {children}
            </div>
        </div>
    );
}

export default function StorefrontLayout({
    children,
}: {
    children: ReactNode;
}) {
    const page = usePage<StorefrontSharedProps>();
    const {
        locale,
        cartCount,
        cartDrawer,
        hasActiveFlashSale,
        activePopupBanner,
        navCollections,
        siteSettings,
        flash,
        auth,
    } = page.props;

    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const [mobileCategoriesOpen, setMobileCategoriesOpen] = useState(false);
    const [searchOpen, setSearchOpen] = useState(false);
    const [searchTerm, setSearchTerm] = useState('');
    const [isScrolled, setIsScrolled] = useState(false);
    const [cartDrawerOpen, setCartDrawerOpen] = useState(false);
    const [hasOpenedCartDrawer, setHasOpenedCartDrawer] = useState(false);

    useEffect(() => {
        if (cartDrawerOpen && !hasOpenedCartDrawer) {
            setHasOpenedCartDrawer(true);
        }
    }, [cartDrawerOpen, hasOpenedCartDrawer]);
    const [lastHandledCartAddedTs, setLastHandledCartAddedTs] = useState<
        number | null
    >(null);
    const [justAddedVariantId, setJustAddedVariantId] = useState<number | null>(
        null,
    );
    const headerRef = useRef<HTMLElement | null>(null);

    useMetaPixelFlash(flash.meta_pixel);

    const pathname = page.url.split('?')[0];
    const isHome = pathname === `/${locale}` || pathname === `/${locale}/`;
    const isProductDetailPage =
        page.component === 'storefront/product' ||
        pathname.startsWith(`/${locale}/products/`);
    const isCartOrCheckoutPage =
        pathname.startsWith(`/${locale}/cart`) ||
        pathname.startsWith(`/${locale}/checkout`);

    useEffect(() => {
        const added = flash.cart_added;
        if (
            !added ||
            added.timestamp === lastHandledCartAddedTs ||
            isCartOrCheckoutPage
        ) {
            return;
        }
        setLastHandledCartAddedTs(added.timestamp);
        setJustAddedVariantId(added.variant_id);
        setCartDrawerOpen(true);
    }, [flash.cart_added, lastHandledCartAddedTs, isCartOrCheckoutPage]);

    useEffect(() => {
        let ticking = false;

        const computeScrolled = () => {
            if (isProductDetailPage) {
                const galleryEl = document.querySelector<HTMLElement>(
                    '[data-product-gallery]',
                );
                if (galleryEl) {
                    const headerHeight = headerRef.current?.offsetHeight ?? 64;

                    return (
                        galleryEl.getBoundingClientRect().bottom <= headerHeight
                    );
                }

                return window.scrollY > window.innerHeight * 0.7;
            }

            return window.scrollY > 50;
        };

        const updateScroll = () => {
            setIsScrolled(computeScrolled());
            ticking = false;
        };

        const onScrollOrResize = () => {
            if (!ticking) {
                ticking = true;
                window.requestAnimationFrame(updateScroll);
            }
        };

        updateScroll();
        const rafId = window.requestAnimationFrame(updateScroll);
        window.addEventListener('scroll', onScrollOrResize, { passive: true });
        window.addEventListener('resize', onScrollOrResize, { passive: true });

        return () => {
            window.cancelAnimationFrame(rafId);
            window.removeEventListener('scroll', onScrollOrResize);
            window.removeEventListener('resize', onScrollOrResize);
        };
    }, [isProductDetailPage, pathname]);

    useEffect(() => {
        if (!searchOpen && !mobileMenuOpen) {
            return;
        }
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setSearchOpen(false);
                setMobileMenuOpen(false);
            }
        };
        window.addEventListener('keydown', onKeyDown);

        return () => {
            document.body.style.overflow = prev;
            window.removeEventListener('keydown', onKeyDown);
        };
    }, [searchOpen, mobileMenuOpen]);

    const otherLocale = locale === 'en' ? 'id' : 'en';
    const switchLocaleUrl = (target: 'id' | 'en') =>
        page.url.replace(/^\/(id|en)(\/|$)/, `/${target}$2`) || `/${target}`;
    const storeName = siteSettings.store_name || 'Karima Syari';
    const socialLinks = [
        { label: 'Instagram', href: siteSettings.instagram_url },
        { label: 'TikTok', href: siteSettings.tiktok_url },
        { label: 'Shopee', href: siteSettings.shopee_url },
        { label: 'Tokopedia', href: siteSettings.tokopedia_url },
    ].filter((item): item is { label: string; href: string } =>
        Boolean(item.href),
    );

    const useTransparentHeroHeader = isHome && !isScrolled && !mobileMenuOpen;
    const useTransparentHeader =
        (isHome || isProductDetailPage) && !isScrolled && !mobileMenuOpen;
    const hasCustomHeaderLogo = Boolean(
        siteSettings.logo_white_url || siteSettings.logo_url,
    );
    const headerLogoSrc = useTransparentHeroHeader
        ? siteSettings.logo_white_url ||
          siteSettings.logo_url ||
          '/images/logo/logo_karima_white.svg'
        : siteSettings.logo_url || '/images/logo/logo_karima_brown.svg';
    const headerTextClass = useTransparentHeroHeader
        ? 'text-karima-base'
        : 'text-karima-ink';
    const underlineBgClass = useTransparentHeroHeader
        ? 'bg-karima-base'
        : 'bg-karima-brand';

    const navLinkClass = `group relative flex items-center gap-1 py-2 text-xs font-medium tracking-[0.2em] uppercase transition-opacity hover:opacity-75 ${headerTextClass}`;
    const navUnderlineClass = `absolute bottom-1 left-0 h-[1px] w-0 opacity-60 transition-all duration-300 group-hover:w-full ${underlineBgClass}`;

    const hasAnnouncement =
        siteSettings.announcement_enabled &&
        Boolean(siteSettings.announcement_text);

    function handleOverlaySearch(e: FormEvent) {
        e.preventDefault();
        const trimmed = searchTerm.trim();
        setSearchOpen(false);
        router.get(`/${locale}/search`, trimmed ? { q: trimmed } : {});
    }

    const infoLinks = [
        {
            label: locale === 'en' ? 'Our Story' : 'Tentang Kami',
            href: `/${locale}/about`,
        },
        {
            label: locale === 'en' ? 'Highlights' : 'Produk Pilihan',
            href: `/${locale}/highlights`,
        },
        {
            label: 'Journal',
            href: `/${locale}/blog`,
        },
    ];

    const supportLinks = [
        {
            label: locale === 'en' ? 'Track Order' : 'Lacak Pesanan',
            href: `/${locale}/track-order`,
        },
        {
            label: locale === 'en' ? 'How to Buy' : 'Cara Belanja',
            href: `/${locale}/how-to-buy`,
        },
        {
            label: locale === 'en' ? 'Shipping Policy' : 'Pengiriman',
            href: `/${locale}/shipping`,
        },
        { label: 'FAQ', href: `/${locale}/faq` },
        {
            label: locale === 'en' ? 'Contact Us' : 'Kontak',
            href: `/${locale}/contact`,
        },
    ];

    const legalLinks = [
        {
            label: locale === 'en' ? 'Privacy Policy' : 'Kebijakan Privasi',
            href: `/${locale}/privacy`,
        },
        {
            label:
                locale === 'en' ? 'Terms & Conditions' : 'Syarat & Ketentuan',
            href: `/${locale}/terms`,
        },
    ];

    return (
        <div className="storefront-layout flex min-h-screen flex-col bg-white text-karima-ink">
            {/* Top Announcement Bar */}
            {hasAnnouncement && (
                <div className="relative z-50 w-full bg-karima-brand text-[10px] font-medium tracking-[0.1em] text-karima-base uppercase sm:text-[11px] sm:tracking-[0.2em]">
                    <div className="[scrollbar-width:none] overflow-x-auto overscroll-x-contain [&::-webkit-scrollbar]:hidden">
                        <div className="w-max min-w-full px-4 py-2 text-center whitespace-nowrap">
                            {siteSettings.announcement_url ? (
                                <a
                                    href={siteSettings.announcement_url}
                                    className="hover:underline"
                                    target={
                                        siteSettings.announcement_url.startsWith(
                                            'http',
                                        )
                                            ? '_blank'
                                            : undefined
                                    }
                                    rel={
                                        siteSettings.announcement_url.startsWith(
                                            'http',
                                        )
                                            ? 'noopener noreferrer'
                                            : undefined
                                    }
                                >
                                    {siteSettings.announcement_text}
                                </a>
                            ) : (
                                siteSettings.announcement_text
                            )}
                        </div>
                    </div>
                </div>
            )}

            {/* Editorial Header */}
            <header
                ref={headerRef}
                className={`${
                    isHome ? 'fixed left-0 w-full' : 'sticky top-0'
                } z-40 transition-all duration-500 ${
                    isHome
                        ? hasAnnouncement && !isScrolled
                            ? 'top-8'
                            : 'top-0'
                        : ''
                } ${
                    useTransparentHeader
                        ? 'bg-white/5 backdrop-blur-sm'
                        : 'bg-white'
                }`}
            >
                <div className="mx-auto flex max-w-7xl items-center justify-between px-4 py-3.5 lg:px-6">
                    <div className="flex items-center gap-10">
                        <Link
                            href={`/${locale}`}
                            className="flex shrink-0 items-center focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none"
                            aria-label={storeName}
                        >
                            {hasCustomHeaderLogo ? (
                                <img
                                    src={headerLogoSrc}
                                    alt={storeName}
                                    className="h-7 w-auto object-contain sm:h-8"
                                />
                            ) : (
                                <img
                                    src={headerLogoSrc}
                                    alt={storeName}
                                    width={128}
                                    height={32}
                                    className="h-7 w-auto sm:h-7"
                                />
                            )}
                        </Link>

                        {/* Desktop Navigation */}
                        <nav
                            aria-label="Primary"
                            className="hidden items-center gap-8 lg:flex"
                        >
                            {hasActiveFlashSale && (
                                <Link
                                    href={`/${locale}/flash-sale`}
                                    className={`inline-flex items-center gap-1 py-2 text-xs font-semibold tracking-[0.2em] uppercase transition-opacity hover:opacity-80 ${
                                        useTransparentHeroHeader
                                            ? 'text-amber-200'
                                            : 'text-karima-sale'
                                    }`}
                                >
                                    <Zap className="h-3.5 w-3.5 fill-current" />
                                    Flash Sale
                                </Link>
                            )}

                            <Link
                                href={`/${locale}/highlights`}
                                className={navLinkClass}
                            >
                                {locale === 'en' ? 'New In' : 'Pilihan'}
                                <span className={navUnderlineClass} />
                            </Link>

                            {/* Categories Hover Dropdown */}
                            <div className="group/nav relative py-1">
                                <Link
                                    href={`/${locale}/collections/all`}
                                    className={navLinkClass}
                                >
                                    {locale === 'en'
                                        ? 'Collections'
                                        : 'Koleksi'}
                                    <ChevronDown className="h-3.5 w-3.5 transition-transform duration-300 group-hover/nav:rotate-180" />
                                    <span className={navUnderlineClass} />
                                </Link>

                                {navCollections.length > 0 && (
                                    <div className="invisible absolute top-full left-0 z-50 w-52 translate-y-2 border border-karima-brand/10 bg-white py-3 opacity-0 shadow-xl transition-all duration-300 group-hover/nav:visible group-hover/nav:translate-y-0 group-hover/nav:opacity-100">
                                        <Link
                                            href={`/${locale}/collections/all`}
                                            className="block px-5 py-2 text-[11px] font-semibold tracking-[0.2em] text-karima-brand uppercase transition-colors hover:bg-karima-base/60"
                                        >
                                            {locale === 'en'
                                                ? 'Shop All'
                                                : 'Semua Koleksi'}
                                        </Link>
                                        {navCollections.map((col) => (
                                            <Link
                                                key={col.id}
                                                href={`/${locale}/collections/${col.slug}`}
                                                className="block px-5 py-2 text-[11px] tracking-[0.2em] text-karima-ink/80 uppercase transition-colors hover:bg-karima-base/60 hover:text-karima-brand"
                                            >
                                                {col.name}
                                            </Link>
                                        ))}
                                    </div>
                                )}
                            </div>

                            <Link
                                href={`/${locale}/blog`}
                                className={navLinkClass}
                            >
                                Journal
                                <span className={navUnderlineClass} />
                            </Link>

                            <Link
                                href={`/${locale}/about`}
                                className={navLinkClass}
                            >
                                {locale === 'en' ? 'Our Story' : 'Tentang Kami'}
                                <span className={navUnderlineClass} />
                            </Link>
                        </nav>
                    </div>

                    {/* Right Utility Icons */}
                    <div
                        className={`flex items-center gap-4 sm:gap-6 ${headerTextClass}`}
                    >
                        <div className="hidden items-center gap-2 text-[11px] font-semibold tracking-widest uppercase sm:flex">
                            <Link
                                href={switchLocaleUrl('id')}
                                className={
                                    locale === 'id'
                                        ? 'underline underline-offset-4'
                                        : 'opacity-55 hover:opacity-100'
                                }
                            >
                                ID
                            </Link>
                            <span className="opacity-30">|</span>
                            <Link
                                href={switchLocaleUrl('en')}
                                className={
                                    locale === 'en'
                                        ? 'underline underline-offset-4'
                                        : 'opacity-55 hover:opacity-100'
                                }
                            >
                                EN
                            </Link>
                        </div>

                        <button
                            type="button"
                            onClick={() => setSearchOpen(true)}
                            aria-label={
                                locale === 'en' ? 'Search' : 'Cari Produk'
                            }
                            className="p-1 transition-opacity hover:opacity-70 focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none"
                        >
                            <Search className="h-5 w-5" strokeWidth={1.75} />
                        </button>

                        <Link
                            href={auth.user ? `/${locale}/account` : '/login'}
                            aria-label={locale === 'en' ? 'Account' : 'Akun'}
                            className="relative p-1 transition-opacity hover:opacity-70 focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none"
                        >
                            <User className="h-5 w-5" strokeWidth={1.75} />
                            {auth.user && (
                                <span className="absolute top-0.5 right-0.5 h-1.5 w-1.5 rounded-full bg-emerald-500" />
                            )}
                        </Link>

                        <Link
                            href={
                                auth.user
                                    ? `/${locale}/account/wishlist`
                                    : '/login'
                            }
                            aria-label="Wishlist"
                            className="hidden p-1 transition-opacity hover:opacity-70 focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none sm:inline-flex"
                        >
                            <Heart className="h-5 w-5" strokeWidth={1.75} />
                        </Link>

                        {isCartOrCheckoutPage ? (
                            <Link
                                href={`/${locale}/cart`}
                                aria-label={
                                    locale === 'en'
                                        ? 'Cart'
                                        : 'Keranjang Belanja'
                                }
                                className="relative flex items-center p-1 transition-opacity hover:opacity-70 focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none"
                            >
                                <ShoppingBag
                                    className="h-5 w-5"
                                    strokeWidth={1.6}
                                />
                                {cartCount > 0 && (
                                    <span
                                        className={`absolute -top-1 -right-1 flex h-4.5 min-w-4.5 items-center justify-center rounded-full px-1 text-[10px] font-bold ${
                                            useTransparentHeroHeader
                                                ? 'bg-white text-karima-brand'
                                                : 'bg-karima-brand text-white'
                                        }`}
                                    >
                                        {cartCount}
                                    </span>
                                )}
                            </Link>
                        ) : (
                            <button
                                type="button"
                                onClick={() => {
                                    setJustAddedVariantId(null);
                                    setCartDrawerOpen(true);
                                }}
                                aria-label={
                                    locale === 'en'
                                        ? 'Open shopping bag'
                                        : 'Buka keranjang belanja'
                                }
                                className="relative flex cursor-pointer items-center p-1 transition-opacity hover:opacity-70 focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none"
                            >
                                <ShoppingBag
                                    className="h-5 w-5"
                                    strokeWidth={1.6}
                                />
                                {cartCount > 0 && (
                                    <span
                                        className={`absolute -top-1 -right-1 flex h-4.5 min-w-4.5 items-center justify-center rounded-full px-1 text-[10px] font-bold ${
                                            useTransparentHeroHeader
                                                ? 'bg-white text-karima-brand'
                                                : 'bg-karima-brand text-white'
                                        }`}
                                    >
                                        {cartCount}
                                    </span>
                                )}
                            </button>
                        )}

                        <button
                            type="button"
                            onClick={() => setMobileMenuOpen((prev) => !prev)}
                            className="p-1 focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none lg:hidden"
                            aria-label="Toggle Menu"
                            aria-expanded={mobileMenuOpen}
                        >
                            {mobileMenuOpen ? (
                                <X className="h-6 w-6 text-karima-brand" />
                            ) : (
                                <Menu className="h-6 w-6" />
                            )}
                        </button>
                    </div>
                </div>
            </header>

            {/* Full-Screen Off-Canvas Warm Linen Mobile Menu */}
            {mobileMenuOpen && (
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-label="Mobile Navigation"
                    className="fixed inset-0 z-50 flex flex-col bg-karima-base lg:hidden"
                >
                    <div className="flex items-center justify-between border-b border-karima-brand/10 px-6 py-4">
                        <img
                            src={
                                siteSettings.logo_url ||
                                '/images/logo/logo_karima_brown.svg'
                            }
                            alt={storeName}
                            className="h-6 w-auto"
                        />
                        <button
                            type="button"
                            onClick={() => setMobileMenuOpen(false)}
                            aria-label="Close Menu"
                            className="flex h-10 w-10 items-center justify-center text-karima-brand"
                        >
                            <X className="h-6 w-6" />
                        </button>
                    </div>

                    <div className="flex flex-1 flex-col gap-7 overflow-y-auto px-8 pt-8 pb-10">
                        <nav className="flex flex-col gap-5">
                            {hasActiveFlashSale && (
                                <Link
                                    href={`/${locale}/flash-sale`}
                                    onClick={() => setMobileMenuOpen(false)}
                                    className="inline-flex items-center gap-2 font-serif text-3xl text-karima-sale"
                                >
                                    <Zap className="h-6 w-6 fill-current" />
                                    Flash Sale
                                </Link>
                            )}

                            <Link
                                href={`/${locale}/highlights`}
                                onClick={() => setMobileMenuOpen(false)}
                                className="flex items-center justify-between font-serif text-3xl text-karima-brand hover:text-karima-gold"
                            >
                                <span>
                                    {locale === 'en'
                                        ? 'New Arrivals'
                                        : 'Koleksi Pilihan'}
                                </span>
                                <ArrowRight
                                    className="h-5 w-5 text-karima-gold"
                                    strokeWidth={1}
                                />
                            </Link>

                            <div>
                                <button
                                    type="button"
                                    onClick={() =>
                                        setMobileCategoriesOpen((prev) => !prev)
                                    }
                                    aria-expanded={mobileCategoriesOpen}
                                    className="flex w-full items-center justify-between font-serif text-3xl text-karima-brand"
                                >
                                    <span>
                                        {locale === 'en'
                                            ? 'Collections'
                                            : 'Koleksi'}
                                    </span>
                                    <ChevronDown
                                        className={`h-5 w-5 text-karima-gold transition-transform duration-300 ${
                                            mobileCategoriesOpen
                                                ? 'rotate-180'
                                                : ''
                                        }`}
                                        strokeWidth={1.25}
                                    />
                                </button>
                                {mobileCategoriesOpen && (
                                    <div className="mt-4 flex flex-col gap-3 pl-4">
                                        <Link
                                            href={`/${locale}/collections/all`}
                                            onClick={() =>
                                                setMobileMenuOpen(false)
                                            }
                                            className="font-serif text-xl text-karima-brand/85 hover:text-karima-gold"
                                        >
                                            {locale === 'en'
                                                ? 'Shop All'
                                                : 'Semua Koleksi'}
                                        </Link>
                                        {navCollections.map((col) => (
                                            <Link
                                                key={col.id}
                                                href={`/${locale}/collections/${col.slug}`}
                                                onClick={() =>
                                                    setMobileMenuOpen(false)
                                                }
                                                className="font-serif text-xl text-karima-brand/80 hover:text-karima-gold"
                                            >
                                                {col.name}
                                            </Link>
                                        ))}
                                    </div>
                                )}
                            </div>

                            <Link
                                href={`/${locale}/blog`}
                                onClick={() => setMobileMenuOpen(false)}
                                className="font-serif text-3xl text-karima-brand hover:text-karima-gold"
                            >
                                Journal
                            </Link>

                            <Link
                                href={`/${locale}/about`}
                                onClick={() => setMobileMenuOpen(false)}
                                className="font-serif text-3xl text-karima-brand hover:text-karima-gold"
                            >
                                {locale === 'en' ? 'Our Story' : 'Tentang Kami'}
                            </Link>

                            <Link
                                href={`/${locale}/contact`}
                                onClick={() => setMobileMenuOpen(false)}
                                className="font-serif text-3xl text-karima-brand hover:text-karima-gold"
                            >
                                {locale === 'en' ? 'Contact' : 'Kontak'}
                            </Link>
                        </nav>

                        <div className="mt-auto space-y-4 border-t border-karima-brand/15 pt-6">
                            <div className="flex gap-5 text-xs font-medium tracking-[0.2em] text-karima-ink/75 uppercase">
                                <Link
                                    href={
                                        auth.user
                                            ? `/${locale}/account`
                                            : '/login'
                                    }
                                    onClick={() => setMobileMenuOpen(false)}
                                >
                                    {locale === 'en'
                                        ? 'My Account'
                                        : 'Akun Saya'}
                                </Link>
                                <Link
                                    href={
                                        auth.user
                                            ? `/${locale}/account/wishlist`
                                            : '/login'
                                    }
                                    onClick={() => setMobileMenuOpen(false)}
                                >
                                    Wishlist
                                </Link>
                            </div>
                            <div className="flex items-center gap-3 text-xs font-semibold tracking-widest uppercase">
                                <Link
                                    href={switchLocaleUrl(otherLocale)}
                                    onClick={() => setMobileMenuOpen(false)}
                                    className="border border-karima-brand/30 px-3 py-1.5 text-karima-brand"
                                >
                                    {locale === 'en'
                                        ? 'Switch to Bahasa Indonesia (ID)'
                                        : 'Switch to English (EN)'}
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {/* Editorial Full-Screen Search Overlay */}
            {searchOpen && (
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-label={
                        locale === 'en' ? 'Search products' : 'Cari produk'
                    }
                    className="fixed inset-0 z-50 flex flex-col bg-white/98 p-6 backdrop-blur-xl md:p-12"
                >
                    <div className="flex justify-end">
                        <button
                            type="button"
                            onClick={() => setSearchOpen(false)}
                            aria-label="Close search"
                            className="flex h-12 w-12 items-center justify-center rounded-full bg-karima-brand/5 text-karima-brand transition-transform hover:rotate-90"
                        >
                            <X className="h-6 w-6" strokeWidth={1.25} />
                        </button>
                    </div>
                    <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col justify-start pt-[12vh]">
                        <form
                            onSubmit={handleOverlaySearch}
                            className="flex items-center border-b border-karima-brand/30 pb-3"
                        >
                            <Search
                                className="mr-3 h-5 w-5 text-karima-accent"
                                strokeWidth={1.5}
                            />
                            <input
                                type="search"
                                autoFocus
                                value={searchTerm}
                                onChange={(e) => setSearchTerm(e.target.value)}
                                placeholder={
                                    locale === 'en'
                                        ? 'Search abaya, dress, khimar, or SKU...'
                                        : 'Cari abaya, gamis, khimar, atau SKU...'
                                }
                                className="w-full border-none bg-transparent font-serif text-xl text-karima-brand placeholder:text-karima-ink/35 focus:outline-none md:text-3xl"
                            />
                            <button
                                type="submit"
                                className="ml-4 shrink-0 text-xs font-semibold tracking-[0.2em] text-karima-brand uppercase hover:text-karima-gold"
                            >
                                {locale === 'en' ? 'Search' : 'Cari'}
                            </button>
                        </form>
                        <p className="mt-6 text-center text-[11px] font-medium tracking-[0.35em] text-karima-ink/45 uppercase">
                            {locale === 'en'
                                ? 'Press ESC to close'
                                : 'Tekan ESC untuk menutup'}
                        </p>
                    </div>
                </div>
            )}

            {/* Editorial Floating Flash Notifications (Zero Layout Shift) */}
            <FlashToast success={flash.success} error={flash.error} />

            {/* Slide-Over Karima Cart Drawer */}
            {hasOpenedCartDrawer && (
                <Suspense fallback={null}>
                    <CartDrawer
                        open={cartDrawerOpen}
                        onClose={() => {
                            setCartDrawerOpen(false);
                            setJustAddedVariantId(null);
                        }}
                        cart={
                            cartDrawer ?? {
                                item_count: cartCount,
                                subtotal: 0,
                                discount_total: 0,
                                estimated_total: 0,
                                coupon_code: null,
                                items: [],
                            }
                        }
                        locale={locale}
                        justAddedVariantId={justAddedVariantId}
                        editable={!isCartOrCheckoutPage}
                    />
                </Suspense>
            )}

            {/* Main Content */}
            <main className="flex-1">{children}</main>

            {/* Brand Craftsmanship & Trust Strip + Luxury Deep-Burgundy Karima Footer */}
            <div className="mt-20">
                <FeaturesBar locale={locale} />

                <footer className="relative overflow-hidden bg-karima-brand pt-20 pb-12 text-karima-base lg:pt-24">
                    <div className="mx-auto max-w-7xl px-4 lg:px-6">
                        <div className="mb-12 grid grid-cols-1 gap-y-10 lg:mb-20 lg:grid-cols-12 lg:gap-x-16">
                            {/* Brand Column */}
                            <div className="space-y-8 lg:col-span-4">
                                <img
                                    src={
                                        siteSettings.footer_logo_url ||
                                        siteSettings.logo_url ||
                                        '/images/logo/logo_karima_white.svg'
                                    }
                                    alt={storeName}
                                    width={128}
                                    height={32}
                                    className="h-10 w-auto"
                                />
                                <p className="max-w-xs text-sm leading-relaxed font-medium text-white">
                                    {siteSettings.store_tagline}
                                </p>

                                <div className="space-y-2">
                                    <h3 className="text-xs font-medium tracking-[0.2em] text-karima-gold uppercase">
                                        {locale === 'en'
                                            ? 'Location'
                                            : 'Lokasi'}
                                    </h3>
                                    <p className="text-xs font-light tracking-widest text-white uppercase">
                                        {siteSettings.store_address ||
                                            'Jakarta, Indonesia'}
                                    </p>
                                    {siteSettings.cs_hours && (
                                        <p className="text-xs font-light text-karima-base/75">
                                            {locale === 'en'
                                                ? 'CS Hours: '
                                                : 'Jam CS: '}
                                            {siteSettings.cs_hours}
                                        </p>
                                    )}
                                </div>

                                {socialLinks.length > 0 && (
                                    <div className="space-y-3">
                                        <h3 className="text-xs font-medium tracking-[0.2em] text-karima-gold uppercase">
                                            {locale === 'en'
                                                ? 'Connect With Us'
                                                : 'Terhubung Dengan Kami'}
                                        </h3>
                                        <div className="flex flex-wrap gap-4 pt-1 text-xs font-medium tracking-widest text-white uppercase">
                                            {socialLinks.map((social) => (
                                                <a
                                                    key={social.label}
                                                    href={social.href}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="transition-colors hover:text-white"
                                                >
                                                    {social.label}
                                                </a>
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </div>

                            {/* Link Columns (Collapsible on Mobile, 3-Column Grid on Desktop) */}
                            <div className="grid grid-cols-1 lg:col-span-8 lg:grid-cols-3 lg:gap-x-10">
                                <div>
                                    <FooterAccordion
                                        title={
                                            locale === 'en'
                                                ? 'Information'
                                                : 'Informasi'
                                        }
                                        links={infoLinks}
                                    />
                                </div>

                                <div className="lg:space-y-8">
                                    <FooterAccordion
                                        title={
                                            locale === 'en'
                                                ? 'Customer Support'
                                                : 'Layanan Pelanggan'
                                        }
                                        links={supportLinks}
                                    />
                                    <FooterAccordion
                                        title={
                                            locale === 'en'
                                                ? 'Shipping Carriers'
                                                : 'Ekspedisi'
                                        }
                                    >
                                        <div className="flex flex-wrap items-center gap-5 pt-1">
                                            <img
                                                src="/images/couriers/jne.svg"
                                                alt="JNE"
                                                width={54}
                                                height={20}
                                                loading="lazy"
                                                className="h-5 w-auto object-contain opacity-90"
                                            />
                                            <img
                                                src="/images/couriers/jnt.svg"
                                                alt="J&T Express"
                                                width={42}
                                                height={20}
                                                loading="lazy"
                                                className="h-5 w-auto object-contain opacity-90"
                                            />
                                        </div>
                                    </FooterAccordion>
                                </div>

                                <div className="lg:space-y-8">
                                    <FooterAccordion
                                        title={
                                            locale === 'en'
                                                ? 'Legal'
                                                : 'Ketentuan'
                                        }
                                        links={legalLinks}
                                    />
                                    <FooterAccordion
                                        title={
                                            locale === 'en'
                                                ? 'Payment Method'
                                                : 'Pembayaran'
                                        }
                                    >
                                        <div className="flex flex-wrap items-center gap-3 pt-1">
                                            <img
                                                src="/images/banks/bsi_va.svg"
                                                alt="Bank Syariah Indonesia"
                                                width={80}
                                                height={24}
                                                loading="lazy"
                                                className="h-6 w-auto opacity-95"
                                            />
                                        </div>
                                    </FooterAccordion>
                                </div>
                            </div>
                        </div>

                        {/* Bottom Copyright Bar */}
                        <div className="flex flex-col items-center justify-between gap-4 border-t border-white/10 pt-8 text-[11px] tracking-[0.2em] text-karima-gold/80 uppercase sm:flex-row">
                            <p>
                                &copy; {new Date().getFullYear()}{' '}
                                {storeName.toUpperCase()}. ALL RIGHTS RESERVED.
                            </p>
                            <p className="text-karima-gold/80">
                                {locale === 'en'
                                    ? 'Timeless Modest Fashion'
                                    : 'Busana Syari Elegan'}
                            </p>
                        </div>
                    </div>
                </footer>
            </div>

            {activePopupBanner && (
                <Suspense fallback={null}>
                    <PopupBannerModal
                        key={activePopupBanner.id}
                        banner={activePopupBanner}
                        locale={locale}
                    />
                </Suspense>
            )}
        </div>
    );
}
