import { Head, Link, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { type StorefrontSharedProps } from '@/layouts/storefront-layout';

function Reveal({
    children,
    className,
    delay = 0,
}: {
    children: ReactNode;
    className?: string;
    delay?: number;
}) {
    const ref = useRef<HTMLDivElement>(null);
    const [shown, setShown] = useState(false);

    useEffect(() => {
        const node = ref.current;

        if (!node) {
            return;
        }

        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            setShown(true);

            return;
        }

        const observer = new IntersectionObserver(
            ([entry]) => {
                if (entry.isIntersecting) {
                    setShown(true);
                    observer.disconnect();
                }
            },
            { threshold: 0.15, rootMargin: '0px 0px -8% 0px' },
        );

        observer.observe(node);

        return () => observer.disconnect();
    }, []);

    return (
        <div
            ref={ref}
            style={{ transitionDelay: `${delay}ms` }}
            className={cn(
                'transition duration-1000 ease-[cubic-bezier(0.19,1,0.22,1)] motion-reduce:transition-none',
                shown
                    ? 'translate-y-0 opacity-100'
                    : 'translate-y-8 opacity-0 motion-reduce:translate-y-0 motion-reduce:opacity-100',
                className,
            )}
        >
            {children}
        </div>
    );
}

function LookbookFrame({
    label,
    caption,
    className,
}: {
    label: string;
    caption: string;
    className?: string;
}) {
    return (
        <figure className={className}>
            <div
                role="img"
                aria-label={caption}
                className="relative aspect-[4/5] overflow-hidden bg-[#E9E0D3]"
            >
                <div className="absolute inset-0 bg-[radial-gradient(120%_100%_at_30%_15%,#F8F4ED_0%,#E7DCCB_55%,#D8C7AE_100%)]" />
                <div className="absolute inset-4 border border-white/50 sm:inset-6" />
                <div className="absolute inset-0 flex flex-col items-center justify-center gap-3 text-[#8A7259]">
                    <span className="h-10 w-px bg-current opacity-40" />
                    <span className="font-editorial text-xl italic">
                        Karima
                    </span>
                    <span className="text-[0.6rem] tracking-[0.35em] uppercase">
                        {label}
                    </span>
                </div>
            </div>
            <figcaption className="mt-3 text-[0.65rem] tracking-[0.25em] text-[#8A7259] uppercase">
                {caption}
            </figcaption>
        </figure>
    );
}

