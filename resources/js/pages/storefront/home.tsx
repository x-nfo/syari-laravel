import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowUpRight, Mail, Zap } from 'lucide-react';
import type { FormEvent } from 'react';
import {
    CollectionCard,
    type CollectionCardItem,
} from '@/components/storefront/collection-card';
import { CountdownTimer } from '@/components/storefront/countdown-timer';
import { Hero } from '@/components/storefront/hero';
import { type ProductCardItem } from '@/components/storefront/price-display';
import { ProductCard } from '@/components/storefront/product-card';
import { type StorefrontSharedProps } from '@/layouts/storefront-layout';

interface FlashSaleData {
    id: number;
    name: string;
    badge: string;
    description: string | null;
    formatted_value: string;
    ends_at: string | null;
    usage_count: number;
    usage_limit: number | null;
    remaining_quota: number | null;
    products: ProductCardItem[];
}

interface UpcomingFlashSaleData {
    id: number;
    name: string;
    badge: string;
    description: string | null;
    formatted_value: string;
    starts_at: string | null;
    ends_at: string | null;
}

interface PromoBannerItem {
    id: number;
    image_url: string;
    title: string | null;
    description: string | null;
    link_url: string | null;
}

interface LatestArticleItem {
    id: number;
    slug: string;
    title: string;
    excerpt: string | null;
    featured_image: string | null;
    published_at: string | null;
}

interface HomeProps {
    heroBanners: Array<{
        id: number;
        image_url: string;
        mobile_image_url: string;
        video_url: string;
        mobile_video_url: string;
        headline: string;
        subtitle: string;
        cta_text: string;
        cta_link: string;
    }>;
    promoBanners?: PromoBannerItem[];
    flashSale?: FlashSaleData | null;
    upcomingFlashSale?: UpcomingFlashSaleData | null;
    featuredCollections: CollectionCardItem[];
    featuredProducts: ProductCardItem[];
    latestArticles: LatestArticleItem[];
}

function resolveStorefrontUrl(
    raw: string | null | undefined,
    locale: string,
): string {
    if (!raw || raw.trim() === '') {
        return `/${locale}/collections/all`;
    }
    const trimmed = raw.trim();
    if (/^https?:\/\//i.test(trimmed) || /^\/(id|en)(\/|$)/.test(trimmed)) {
        return trimmed;
    }

    return `/${locale}${trimmed.startsWith('/') ? trimmed : `/${trimmed}`}`;
}

