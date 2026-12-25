import { Link } from '@inertiajs/react';
import { type ReactNode, useEffect, useState } from 'react';

export interface HeroProps {
    variant?: 'fullscreen' | 'banner' | 'text-only';
    subtitle?: string;
    title?: string | ReactNode;
    description?: string;
    imageUrl?: string;
    mobileImageUrl?: string;
    videoUrl?: string;
    mobileVideoUrl?: string;
    imageAlt?: string;
    ctaText?: string;
    ctaLink?: string;
    className?: string;
    heightClass?: string;
    overlayOpacity?: string;
    showContent?: boolean;
}

function useMediaQuery(query: string): boolean {
    const [matches, setMatches] = useState<boolean>(() =>
        typeof window !== 'undefined'
            ? window.matchMedia(query).matches
            : false,
    );

    useEffect(() => {
        const mediaQuery = window.matchMedia(query);
        const update = () => setMatches(mediaQuery.matches);

        update();
        mediaQuery.addEventListener('change', update);

        return () => mediaQuery.removeEventListener('change', update);
    }, [query]);

    return matches;
}

export function Hero({
    variant = 'text-only',
    subtitle,
    title,
    description,
    imageUrl,
    mobileImageUrl,
    videoUrl,
    mobileVideoUrl,
    imageAlt = 'Karima Syari',
    ctaText,
    ctaLink,
    className = '',
    heightClass,
    overlayOpacity = 'bg-black/35',
    showContent = true,
}: HeroProps) {
    const isMobile = useMediaQuery('(max-width: 767px)');
    const prefersReducedMotion = useMediaQuery(
        '(prefers-reduced-motion: reduce)',
    );
    const resolvedDesktop = imageUrl || mobileImageUrl || '';
    const resolvedMobile = mobileImageUrl || imageUrl || '';
    const desktopVideo = videoUrl || mobileVideoUrl || '';
    const mobileVideo = mobileVideoUrl || videoUrl || '';
    const activeVideo = isMobile ? mobileVideo : desktopVideo;
    const shouldPlayVideo = activeVideo !== '' && !prefersReducedMotion;

    if (variant === 'fullscreen' || variant === 'banner') {
        const sectionHeight =
            heightClass ||
            (variant === 'fullscreen'
                ? 'min-h-[82vh] h-[90vh] md:h-screen'
                : 'h-[60vh]');
        const isExternal = Boolean(ctaLink && /^https?:\/\//i.test(ctaLink));
        const hasContent = Boolean(
            subtitle || title || description || (ctaText && ctaLink),
        );

        return (
            <section
                className={`relative w-full overflow-hidden bg-karima-brand ${sectionHeight} ${className}`}
            >
                {/* Background Media Layer */}
                <div className="absolute inset-0">
                    {shouldPlayVideo ? (
                        <video
                            key={activeVideo}
                            className="h-full w-full object-cover"
                            src={activeVideo}
                            poster={
                                resolvedDesktop || resolvedMobile || undefined
                            }
                            autoPlay
                            muted
                            loop
                            playsInline
                            preload="metadata"
                            aria-hidden="true"
                            tabIndex={-1}
                            disablePictureInPicture
                        />
                    ) : resolvedDesktop ? (
                        <picture className="block h-full w-full">
                            {resolvedMobile &&
                                resolvedMobile !== resolvedDesktop && (
                                    <source
                                        media="(max-width: 767px)"
                                        srcSet={resolvedMobile}
                                    />
                                )}
                            <img
                                src={resolvedDesktop}
                                alt={imageAlt}
                                width={1920}
                                height={1080}
                                loading="eager"
                                fetchPriority="high"
                                decoding="sync"
                                className="h-full w-full object-cover md:animate-zoom-out"
                            />
                        </picture>
                    ) : (
                        <div className="h-full w-full bg-gradient-to-br from-karima-brand via-[#5b2926] to-[#2e1312]" />
                    )}
                    <div className={`absolute inset-0 ${overlayOpacity}`} />
                </div>

                {/* Editorial Content Layer */}
                {showContent && hasContent && (
                    <div className="relative z-10 flex h-full flex-col items-center justify-center px-6 text-center text-[#edd3db]">
                        {subtitle && (
                            <span className="mb-6 text-[10px] font-medium tracking-[0.45em] text-karima-base uppercase md:mb-8 md:text-xs">
                                {subtitle}
                            </span>
                        )}

                        {title && (
                            <h1 className="mb-8 max-w-4xl font-serif text-4xl leading-tight font-normal tracking-tight text-[#edd3db] md:mb-10 md:text-6xl lg:text-7xl">
                                {typeof title === 'string'
                                    ? title.split(' ').map((word, idx) => (
                                          <span
                                              key={`${word}-${idx}`}
                                              className={
                                                  idx === 1
                                                      ? 'opacity-80'
                                                      : undefined
                                              }
                                          >
                                              {word}{' '}
                                          </span>
                                      ))
                                    : title}
                            </h1>
                        )}

                        {description && (
                            <p className="mx-auto mb-10 max-w-2xl text-sm leading-relaxed font-light text-[#edd3db]/90 md:text-base">
                                {description}
                            </p>
                        )}

                        {ctaText &&
                            ctaLink &&
                            (isExternal ? (
                                <a
                                    href={ctaLink}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="border border-white/85 px-10 py-4 text-[11px] font-semibold tracking-[0.3em] text-[#edd3db] uppercase transition-all duration-500 hover:bg-white hover:text-karima-brand focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none md:px-12"
                                >
                                    {ctaText}
                                </a>
                            ) : (
                                <Link
                                    href={ctaLink}
                                    className="border border-white/85 px-10 py-4 text-[11px] font-semibold tracking-[0.3em] text-[#edd3db] uppercase transition-all duration-500 hover:bg-white hover:text-karima-brand focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none md:px-12"
                                >
                                    {ctaText}
                                </Link>
                            ))}
                    </div>
                )}

                {/* Decorative Scroll Indicator */}
                {variant === 'fullscreen' && (
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute bottom-8 left-1/2 flex -translate-x-1/2 flex-col items-center opacity-45"
                    >
                        <div className="h-10 w-[1px] bg-white" />
                    </div>
                )}
            </section>
        );
    }

    // Minimalist Text-Only Editorial Header
    return (
        <div className={`pt-10 pb-12 text-center md:pb-16 ${className}`}>
            {subtitle && (
                <span className="mb-4 block text-[11px] font-medium tracking-[0.35em] text-karima-accent uppercase">
                    {subtitle}
                </span>
            )}
            <h1 className="mb-6 font-serif text-3xl leading-tight text-karima-brand md:text-5xl">
                {title}
            </h1>
            <div className="mx-auto mb-6 h-[1px] w-20 bg-karima-brand/15" />
            {description && (
                <p className="mx-auto max-w-2xl text-sm leading-relaxed font-light text-karima-ink/75 md:text-base">
                    {description}
                </p>
            )}
        </div>
    );
}
