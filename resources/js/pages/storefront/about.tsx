import { Head, usePage } from '@inertiajs/react';
import { HeartHandshake, Scissors, Sparkles, Sprout } from 'lucide-react';
import { Hero } from '@/components/storefront/hero';
import { type StorefrontSharedProps } from '@/layouts/storefront-layout';

const ATELIER_VIDEO_URL =
    'https://media.karimasyari.com/video_karima_hawa_abaya.mp4';
const FOUNDER_AVATAR_URL = '/images/favicon/android-chrome-192x192.png';

interface AboutCopy {
    head: string;
    hero: {
        subtitle: string;
        titleP1: string;
        titleP2: string;
        description: string;
    };
    craft: {
        label: string;
        titleP1: string;
        titleP2: string;
        p1: string;
        p2: string;
    };
    philosophy: {
        title: string;
        ethical: { title: string; text: string };
        community: { title: string; text: string };
    };
    founder: {
        quote: string;
        role: string;
    };
}

const COPY: Record<'id' | 'en', AboutCopy> = {
    id: {
        head: 'Tentang Karima',
        hero: {
            subtitle: 'Atelier Kami',
            titleP1: 'Faithfully',
            titleP2: 'Beautiful.',
            description:
                'Karima lahir dari keinginan untuk menjembatani kesenjangan antara fashion kontemporer dan tradisi santun. Kami percaya bahwa keanggunan bukan tentang diperhatikan, tetapi tentang diingat.',
        },
        craft: {
            label: 'Hasil Karya Pengrajin',
            titleP1: 'Detail yang membisikkan',
            titleP2: 'kemewahan.',
            p1: 'Setiap helai pakaian Karima dibuat dengan teliti di atelier kami di Jakarta. Kami menolak fast fashion dan lebih memilih proses kreasi yang lambat namun bermakna. Penjahit ahli kami menghabiskan waktu berjam-jam untuk memastikan setiap jahitan dan lipatan memenuhi standar kualitas kami.',
            p2: 'Kami secara eksklusif menggunakan bahan premium lainnya yang menawarkan sirkulasi udara yang baik tanpa mengorbankan ketebalan kain—sempurna untuk wanita modern yang dinamis.',
        },
        philosophy: {
            title: 'Filosofi Kami',
            ethical: {
                title: 'Sumber Etis',
                text: 'Kami bermitra langsung dengan pabrik tekstil yang memprioritaskan praktik berkelanjutan dan kondisi kerja yang adil.',
            },
            community: {
                title: 'Komunitas Utama',
                text: 'Sebagian dari hasil penjualan kami disumbangkan untuk inisiatif pendidikan lokal di Jakarta. Saat Anda mengenakan Karima, Anda membawa kisah pemberdayaan.',
            },
        },
        founder: {
            quote: 'Kesantunan bukan tentang bersembunyi. Ini tentang menunjukkan martabat dan keanggunan Anda dengan cara Anda sendiri.',
            role: 'Pendiri & Direktur Kreatif',
        },
    },
    en: {
        head: 'About Karima',
        hero: {
            subtitle: 'The Atelier',
            titleP1: 'Faithfully',
            titleP2: 'Beautiful.',
            description:
                'Karima was born from a desire to bridge the gap between contemporary fashion and modest traditions. We believe that elegance is not about being noticed, but about being remembered.',
        },
        craft: {
            label: 'Artisan Crafted',
            titleP1: 'Details that whisper',
            titleP2: 'luxury.',
            p1: 'Every Karima piece is meticulously crafted in our Jakarta atelier. We reject fast fashion in favor of slow, deliberate creation. Our master tailors spend hours ensuring every hem, stitch, and drape meets our exacting standards.',
            p2: 'We exclusively use <strong>Silk</strong> and premium blends that offer breathability without compromising opacity—perfect for the modern woman moving through a busy world.',
        },
        philosophy: {
            title: 'Our Philosophy',
            ethical: {
                title: 'Ethical Sourcing',
                text: 'We partner directly with textile mills that prioritize sustainable practices and fair labor conditions.',
            },
            community: {
                title: 'Community First',
                text: 'A portion of our proceeds supports local education initiatives in Jakarta. When you wear Karima, you carry a story of empowerment.',
            },
        },
        founder: {
            quote: "Modesty isn't about hiding. It's about revealing your dignity and grace on your own terms.",
            role: 'Founder & Creative Director',
        },
    },
};