export default function Home({
    heroBanners,
    promoBanners = [],
    flashSale = null,
    upcomingFlashSale = null,
    featuredCollections,
    featuredProducts,
    latestArticles,
}: HomeProps) {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const primaryHero = heroBanners[0];
    const hasHeroMedia = Boolean(
        primaryHero?.video_url ||
        primaryHero?.image_url ||
        primaryHero?.mobile_video_url ||
        primaryHero?.mobile_image_url,
    );
    const heroSubtitle = primaryHero?.subtitle || undefined;
    const heroTitle =
        primaryHero?.headline ||
        (hasHeroMedia
            ? undefined
            : locale === 'en'
              ? 'Graceful Elegance'
              : 'Keanggunan Syari');
    const heroDescription =
        !primaryHero?.headline && !hasHeroMedia
            ? locale === 'en'
                ? 'Discover timeless dresses, abayas, and khimars crafted from breathable premium fabrics.'
                : 'Temukan koleksi gamis, abaya, dan khimar berbahan premium yang nyaman untuk keseharian maupun momen istimewa.'
            : undefined;
    const heroCtaText = primaryHero?.cta_text || undefined;
    const heroCtaLink = primaryHero?.cta_text
        ? resolveStorefrontUrl(primaryHero?.cta_link, locale)
        : undefined;
    const newsletterForm = useForm({ email: '' });

    function submitNewsletter(e: FormEvent) {
        e.preventDefault();
        newsletterForm.post('/api/newsletter', {
            preserveScroll: true,
            onSuccess: () => newsletterForm.reset(),
        });
    }

    return (
        <div>
            <Head
                title={
                    locale === 'en'
                        ? 'Karima Syari — Modest Fashion'
                        : 'Karima Syari — Busana Syari Elegan'
                }
            />

            {/* 1. Fullscreen Editorial Hero */}
            <Hero
                variant="fullscreen"
                subtitle={heroSubtitle}
                title={heroTitle}
                description={heroDescription}
                imageUrl={primaryHero?.image_url}
                mobileImageUrl={
                    primaryHero?.mobile_image_url || primaryHero?.image_url
                }
                videoUrl={primaryHero?.video_url}
                mobileVideoUrl={
                    primaryHero?.mobile_video_url || primaryHero?.video_url
                }
                imageAlt={primaryHero?.headline || 'Karima Syari'}
                ctaText={heroCtaText}
                ctaLink={heroCtaLink}
            />

            {/* 2. Active Flash Sale Section */}
            {flashSale && flashSale.products.length > 0 && (
                <section className="mx-auto max-w-7xl px-4 pt-16 lg:px-8 lg:pt-24">
                    <div className="overflow-hidden border border-karima-brand/15 bg-karima-brand p-6 text-karima-base shadow-sm md:p-10">
                        <div className="flex flex-col justify-between gap-6 md:flex-row md:items-center">
                            <div>
                                <span className="inline-flex items-center gap-1.5 border border-karima-gold/40 bg-white/10 px-3 py-1 text-[10px] font-semibold tracking-[0.25em] text-karima-gold uppercase">
                                    <Zap className="h-3.5 w-3.5 fill-current" />
                                    {flashSale.badge} &bull;{' '}
                                    {flashSale.formatted_value}
                                </span>
                                <h2 className="mt-4 font-serif text-3xl text-[#edd3db] md:text-4xl">
                                    {flashSale.name}
                                </h2>
                                {flashSale.description && (
                                    <p className="mt-2 max-w-xl text-sm font-light text-karima-base/80">
                                        {flashSale.description}
                                    </p>
                                )}
                            </div>

                            <div className="flex flex-col items-start gap-3 md:items-end">
                                {flashSale.ends_at && (
                                    <div className="flex flex-col items-start gap-1.5 md:items-end">
                                        <span className="text-[10px] font-medium tracking-[0.25em] text-karima-gold uppercase">
                                            {locale === 'en'
                                                ? 'Ends in'
                                                : 'Berakhir dalam'}
                                        </span>
                                        <CountdownTimer
                                            targetDate={flashSale.ends_at}
                                            locale={locale}
                                            variant="blocks"
                                            tone="light"
                                        />
                                    </div>
                                )}
                                <Link
                                    href={`/${locale}/flash-sale`}
                                    className="inline-flex items-center gap-1.5 text-[11px] font-semibold tracking-[0.25em] text-karima-gold uppercase hover:text-[#edd3db]"
                                >
                                    <span>
                                        {locale === 'en'
                                            ? 'View All Flash Sale'
                                            : 'Lihat Semua Flash Sale'}
                                    </span>
                                    <ArrowUpRight className="h-3.5 w-3.5" />
                                </Link>
                            </div>
                        </div>

                        {flashSale.usage_limit !== null &&
                            flashSale.remaining_quota !== null && (
                                <div className="mt-6 max-w-md">
                                    <div className="flex justify-between text-xs text-karima-base/85">
                                        <span>
                                            {locale === 'en'
                                                ? `Claimed ${flashSale.usage_count} of ${flashSale.usage_limit}`
                                                : `Terpakai ${flashSale.usage_count} dari ${flashSale.usage_limit} kuota`}
                                        </span>
                                        <span className="font-semibold text-karima-gold">
                                            {locale === 'en'
                                                ? `${flashSale.remaining_quota} left`
                                                : `Sisa ${flashSale.remaining_quota}`}
                                        </span>
                                    </div>
                                    <div className="mt-1.5 h-1.5 w-full overflow-hidden bg-white/20">
                                        <div
                                            className="h-full bg-karima-gold transition-all"
                                            style={{
                                                width: `${Math.min(100, Math.max(6, Math.round((flashSale.usage_count / Math.max(1, flashSale.usage_limit)) * 100)))}%`,
                                            }}
                                        />
                                    </div>
                                </div>
                            )}
                    </div>

                    <div className="mt-8 grid grid-cols-2 gap-x-4 gap-y-12 md:gap-x-8 lg:grid-cols-4">
                        {flashSale.products.map((product, index) => (
                            <ProductCard
                                key={product.id}
                                product={product}
                                locale={locale}
                                headingLevel="h3"
                                priority={index < 4}
                            />
                        ))}
                    </div>
                </section>
            )}

            {/* Upcoming Flash Sale Teaser */}
            {!flashSale && upcomingFlashSale && upcomingFlashSale.starts_at && (
                <section className="mx-auto max-w-7xl px-4 pt-14 lg:px-8">
                    <div className="flex flex-col justify-between gap-4 border border-karima-brand/15 bg-karima-base/60 p-6 md:flex-row md:items-center md:p-8">
                        <div>
                            <p className="inline-flex items-center gap-1.5 text-[11px] font-semibold tracking-[0.25em] text-karima-sale uppercase">
                                <Zap className="h-3.5 w-3.5 fill-current" />
                                {locale === 'en'
                                    ? 'Upcoming Flash Sale'
                                    : 'Flash Sale Segera Hadir'}
                            </p>
                            <h2 className="mt-2 font-serif text-2xl text-karima-brand md:text-3xl">
                                {upcomingFlashSale.name} (
                                {upcomingFlashSale.formatted_value})
                            </h2>
                        </div>
                        <div className="flex flex-wrap items-center gap-5">
                            <div className="flex flex-col items-start gap-1 md:items-end">
                                <span className="text-[10px] font-medium tracking-[0.25em] text-karima-ink/65 uppercase">
                                    {locale === 'en'
                                        ? 'Starts in'
                                        : 'Dimulai dalam'}
                                </span>
                                <CountdownTimer
                                    targetDate={upcomingFlashSale.starts_at}
                                    locale={locale}
                                    variant="blocks"
                                    tone="dark"
                                />
                            </div>
                            <Link
                                href={`/${locale}/flash-sale`}
                                className="border border-karima-brand px-5 py-2.5 text-[11px] font-semibold tracking-[0.25em] text-karima-brand uppercase transition hover:bg-karima-brand hover:text-[#edd3db]"
                            >
                                {locale === 'en' ? 'Schedule' : 'Lihat Jadwal'}
                            </Link>
                        </div>
                    </div>
                </section>
            )}

            {/* 3. New Arrivals — Editorial "The Essentials." */}
            <section className="bg-karima-base py-16 lg:py-24">
                <div className="mx-auto max-w-7xl px-4 lg:px-8">
                    <div className="mb-12 flex flex-col items-center text-center lg:mb-20">
                        <span className="mb-3 block text-[11px] font-medium tracking-[0.4em] text-karima-accent uppercase">
                            {locale === 'en'
                                ? 'New Arrivals'
                                : 'Koleksi Terbaru'}
                        </span>
                        <h2 className="font-serif text-4xl leading-none font-normal text-karima-brand md:text-6xl">
                            {locale === 'en' ? (
                                <>
                                    The{' '}
                                    <span className="opacity-70">
                                        Essentials.
                                    </span>
                                </>
                            ) : (
                                <>
                                    Pilihan{' '}
                                    <span className="opacity-70">Terbaru.</span>
                                </>
                            )}
                        </h2>
                    </div>

                    <div className="grid grid-cols-2 gap-x-4 gap-y-12 md:gap-x-8 md:gap-y-16 lg:grid-cols-4">
                        {featuredProducts.map((product, index) => (
                            <ProductCard
                                key={product.id}
                                product={product}
                                locale={locale}
                                headingLevel="h3"
                                priority={index < 4}
                            />
                        ))}
                    </div>

                    <div className="mt-16 text-center lg:mt-24">
                        <Link
                            href={`/${locale}/collections/all`}
                            className="group inline-flex items-center gap-3 border-b border-karima-brand/30 pb-1.5 text-[11px] font-semibold tracking-[0.3em] text-karima-brand uppercase transition-colors hover:border-karima-gold hover:text-karima-gold"
                        >
                            <span>
                                {locale === 'en'
                                    ? 'View Full Collection'
                                    : 'Lihat Semua Koleksi'}
                            </span>
                            <ArrowUpRight className="h-4 w-4 transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5" />
                        </Link>
                    </div>
                </div>
            </section>

            {/* 4. Curated Collections (Full-Bleed Editorial Strip) */}
            {featuredCollections.length > 0 && (
                <section className="bg-karima-base">
                    <div className="flex flex-col items-center border-t border-b border-karima-brand/10 px-4 py-14 text-center lg:py-20">
                        <span className="mb-3 block text-[11px] font-medium tracking-[0.4em] text-karima-accent uppercase">
                            {locale === 'en' ? 'Explore' : 'Jelajahi'}
                        </span>
                        <h2 className="font-serif text-4xl font-normal tracking-tight text-karima-brand md:text-6xl">
                            {locale === 'en'
                                ? 'Curated Collections'
                                : 'Koleksi Pilihan'}
                        </h2>
                    </div>

                    <div className="no-scrollbar flex w-full snap-x snap-mandatory gap-4 overflow-x-auto scroll-smooth px-4 pt-6 md:grid md:grid-cols-2 md:gap-0 md:px-0 md:pt-0 lg:grid-cols-4">
                        {featuredCollections.map((col) => (
                            <div
                                key={col.id}
                                className="w-[82vw] shrink-0 snap-start sm:w-[48vw] md:w-auto"
                            >
                                <CollectionCard
                                    collection={col}
                                    locale={locale}
                                />
                            </div>
                        ))}
                    </div>
                </section>
            )}

            {/* 5. Scheduled Editorial Promo Banners */}
            {promoBanners.length > 0 && (
                <section className="mx-auto max-w-7xl px-4 pt-16 lg:px-8 lg:pt-20">
                    <div
                        className={`grid gap-6 ${
                            promoBanners.length === 1
                                ? 'grid-cols-1'
                                : 'md:grid-cols-2'
                        }`}
                    >
                        {promoBanners.map((banner) => {
                            const href = banner.link_url
                                ? resolveStorefrontUrl(banner.link_url, locale)
                                : null;
                            const isExternal = Boolean(
                                href && /^https?:\/\//i.test(href),
                            );

                            const inner = (
                                <div className="group overflow-hidden border border-karima-brand/10 bg-karima-base/30 transition-all duration-500 hover:shadow-xl">
                                    <div className="w-full overflow-hidden bg-karima-base">
                                        {banner.image_url ? (
                                            <img
                                                src={banner.image_url}
                                                alt={banner.title ?? ''}
                                                loading="lazy"
                                                decoding="async"
                                                className="block h-auto w-full transition-transform duration-700 group-hover:scale-105"
                                            />
                                        ) : (
                                            <div className="flex items-center justify-center py-16 font-serif text-xl text-karima-brand/40">
                                                {banner.title}
                                            </div>
                                        )}
                                    </div>
                                    {banner.title && (
                                        <div className="p-6">
                                            <h2 className="font-serif text-2xl text-karima-brand transition-colors group-hover:text-karima-gold">
                                                {banner.title}
                                            </h2>
                                            {banner.description && (
                                                <p className="mt-1.5 text-sm font-light text-karima-ink/75">
                                                    {banner.description}
                                                </p>
                                            )}
                                        </div>
                                    )}
                                </div>
                            );

                            if (!href) {
                                return <div key={banner.id}>{inner}</div>;
                            }

                            return isExternal ? (
                                <a
                                    key={banner.id}
                                    href={href}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    {inner}
                                </a>
                            ) : (
                                <Link key={banner.id} href={href}>
                                    {inner}
                                </Link>
                            );
                        })}
                    </div>
                </section>
            )}

            {/* 6. Latest Journal Articles */}
            {latestArticles.length > 0 && (
                <section className="bg-karima-base py-16 lg:py-24">
                    <div className="mx-auto max-w-7xl px-4 lg:px-8">
                        <div className="mb-10 flex flex-col items-center text-center lg:mb-14">
                            <span className="mb-3 block text-[11px] font-medium tracking-[0.4em] text-karima-accent uppercase">
                                {locale === 'en' ? 'Journal' : 'Jurnal'}
                            </span>
                            <h2 className="font-serif text-4xl font-normal text-karima-brand md:text-5xl">
                                {locale === 'en'
                                    ? 'Latest Articles'
                                    : 'Artikel Terbaru'}
                            </h2>
                        </div>

                        <div className="grid gap-8 md:grid-cols-3">
                            {latestArticles.map((article) => (
                                <Link
                                    key={article.id}
                                    href={`/${locale}/blog/${article.slug}`}
                                    className="group block"
                                >
                                    <div className="aspect-[16/10] w-full overflow-hidden bg-karima-base">
                                        {article.featured_image ? (
                                            <img
                                                src={article.featured_image}
                                                alt={article.title}
                                                loading="lazy"
                                                decoding="async"
                                                className="h-full w-full object-cover transition-transform duration-700 group-hover:scale-105"
                                            />
                                        ) : (
                                            <div className="flex h-full items-center justify-center font-serif text-lg text-karima-brand/40">
                                                {article.title}
                                            </div>
                                        )}
                                    </div>
                                    <div className="pt-5">
                                        {article.published_at && (
                                            <p className="text-[11px] font-medium tracking-[0.25em] text-karima-ink/50 uppercase">
                                                {article.published_at}
                                            </p>
                                        )}
                                        <h3 className="mt-2 font-serif text-xl text-karima-brand transition-colors group-hover:text-karima-gold">
                                            {article.title}
                                        </h3>
                                        {article.excerpt && (
                                            <p className="mt-2 line-clamp-3 text-sm font-light text-karima-ink/75">
                                                {article.excerpt}
                                            </p>
                                        )}
                                    </div>
                                </Link>
                            ))}
                        </div>

                        <div className="mt-12 text-center lg:mt-16">
                            <Link
                                href={`/${locale}/blog`}
                                className="group inline-flex items-center gap-3 border-b border-karima-brand/30 pb-1.5 text-[11px] font-semibold tracking-[0.3em] text-karima-brand uppercase transition-colors hover:border-karima-gold hover:text-karima-gold"
                            >
                                <span>
                                    {locale === 'en'
                                        ? 'View All Articles'
                                        : 'Lihat Semua Artikel'}
                                </span>
                                <ArrowUpRight className="h-4 w-4 transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5" />
                            </Link>
                        </div>
                    </div>
                </section>
            )}

            {/* 7. The Inner Circle Newsletter */}
            <section className="bg-karima-base px-6 py-20 md:py-28">
                <div className="mx-auto flex max-w-xl flex-col items-center text-center">
                    <div className="mb-6 text-karima-brand">
                        <Mail className="h-6 w-6" strokeWidth={1} />
                    </div>
                    <h2 className="font-serif text-3xl text-karima-brand md:text-5xl">
                        {locale === 'en'
                            ? 'The Inner Circle'
                            : 'Sahabat Karima'}
                    </h2>
                    <p className="mt-4 mb-10 text-xs font-light tracking-[0.25em] text-karima-ink/60 uppercase">
                        {locale === 'en'
                            ? 'Early access to limited textile drops & exclusive offers.'
                            : 'Akses awal koleksi terbatas dan penawaran eksklusif.'}
                    </p>

                    <form
                        onSubmit={submitNewsletter}
                        className="relative flex w-full max-w-md items-center border-b border-karima-brand/30 focus-within:border-karima-brand"
                    >
                        <input
                            type="email"
                            required
                            value={newsletterForm.data.email}
                            onChange={(e) =>
                                newsletterForm.setData('email', e.target.value)
                            }
                            placeholder={
                                locale === 'en'
                                    ? 'Enter your email address'
                                    : 'Masukkan alamat email Anda'
                            }
                            aria-label="Email newsletter"
                            className="w-full border-none bg-transparent py-3.5 pr-20 text-sm font-light text-karima-ink placeholder:text-karima-ink/45 focus:outline-none"
                        />
                        <button
                            type="submit"
                            disabled={newsletterForm.processing}
                            className="absolute right-0 py-2 text-[11px] font-bold tracking-[0.25em] text-karima-brand uppercase transition-colors hover:text-karima-gold disabled:opacity-50"
                        >
                            {newsletterForm.processing
                                ? '...'
                                : locale === 'en'
                                  ? 'Join'
                                  : 'Daftar'}
                        </button>
                    </form>
                </div>
            </section>
        </div>
    );
}