export default function About() {
    const { locale } = usePage<StorefrontSharedProps>().props;

    return (
        <>
            <Head title="About Karima" />

            <div className="bg-[#FAF8F5] text-[#2C2621]">
                {/* 1. Editorial hero */}
                <section className="overflow-hidden">
                    <div className="mx-auto grid max-w-[1400px] items-center gap-12 px-6 pt-14 pb-20 md:px-10 lg:grid-cols-[1.05fr_0.95fr] lg:gap-16 lg:pt-24 lg:pb-28">
                        <Reveal>
                            <p className="text-[0.65rem] tracking-[0.4em] text-[#8A7259] uppercase">
                                About Karima
                            </p>
                            <h1 className="mt-6 font-editorial text-[clamp(2.75rem,7vw,6rem)] leading-[0.95] font-light tracking-[0.02em] uppercase">
                                Refashioning
                                <br />
                                Our Roots
                            </h1>
                            <p className="mt-8 max-w-md font-editorial text-2xl leading-snug text-[#4A4036] italic">
                                a new side of Karima is beginning to bloom
                            </p>
                            <div className="mt-10 h-px w-24 bg-[#A38B6D]/60" />
                        </Reveal>

                        <Reveal delay={150}>
                            <LookbookFrame
                                label="Lookbook"
                                caption="Karima — chapter one"
                                className="mx-auto max-w-md lg:max-w-none"
                            />
                        </Reveal>
                    </div>
                </section>

                {/* 2. Origin & core belief */}
                <section className="bg-[#F5F1EB]">
                    <div className="mx-auto grid max-w-[1200px] gap-16 px-6 py-20 md:px-10 lg:grid-cols-12 lg:gap-12 lg:py-28">
                        <Reveal className="lg:col-span-6">
                            <article>
                                <h2 className="text-[0.65rem] tracking-[0.35em] text-[#8A7259] uppercase">
                                    Our Origin
                                </h2>
                                <p className="mt-8 leading-[1.8] text-[#2C2621]/75">
                                    A little over a year ago, we introduced
                                    Karima with our first collection of modest
                                    wear. Bringing together the grace of syar’i
                                    dressing with a thoughtful balance of
                                    elegance, comfort, and premium quality.
                                </p>
                                <p className="mt-6 leading-[1.8] text-[#2C2621]/75">
                                    Each piece was created to accompany Muslim
                                    women through the many rhythms of life,
                                    allowing them to move with confidence while
                                    remaining rooted in the values they hold
                                    dear.
                                </p>
                            </article>
                        </Reveal>

                        <Reveal
                            className="lg:col-span-5 lg:col-start-8"
                            delay={120}
                        >
                            <article className="border-t border-[#A38B6D]/30 pt-10">
                                <p className="text-[0.65rem] tracking-[0.35em] text-[#8A7259] uppercase">
                                    Our Belief
                                </p>
                                <p className="mt-8 leading-[1.8] text-[#2C2621]/75">
                                    Since then, our journey has revealed
                                    something we have always believed:
                                </p>
                                <blockquote className="my-8 border-l border-[#A38B6D]/50 pl-6 font-editorial text-2xl leading-snug text-[#2C2621] md:text-[1.75rem]">
                                    "Every Muslim woman deserves to feel
                                    beautiful without ever having to compromise
                                    the values she believes in."
                                </blockquote>
                                <p className="leading-[1.8] text-[#2C2621]/75">
                                    Through our designs, we hope to inspire
                                    women to embrace their femininity with
                                    grace, dress with confidence, and remain
                                    true to the principles that guide them.
                                </p>
                            </article>
                        </Reveal>
                    </div>
                </section>

                {/* 3. Beyond clothing */}
                <section>
                    <div className="mx-auto grid max-w-[1200px] items-center gap-12 px-6 py-20 md:px-10 lg:grid-cols-12 lg:gap-8 lg:py-28">
                        <Reveal className="lg:col-span-5 lg:col-start-2">
                            <LookbookFrame
                                label="Fabric"
                                caption="Considered materials, quiet details"
                            />
                        </Reveal>

                        <Reveal
                            className="lg:col-span-5 lg:col-start-8"
                            delay={120}
                        >
                            <article>
                                <h2 className="text-[0.65rem] tracking-[0.35em] text-[#8A7259] uppercase">
                                    Beyond Clothing
                                </h2>
                                <p className="mt-8 leading-[1.8] text-[#2C2621]/75">
                                    Karima has always been about more than
                                    clothing. It is about thoughtfully crafted
                                    pieces, made from comfortable and enduring
                                    materials, shaped into elegant and timeless
                                    silhouettes that are effortless to wear and
                                    style.
                                </p>
                                <p className="mt-6 leading-[1.8] text-[#2C2621]/75">
                                    It is about creating an experience that
                                    feels considered, warm, and trustworthy,
                                    and, above all, nurturing a community of
                                    women who inspire one another to grow
                                    beautifully in their own way.
                                </p>
                            </article>
                        </Reveal>
                    </div>
                </section>

                {/* 4. Reflection & evolution */}
                <section className="border-y border-[#2C2621]/10 bg-[#FAF8F5]">
                    <div className="mx-auto max-w-5xl px-6 py-20 md:px-10 lg:py-28">
                        <Reveal>
                            <p className="mx-auto max-w-3xl text-center leading-[1.8] text-[#2C2621]/75">
                                The past year has shaped Karima in more ways
                                than we could have imagined. And now, we have
                                taken a step back to observe, to listen, to
                                compose, to realign, and to dream a little
                                further about the woman we aspire to become.
                            </p>
                            <h2 className="mx-auto mt-12 max-w-3xl text-center font-editorial text-3xl leading-tight font-light text-[#2C2621] md:text-4xl">
                                And so, something new begins to unfold.
                            </h2>
                        </Reveal>

                        <Reveal delay={120}>
                            <div className="mt-14 grid gap-8 border-t border-[#2C2621]/10 pt-10 md:grid-cols-3 md:gap-0 md:divide-x md:divide-[#2C2621]/10">
                                <p className="text-center font-editorial text-xl leading-snug text-[#4A4036] md:px-6">
                                    A refined visual identity.
                                </p>
                                <p className="text-center font-editorial text-xl leading-snug text-[#4A4036] md:px-6">
                                    New tailoring and thoughtful details.
                                </p>
                                <p className="text-center font-editorial text-xl leading-snug text-[#4A4036] md:px-6">
                                    A fresh perspective, woven through novel
                                    concepts and a renewed sense of purpose.
                                </p>
                            </div>
                        </Reveal>
                    </div>
                </section>

                {/* 5. Closing manifesto */}
                <section className="bg-[#EDE6DC]">
                    <div className="mx-auto max-w-3xl px-6 py-24 text-center md:px-10 lg:py-32">
                        <Reveal>
                            <p className="mx-auto max-w-xl leading-[1.8] text-[#4A4036]/80">
                                Not a departure from who we are, but a return to
                                what has always been at our heart, refined,
                                graceful, and rooted in meaning.
                            </p>
                            <h2 className="mt-10 font-editorial text-[clamp(2.25rem,5vw,4rem)] leading-tight font-light">
                                This is Karima, reimagined.
                            </h2>
                            <p className="mt-6 text-[0.65rem] tracking-[0.35em] text-[#8A7259] uppercase">
                                A new beginning, beautifully taking shape.
                            </p>
                            <Link
                                href={`/${locale}/collections/all`}
                                className="mt-12 inline-flex items-center justify-center border border-[#2C2621]/40 px-9 py-3 text-[0.65rem] tracking-[0.3em] uppercase transition-colors hover:border-[#2C2621] hover:bg-[#2C2621] hover:text-[#FAF8F5]"
                            >
                                Explore the Collection
                            </Link>
                        </Reveal>
                    </div>
                </section>
            </div>
        </>
    );
}