export default function About() {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const copy = COPY[locale === 'en' ? 'en' : 'id'];

    return (
        <>
            <Head title={copy.head} />

            <div className="relative min-h-screen bg-karima-base pt-10 pb-24 md:pt-16">
                <div className="mx-auto max-w-7xl px-4 lg:px-8">
                    <div className="mx-auto max-w-5xl">
                        {/* Hero Text */}
                        <Hero
                            variant="text-only"
                            subtitle={copy.hero.subtitle}
                            title={
                                <>
                                    {copy.hero.titleP1}{' '}
                                    <span className="font-light text-karima-ink/80">
                                        {copy.hero.titleP2}
                                    </span>
                                </>
                            }
                            description={copy.hero.description}
                        />

                        {/* Craftsmanship Section */}
                        <div className="mb-24 grid items-center gap-16 md:mb-32 md:grid-cols-2">
                            <div className="order-2 space-y-8 md:order-1">
                                <div className="flex items-center gap-3 text-karima-gold">
                                    <Scissors size={24} strokeWidth={1} />
                                    <h3 className="text-sm font-medium tracking-[0.2em] text-karima-brand uppercase">
                                        {copy.craft.label}
                                    </h3>
                                </div>
                                <h2 className="font-serif text-3xl text-karima-brand md:text-4xl">
                                    {copy.craft.titleP1} <br />
                                    {copy.craft.titleP2}
                                </h2>
                                <p className="leading-loose font-light text-karima-ink/70">
                                    {copy.craft.p1}
                                </p>
                                <div
                                    className="prose max-w-none leading-loose font-light text-karima-ink/70 prose-stone"
                                    dangerouslySetInnerHTML={{
                                        __html: copy.craft.p2,
                                    }}
                                />
                            </div>
                            <div className="group relative order-1 aspect-[4/5] overflow-hidden bg-stone-100 md:order-2">
                                <video
                                    autoPlay
                                    muted
                                    loop
                                    playsInline
                                    preload="metadata"
                                    aria-label={copy.craft.label}
                                    className="h-full w-full object-cover opacity-90"
                                >
                                    <source
                                        src={ATELIER_VIDEO_URL}
                                        type="video/mp4"
                                    />
                                </video>
                                <div className="pointer-events-none absolute inset-0 bg-karima-brand/5" />
                            </div>
                        </div>

                        {/* Values / Philosophy */}
                        <div className="relative mb-24 overflow-hidden border border-karima-brand/5 bg-karima-base/50 p-8 md:mb-32 md:p-20">
                            <Sparkles
                                aria-hidden="true"
                                className="absolute top-10 right-10 text-karima-gold opacity-30"
                                size={120}
                                strokeWidth={0.5}
                            />

                            <div className="relative z-10 max-w-3xl">
                                <h2 className="mb-12 font-serif text-3xl text-karima-brand md:text-5xl">
                                    {copy.philosophy.title}
                                </h2>
                                <div className="grid gap-12 sm:grid-cols-2">
                                    <div>
                                        <div className="mb-4 text-karima-brand">
                                            <Sprout size={28} strokeWidth={1} />
                                        </div>
                                        <h4 className="mb-3 font-serif text-lg text-karima-brand">
                                            {copy.philosophy.ethical.title}
                                        </h4>
                                        <p className="text-sm leading-relaxed font-light text-karima-ink/60">
                                            {copy.philosophy.ethical.text}
                                        </p>
                                    </div>
                                    <div>
                                        <div className="mb-4 text-karima-brand">
                                            <HeartHandshake
                                                size={28}
                                                strokeWidth={1}
                                            />
                                        </div>
                                        <h4 className="mb-3 font-serif text-lg text-karima-brand">
                                            {copy.philosophy.community.title}
                                        </h4>
                                        <p className="text-sm leading-relaxed font-light text-karima-ink/60">
                                            {copy.philosophy.community.text}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Founder's Note */}
                        <div className="mx-auto max-w-3xl text-center">
                            <div className="mb-8">
                                <img
                                    src={FOUNDER_AVATAR_URL}
                                    alt={copy.founder.role}
                                    width={128}
                                    height={128}
                                    loading="lazy"
                                    className="mx-auto mb-6 h-24 w-24 rounded-full object-cover md:h-32 md:w-32"
                                />
                            </div>
                            <blockquote className="mb-8 font-serif text-2xl leading-relaxed text-karima-brand md:text-3xl">
                                &ldquo;{copy.founder.quote}&rdquo;
                            </blockquote>
                            <div className="not-italic">
                                <span className="block text-xs font-bold tracking-[0.2em] text-karima-brand uppercase">
                                    Kartika Arum
                                </span>
                                <span className="mt-1 block font-serif text-xs text-karima-ink/50">
                                    {copy.founder.role}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
