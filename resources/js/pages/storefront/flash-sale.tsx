import { Head, Link, usePage } from '@inertiajs/react';
import { Clock, Zap } from 'lucide-react';
import { CountdownTimer } from '@/components/storefront/countdown-timer';
import { type ProductCardItem } from '@/components/storefront/price-display';
import { ProductCard } from '@/components/storefront/product-card';
import { type StorefrontSharedProps } from '@/layouts/storefront-layout';

interface ActiveFlashSaleSession {
    id: number;
    name: string;
    badge: string;
    description: string | null;
    formatted_value: string;
    starts_at: string | null;
    ends_at: string | null;
    usage_count: number;
    usage_limit: number | null;
    remaining_quota: number | null;
    products: ProductCardItem[];
}

interface UpcomingFlashSaleSession {
    id: number;
    name: string;
    badge: string;
    description: string | null;
    formatted_value: string;
    starts_at: string | null;
    ends_at: string | null;
    usage_limit: number | null;
}

interface FlashSalePageProps {
    activeSessions: ActiveFlashSaleSession[];
    upcomingSessions: UpcomingFlashSaleSession[];
}

export default function FlashSalePage({
    activeSessions,
    upcomingSessions,
}: FlashSalePageProps) {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const hasAnything =
        activeSessions.length > 0 || upcomingSessions.length > 0;

    return (
        <>
            <Head
                title={
                    locale === 'en'
                        ? 'Flash Sale — Karima Syari'
                        : 'Flash Sale — Karima Syari'
                }
            />

            <div className="mx-auto max-w-7xl px-4 py-12 lg:px-8">
                <div className="border-b border-karima-base pb-6">
                    <p className="inline-flex items-center gap-1.5 text-xs font-semibold tracking-[0.2em] text-rose-700 uppercase">
                        <Zap className="h-3.5 w-3.5 fill-current" />
                        Karima Flash Sale
                    </p>
                    <h1 className="mt-2 font-serif text-3xl text-karima-brand md:text-4xl">
                        {locale === 'en'
                            ? 'Limited-Time Flash Deals'
                            : 'Penawaran Spesial Terbatas'}
                    </h1>
                    <p className="mt-2 max-w-2xl text-sm text-karima-ink/75">
                        {locale === 'en'
                            ? 'Automatic flash sale discounts applied directly to your cart while time and quota last.'
                            : 'Diskon flash sale otomatis langsung diterapkan di keranjang selama waktu dan kuota masih tersedia.'}
                    </p>
                </div>

                {!hasAnything ? (
                    <div className="mt-12 rounded-xl border border-karima-base bg-karima-base/30 p-12 text-center">
                        <Zap className="mx-auto h-8 w-8 text-karima-accent/60" />
                        <h2 className="mt-4 font-serif text-2xl text-karima-brand">
                            {locale === 'en'
                                ? 'No Active Flash Sale Right Now'
                                : 'Belum Ada Flash Sale Aktif Saat Ini'}
                        </h2>
                        <p className="mt-2 text-sm text-karima-ink/70">
                            {locale === 'en'
                                ? 'Explore our curated collections or subscribe to our newsletter for upcoming flash sale alerts.'
                                : 'Jelajahi koleksi terbaik kami atau daftarkan email di newsletter untuk info flash sale berikutnya.'}
                        </p>
                        <Link
                            href={`/${locale}/collections/all`}
                            className="mt-6 inline-block rounded bg-karima-brand px-6 py-3 text-xs font-semibold tracking-widest text-[#edd3db] uppercase hover:bg-karima-accent"
                        >
                            {locale === 'en'
                                ? 'Explore All Collections'
                                : 'Lihat Semua Koleksi'}
                        </Link>
                    </div>
                ) : (
                    <div className="mt-10 space-y-14">
                        {activeSessions.map((session) => (
                            <section key={session.id}>
                                <div className="rounded-xl bg-gradient-to-r from-karima-brand to-rose-950 p-6 text-[#edd3db] shadow-sm md:p-8">
                                    <div className="flex flex-col justify-between gap-5 md:flex-row md:items-center">
                                        <div>
                                            <span className="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-[11px] font-semibold tracking-widest uppercase ring-1 ring-white/25">
                                                <Zap className="h-3.5 w-3.5 fill-amber-300 text-amber-300" />
                                                {session.badge} &bull;{' '}
                                                {session.formatted_value}
                                            </span>
                                            <h2 className="mt-3 font-serif text-2xl md:text-3xl">
                                                {session.name}
                                            </h2>
                                            {session.description && (
                                                <p className="mt-1.5 max-w-xl text-sm text-[#edd3db]/80">
                                                    {session.description}
                                                </p>
                                            )}
                                        </div>

                                        {session.ends_at && (
                                            <div className="flex flex-col items-start gap-1.5 md:items-end">
                                                <span className="text-[11px] font-medium tracking-widest text-[#edd3db]/75 uppercase">
                                                    {locale === 'en'
                                                        ? 'Ends in'
                                                        : 'Berakhir dalam'}
                                                </span>
                                                <CountdownTimer
                                                    targetDate={session.ends_at}
                                                    locale={locale}
                                                    variant="blocks"
                                                    tone="light"
                                                />
                                            </div>
                                        )}
                                    </div>

                                    {session.usage_limit !== null &&
                                        session.remaining_quota !== null && (
                                            <div className="mt-5 max-w-md">
                                                <div className="flex justify-between text-xs text-[#edd3db]/85">
                                                    <span>
                                                        {locale === 'en'
                                                            ? `Claimed ${session.usage_count} of ${session.usage_limit}`
                                                            : `Terpakai ${session.usage_count} dari ${session.usage_limit} kuota`}
                                                    </span>
                                                    <span className="font-semibold text-amber-200">
                                                        {locale === 'en'
                                                            ? `${session.remaining_quota} left`
                                                            : `Sisa ${session.remaining_quota}`}
                                                    </span>
                                                </div>
                                                <div className="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-white/20">
                                                    <div
                                                        className="h-full rounded-full bg-amber-300 transition-all"
                                                        style={{
                                                            width: `${Math.min(100, Math.max(6, Math.round((session.usage_count / Math.max(1, session.usage_limit)) * 100)))}%`,
                                                        }}
                                                    />
                                                </div>
                                            </div>
                                        )}
                                </div>

                                {session.products.length > 0 ? (
                                    <div className="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                                        {session.products.map((product) => (
                                            <ProductCard
                                                key={product.id}
                                                product={product}
                                                locale={locale}
                                                headingLevel="h3"
                                            />
                                        ))}
                                    </div>
                                ) : (
                                    <p className="mt-6 text-sm text-karima-ink/60">
                                        {locale === 'en'
                                            ? 'No products currently available in this flash sale.'
                                            : 'Belum ada produk tersedia pada sesi flash sale ini.'}
                                    </p>
                                )}
                            </section>
                        ))}

                        {upcomingSessions.length > 0 && (
                            <section className="border-t border-karima-base pt-10">
                                <h2 className="inline-flex items-center gap-2 font-serif text-2xl text-karima-brand">
                                    <Clock className="h-5 w-5 text-karima-accent" />
                                    {locale === 'en'
                                        ? 'Upcoming Flash Sales'
                                        : 'Flash Sale Akan Datang'}
                                </h2>
                                <div className="mt-6 grid gap-5 md:grid-cols-2">
                                    {upcomingSessions.map((upcoming) => (
                                        <div
                                            key={upcoming.id}
                                            className="rounded-xl border border-karima-accent/25 bg-karima-base/40 p-6"
                                        >
                                            <span className="inline-flex items-center gap-1 rounded bg-karima-brand/10 px-2.5 py-0.5 text-[11px] font-semibold tracking-wider text-karima-brand uppercase">
                                                <Zap className="h-3 w-3" />
                                                {upcoming.badge} &bull;{' '}
                                                {upcoming.formatted_value}
                                            </span>
                                            <h3 className="mt-3 font-serif text-xl text-karima-brand">
                                                {upcoming.name}
                                            </h3>
                                            {upcoming.description && (
                                                <p className="mt-1 text-sm text-karima-ink/75">
                                                    {upcoming.description}
                                                </p>
                                            )}
                                            {upcoming.starts_at && (
                                                <div className="mt-4 flex flex-col gap-1.5">
                                                    <span className="text-[11px] font-medium tracking-widest text-karima-ink/60 uppercase">
                                                        {locale === 'en'
                                                            ? 'Starts in'
                                                            : 'Dimulai dalam'}
                                                    </span>
                                                    <CountdownTimer
                                                        targetDate={
                                                            upcoming.starts_at
                                                        }
                                                        locale={locale}
                                                        variant="blocks"
                                                        tone="dark"
                                                    />
                                                </div>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </section>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}
