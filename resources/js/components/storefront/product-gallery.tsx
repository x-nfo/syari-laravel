import { ChevronLeft, ChevronRight, Heart, Zap } from 'lucide-react';
import {
    useCallback,
    useEffect,
    useRef,
    useState,
    type MouseEvent,
    type PointerEvent,
    type TouchEvent,
} from 'react';

interface ProductGalleryProps {
    images: string[];
    productName: string;
    activeVariantImage: string | null;
    isFlashSale?: boolean;
    flashSaleBadge?: string | null;
    hasDiscount?: boolean;
    discountPercent?: number | null;
    isWishlisted?: boolean;
    onToggleWishlist: () => void;
    locale: string;
}

export function ProductGallery({
    images,
    productName,
    activeVariantImage,
    isFlashSale = false,
    flashSaleBadge = null,
    hasDiscount = false,
    discountPercent = null,
    isWishlisted = false,
    onToggleWishlist,
    locale,
}: ProductGalleryProps) {
    // Combine variant image (if distinct) + gallery images without duplicates
    const galleryImages = (() => {
        const list: string[] = [];
        if (activeVariantImage && !images.includes(activeVariantImage)) {
            list.push(activeVariantImage);
        }
        for (const img of images) {
            if (img && !list.includes(img)) {
                list.push(img);
            }
        }

        return list;
    })();

    const [activeIndex, setActiveIndex] = useState(0);
    const [isZoomed, setIsZoomed] = useState(false);
    const [zoomOrigin, setZoomOrigin] = useState<{ x: number; y: number }>({
        x: 50,
        y: 50,
    });
    const touchStartX = useRef<number | null>(null);
    const pointerDownPos = useRef<{ x: number; y: number } | null>(null);
    const didPanWhileZoomed = useRef(false);
    const thumbRailRef = useRef<HTMLDivElement | null>(null);
    const thumbRefs = useRef<Array<HTMLButtonElement | null>>([]);
    const hasMounted = useRef(false);

    // Sync active slide when selected variant changes its image
    useEffect(() => {
        if (!activeVariantImage) {
            return;
        }
        const idx = galleryImages.indexOf(activeVariantImage);
        if (idx !== -1) {
            setActiveIndex(idx);
            setIsZoomed(false);
        }
    }, [activeVariantImage, galleryImages.length]);

    const safeIndex =
        galleryImages.length > 0
            ? Math.min(activeIndex, galleryImages.length - 1)
            : 0;
    const currentImage = galleryImages[safeIndex] ?? null;

    // Keep the active thumbnail visible horizontally inside the rail without scrolling the page vertically
    useEffect(() => {
        if (!hasMounted.current) {
            hasMounted.current = true;

            return;
        }
        const rail = thumbRailRef.current;
        const activeThumb = thumbRefs.current[safeIndex];
        if (!rail || !activeThumb) {
            return;
        }
        const thumbLeft = activeThumb.offsetLeft;
        const thumbRight = thumbLeft + activeThumb.offsetWidth;
        const viewLeft = rail.scrollLeft;
        const viewRight = viewLeft + rail.clientWidth;

        if (thumbLeft < viewLeft) {
            rail.scrollTo({
                left: Math.max(0, thumbLeft - 4),
                behavior: 'smooth',
            });
        } else if (thumbRight > viewRight) {
            rail.scrollTo({
                left: thumbRight - rail.clientWidth + 4,
                behavior: 'smooth',
            });
        }
    }, [safeIndex]);

    const goNext = useCallback(() => {
        if (galleryImages.length <= 1) {
            return;
        }
        setActiveIndex((prev) => (prev + 1) % galleryImages.length);
        setIsZoomed(false);
    }, [galleryImages.length]);

    const goPrev = useCallback(() => {
        if (galleryImages.length <= 1) {
            return;
        }
        setActiveIndex(
            (prev) => (prev - 1 + galleryImages.length) % galleryImages.length,
        );
        setIsZoomed(false);
    }, [galleryImages.length]);

    useEffect(() => {
        if (!isZoomed) {
            return;
        }
        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setIsZoomed(false);
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => {
            window.removeEventListener('keydown', onKeyDown);
        };
    }, [isZoomed]);

    function handleTouchStart(e: TouchEvent<HTMLDivElement>) {
        if (isZoomed) {
            touchStartX.current = null;

            return;
        }
        touchStartX.current = e.touches[0]?.clientX ?? null;
    }

    function handleTouchEnd(e: TouchEvent<HTMLDivElement>) {
        if (
            isZoomed ||
            touchStartX.current === null ||
            galleryImages.length <= 1
        ) {
            return;
        }
        const endX = e.changedTouches[0]?.clientX ?? touchStartX.current;
        const delta = endX - touchStartX.current;
        touchStartX.current = null;

        if (delta < -45) {
            goNext();
        } else if (delta > 45) {
            goPrev();
        }
    }

    function getRelativeOrigin(
        clientX: number,
        clientY: number,
        target: HTMLElement,
    ): { x: number; y: number } {
        const rect = target.getBoundingClientRect();
        if (rect.width === 0 || rect.height === 0) {
            return { x: 50, y: 50 };
        }

        return {
            x: Math.min(
                100,
                Math.max(0, ((clientX - rect.left) / rect.width) * 100),
            ),
            y: Math.min(
                100,
                Math.max(0, ((clientY - rect.top) / rect.height) * 100),
            ),
        };
    }

    function handleStageClick(e: MouseEvent<HTMLButtonElement>) {
        if (didPanWhileZoomed.current) {
            didPanWhileZoomed.current = false;

            return;
        }
        if (isZoomed) {
            setIsZoomed(false);

            return;
        }
        // Keyboard activation has detail === 0 -> center zoom origin
        if (e.detail === 0) {
            setZoomOrigin({ x: 50, y: 50 });
        } else {
            setZoomOrigin(
                getRelativeOrigin(e.clientX, e.clientY, e.currentTarget),
            );
        }
        setIsZoomed(true);
    }

    function handleStagePointerDown(e: PointerEvent<HTMLButtonElement>) {
        didPanWhileZoomed.current = false;
        pointerDownPos.current = { x: e.clientX, y: e.clientY };
    }

    function handleStagePointerMove(e: PointerEvent<HTMLButtonElement>) {
        if (!isZoomed) {
            return;
        }
        if (e.pointerType !== 'mouse') {
            if (!pointerDownPos.current) {
                return;
            }
            const dx = Math.abs(e.clientX - pointerDownPos.current.x);
            const dy = Math.abs(e.clientY - pointerDownPos.current.y);
            if (dx > 6 || dy > 6) {
                didPanWhileZoomed.current = true;
            }
        }
        setZoomOrigin(getRelativeOrigin(e.clientX, e.clientY, e.currentTarget));
    }

    function handleStagePointerUp() {
        pointerDownPos.current = null;
    }

    const hasThumbnails = galleryImages.length > 1;

    return (
        <div className="mb-3 flex flex-col gap-3 lg:mb-4 lg:gap-3.5">
            {/* Horizontal Thumbnail Strip Below Main Image */}
            {hasThumbnails && (
                <div
                    ref={thumbRailRef}
                    role="tablist"
                    aria-label={
                        locale === 'en'
                            ? 'Product gallery thumbnails'
                            : 'Thumbnail galeri produk'
                    }
                    className="no-scrollbar relative order-2 flex w-full gap-2.5 overflow-x-auto p-0.5 lg:gap-3"
                >
                    {galleryImages.map((img, idx) => (
                        <button
                            key={`${img}-${idx}`}
                            ref={(el) => {
                                thumbRefs.current[idx] = el;
                            }}
                            type="button"
                            role="tab"
                            aria-selected={idx === safeIndex}
                            onClick={() => {
                                setActiveIndex(idx);
                                setIsZoomed(false);
                            }}
                            aria-label={`${productName} thumbnail ${idx + 1}`}
                            className={`relative aspect-[3/4] w-14 shrink-0 overflow-hidden bg-karima-base transition-all duration-200 focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none sm:w-16 lg:w-[72px] xl:w-[76px] ${
                                idx === safeIndex
                                    ? 'opacity-100 ring-1 ring-karima-brand ring-offset-1'
                                    : 'opacity-55 hover:opacity-100'
                            }`}
                        >
                            <img
                                src={img}
                                alt={`${productName} — ${idx + 1}`}
                                loading="lazy"
                                decoding="async"
                                className="h-full w-full object-cover object-top"
                            />
                        </button>
                    ))}
                </div>
            )}

            {/* Main Edge-to-Edge 3:4 Portrait Fashion Stage (Full 60% Column Width) */}
            <div
                onTouchStart={handleTouchStart}
                onTouchEnd={handleTouchEnd}
                className="group relative order-1 aspect-[3/4] w-full overflow-hidden bg-karima-base"
            >
                {currentImage ? (
                    <button
                        type="button"
                        onClick={handleStageClick}
                        onPointerDown={handleStagePointerDown}
                        onPointerMove={handleStagePointerMove}
                        onPointerUp={handleStagePointerUp}
                        onPointerCancel={handleStagePointerUp}
                        aria-pressed={isZoomed}
                        aria-label={
                            isZoomed
                                ? locale === 'en'
                                    ? 'Zoom out product photo'
                                    : 'Perkecil foto produk'
                                : locale === 'en'
                                  ? 'Zoom in product photo'
                                  : 'Perbesar foto produk'
                        }
                        className={`block h-full w-full overflow-hidden focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none ${
                            isZoomed
                                ? 'cursor-zoom-out touch-none'
                                : 'cursor-zoom-in'
                        }`}
                    >
                        <img
                            src={currentImage}
                            alt={`${productName} — ${safeIndex + 1}`}
                            loading="eager"
                            fetchPriority="high"
                            draggable={false}
                            style={
                                isZoomed
                                    ? {
                                          transformOrigin: `${zoomOrigin.x}% ${zoomOrigin.y}%`,
                                          transform: 'scale(2)',
                                      }
                                    : undefined
                            }
                            className="h-full w-full object-cover object-top transition-transform duration-300 ease-out select-none"
                        />
                    </button>
                ) : (
                    <div className="flex h-full items-center justify-center font-serif text-2xl text-karima-brand/40">
                        {productName}
                    </div>
                )}

                {/* Top-Left Promo / Flash Sale Badge (fades softly during zoom) */}
                {isFlashSale ? (
                    <span
                        className={`pointer-events-none absolute top-3.5 left-3.5 z-10 inline-flex items-center gap-1 bg-karima-sale px-3 py-1.5 text-[11px] font-bold tracking-widest text-[#edd3db] uppercase shadow-sm transition-opacity duration-200 ${
                            isZoomed ? 'opacity-0' : 'opacity-100'
                        }`}
                    >
                        <Zap className="h-3.5 w-3.5 fill-current" />
                        {flashSaleBadge || 'Flash Sale'}
                        {discountPercent ? ` -${discountPercent}%` : ''}
                    </span>
                ) : hasDiscount && discountPercent ? (
                    <span
                        className={`pointer-events-none absolute top-3.5 left-3.5 z-10 bg-karima-sale px-3 py-1.5 text-[11px] font-bold tracking-widest text-[#edd3db] uppercase shadow-sm transition-opacity duration-200 ${
                            isZoomed ? 'opacity-0' : 'opacity-100'
                        }`}
                    >
                        {discountPercent}% OFF
                    </span>
                ) : null}

                {/* Top-Right Wishlist Control */}
                <div className="absolute top-3.5 right-3.5 z-10 flex flex-col gap-2">
                    <button
                        type="button"
                        onClick={onToggleWishlist}
                        aria-label={
                            isWishlisted
                                ? locale === 'en'
                                    ? 'Remove from wishlist'
                                    : 'Hapus dari wishlist'
                                : locale === 'en'
                                  ? 'Save to wishlist'
                                  : 'Simpan ke wishlist'
                        }
                        aria-pressed={isWishlisted}
                        className="flex h-9 w-9 items-center justify-center rounded-full bg-white/90 text-karima-brand shadow-sm backdrop-blur-sm transition hover:bg-white focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none"
                    >
                        <Heart
                            className={`h-4 w-4 transition-colors ${
                                isWishlisted
                                    ? 'fill-rose-600 text-rose-600'
                                    : ''
                            }`}
                            strokeWidth={1.75}
                        />
                    </button>
                </div>

                {/* Prev / Next Navigation Arrows */}
                {galleryImages.length > 1 && !isZoomed && (
                    <>
                        <button
                            type="button"
                            onClick={goPrev}
                            aria-label={
                                locale === 'en'
                                    ? 'Previous image'
                                    : 'Foto sebelumnya'
                            }
                            className="absolute top-1/2 left-3 z-10 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-full bg-white/85 text-karima-brand shadow-sm backdrop-blur-sm transition hover:bg-white lg:opacity-0 lg:group-hover:opacity-100"
                        >
                            <ChevronLeft
                                className="h-5 w-5"
                                strokeWidth={1.5}
                            />
                        </button>
                        <button
                            type="button"
                            onClick={goNext}
                            aria-label={
                                locale === 'en'
                                    ? 'Next image'
                                    : 'Foto berikutnya'
                            }
                            className="absolute top-1/2 right-3 z-10 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-full bg-white/85 text-karima-brand shadow-sm backdrop-blur-sm transition hover:bg-white lg:opacity-0 lg:group-hover:opacity-100"
                        >
                            <ChevronRight
                                className="h-5 w-5"
                                strokeWidth={1.5}
                            />
                        </button>
                    </>
                )}

                {/* Slider Pagination Dots (Mobile & Desktop) */}
                {galleryImages.length > 1 && !isZoomed && (
                    <div className="pointer-events-none absolute right-0 bottom-3.5 left-0 z-10 flex items-center justify-center gap-1.5">
                        {galleryImages.map((img, idx) => (
                            <button
                                key={`${img}-${idx}`}
                                type="button"
                                onClick={() => setActiveIndex(idx)}
                                aria-label={`${productName} — ${idx + 1} / ${galleryImages.length}`}
                                aria-current={
                                    idx === safeIndex ? 'true' : undefined
                                }
                                className={`pointer-events-auto h-1.5 cursor-pointer rounded-full transition-all duration-300 ${
                                    idx === safeIndex
                                        ? 'w-6 bg-white shadow-sm'
                                        : 'w-1.5 bg-white/55 hover:bg-white/85'
                                }`}
                            />
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}
