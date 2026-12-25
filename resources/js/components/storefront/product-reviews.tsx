import { Link, useForm, usePage } from '@inertiajs/react';
import { BadgeCheck, Check, Pencil, Share2, Star } from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import { type StorefrontSharedProps } from '@/layouts/storefront-layout';

export interface ProductReviewItem {
    id: number;
    author: string;
    summary: string;
    body: string;
    rating: number;
    is_verified_purchase?: boolean;
    state?: 'pending' | 'approved' | 'rejected';
    created_at?: string | null;
    updated_at?: string | null;
}

export interface ProductReviewSummary {
    total: number;
    average: number;
    breakdown: Record<number, number>;
}

export interface ProductReviewContext {
    can_review: boolean;
    is_authenticated: boolean;
    has_verified_purchase: boolean;
    user_review: ProductReviewItem | null;
}

interface ProductReviewsProps {
    productId: number;
    productName: string;
    reviews: ProductReviewItem[];
    reviewSummary?: ProductReviewSummary;
    reviewContext?: ProductReviewContext;
    locale: string;
}

type ReviewSort = 'latest' | 'highest' | 'lowest';

export function ProductReviews({
    productId,
    productName,
    reviews,
    reviewSummary,
    reviewContext,
    locale,
}: ProductReviewsProps) {
    const { auth } = usePage<StorefrontSharedProps>().props;
    const [sectionOpen, setSectionOpen] = useState(true);
    const [showForm, setShowForm] = useState(false);
    const [isEditing, setIsEditing] = useState(false);
    const [submittedSuccess, setSubmittedSuccess] = useState(false);
    const [hoverRating, setHoverRating] = useState(0);
    const [activeStarFilter, setActiveStarFilter] = useState<number | null>(
        null,
    );
    const [sortBy, setSortBy] = useState<ReviewSort>('latest');
    const [sharedReviewId, setSharedReviewId] = useState<number | null>(null);

    const userReview = reviewContext?.user_review ?? null;
    const canReview = reviewContext?.can_review ?? false;
    const isAuthenticated =
        reviewContext?.is_authenticated ?? auth.user !== null;
    const hasVerifiedPurchase = reviewContext?.has_verified_purchase ?? false;

    const form = useForm({
        product_id: productId,
        rating: userReview?.rating ?? 5,
        summary: userReview?.summary ?? '',
        body: userReview?.body ?? '',
    });

    const totalReviews = reviewSummary?.total ?? reviews.length;
    const averageRating =
        reviewSummary?.average ??
        (totalReviews > 0
            ? reviews.reduce((sum, item) => sum + item.rating, 0) / totalReviews
            : 0);

    const starBreakdown = useMemo<Record<number, number>>(() => {
        if (reviewSummary?.breakdown) {
            return reviewSummary.breakdown;
        }
        return {
            5: reviews.filter((r) => r.rating === 5).length,
            4: reviews.filter((r) => r.rating === 4).length,
            3: reviews.filter((r) => r.rating === 3).length,
            2: reviews.filter((r) => r.rating === 2).length,
            1: reviews.filter((r) => r.rating === 1).length,
        };
    }, [reviewSummary, reviews]);

    const displayedReviews = useMemo(() => {
        const filtered =
            activeStarFilter === null
                ? [...reviews]
                : reviews.filter((item) => item.rating === activeStarFilter);

        if (sortBy === 'highest') {
            filtered.sort((a, b) => b.rating - a.rating);
        } else if (sortBy === 'lowest') {
            filtered.sort((a, b) => a.rating - b.rating);
        }

        return filtered;
    }, [reviews, activeStarFilter, sortBy]);

    function openCreateForm() {
        form.clearErrors();
        form.setData({
            product_id: productId,
            rating: 5,
            summary: '',
            body: '',
        });
        setIsEditing(false);
        setSubmittedSuccess(false);
        setShowForm(true);
    }

    function openEditForm() {
        if (!userReview) {
            return;
        }
        form.clearErrors();
        form.setData({
            product_id: productId,
            rating: userReview.rating,
            summary: userReview.summary,
            body: userReview.body,
        });
        setIsEditing(true);
        setSubmittedSuccess(false);
        setShowForm(true);
    }

    function handleSubmit(e: FormEvent) {
        e.preventDefault();

        if (isEditing && userReview) {
            form.patch(`/api/reviews/${userReview.id}`, {
                preserveScroll: true,
                onSuccess: () => {
                    setShowForm(false);
                    setIsEditing(false);
                    setSubmittedSuccess(true);
                },
            });

            return;
        }

        form.post('/api/reviews', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('summary', 'body');
                form.setData('rating', 5);
                setShowForm(false);
                setSubmittedSuccess(true);
            },
        });
    }

    function handleShareReview(reviewId: number) {
        if (typeof window === 'undefined') {
            return;
        }
        const url = `${window.location.origin}${window.location.pathname}#review-${reviewId}`;
        if (navigator.clipboard) {
            void navigator.clipboard.writeText(url);
        }
        setSharedReviewId(reviewId);
        window.setTimeout(() => {
            setSharedReviewId((current) =>
                current === reviewId ? null : current,
            );
        }, 2000);
    }

    function renderReviewAction() {
        if (userReview) {
            return (
                <button
                    type="button"
                    onClick={() => {
                        if (showForm) {
                            setShowForm(false);
                        } else {
                            openEditForm();
                        }
                    }}
                    className="inline-flex items-center gap-2 border border-karima-brand/30 px-5 py-2.5 text-[10px] font-medium tracking-[0.25em] text-karima-brand uppercase transition-colors hover:border-karima-brand hover:bg-karima-brand hover:text-[#edd3db]"
                >
                    <Pencil className="h-3 w-3" />
                    {showForm
                        ? locale === 'en'
                            ? 'Close Form'
                            : 'Tutup Form'
                        : locale === 'en'
                          ? 'Edit Your Review'
                          : 'Edit Ulasan Anda'}
                </button>
            );
        }

        if (canReview) {
            return (
                <button
                    type="button"
                    onClick={() => {
                        if (showForm) {
                            setShowForm(false);
                        } else {
                            openCreateForm();
                        }
                    }}
                    className="border border-karima-brand/30 px-5 py-2.5 text-[10px] font-medium tracking-[0.25em] text-karima-brand uppercase transition-colors hover:border-karima-brand hover:bg-karima-brand hover:text-[#edd3db]"
                >
                    {showForm
                        ? locale === 'en'
                            ? 'Close Form'
                            : 'Tutup Form'
                        : locale === 'en'
                          ? 'Write a Review'
                          : 'Tulis Ulasan'}
                </button>
            );
        }

        if (!isAuthenticated) {
            return (
                <Link
                    href="/login"
                    className="inline-block border border-karima-brand/30 px-5 py-2.5 text-[10px] font-medium tracking-[0.25em] text-karima-brand uppercase transition-colors hover:border-karima-brand hover:bg-karima-brand hover:text-[#edd3db]"
                >
                    {locale === 'en'
                        ? 'Sign in to Review'
                        : 'Masuk untuk Mengulas'}
                </Link>
            );
        }

        if (!hasVerifiedPurchase) {
            return (
                <p className="max-w-xs text-xs leading-relaxed font-light text-karima-ink/60">
                    {locale === 'en'
                        ? 'Reviews are reserved for verified customers whose order for this item has been delivered.'
                        : 'Ulasan hanya tersedia bagi pelanggan yang telah membeli produk ini dan pesanannya berstatus Selesai.'}
                </p>
            );
        }

        return null;
    }

    function renderReviewStateBadge(
        state?: 'pending' | 'approved' | 'rejected',
    ) {
        if (state === 'approved') {
            return (
                <span className="border border-emerald-700/20 bg-emerald-50 px-2.5 py-0.5 text-[10px] font-medium tracking-wider text-emerald-800 uppercase">
                    {locale === 'en' ? 'Published' : 'Dipublikasikan'}
                </span>
            );
        }
        if (state === 'rejected') {
            return (
                <span className="border border-karima-sale/30 bg-red-50 px-2.5 py-0.5 text-[10px] font-medium tracking-wider text-karima-sale uppercase">
                    {locale === 'en' ? 'Needs Revision' : 'Ditolak Moderasi'}
                </span>
            );
        }

        return (
            <span className="border border-amber-700/20 bg-amber-50 px-2.5 py-0.5 text-[10px] font-medium tracking-wider text-amber-800 uppercase">
                {locale === 'en' ? 'Pending Moderation' : 'Menunggu Moderasi'}
            </span>
        );
    }

    return (
        <section
            id="reviews"
            className="mt-10 w-full scroll-mt-24 border-t border-karima-brand/10 lg:mt-16"
        >
            {/* Karima Minimalist Disclosure Header with + / - Hairline Toggle */}
            <button
                type="button"
                onClick={() => setSectionOpen((prev) => !prev)}
                aria-expanded={sectionOpen}
                className="group flex w-full cursor-pointer items-center justify-between py-6 text-left focus-visible:ring-1 focus-visible:ring-karima-brand focus-visible:outline-none"
            >
                <span className="text-[10px] font-medium tracking-[0.25em] text-karima-brand uppercase transition-colors group-hover:text-karima-brand/80">
                    {locale === 'en'
                        ? 'Rating and Review'
                        : 'Penilaian & Ulasan'}
                </span>
                <span className="ml-6 flex items-center" aria-hidden="true">
                    {sectionOpen ? (
                        <span className="h-[1.5px] w-3 bg-karima-brand transition-colors group-hover:bg-karima-brand/75" />
                    ) : (
                        <span className="relative flex h-3 w-3 items-center justify-center">
                            <span className="absolute h-[1.5px] w-3 bg-karima-brand transition-colors group-hover:bg-karima-brand/75" />
                            <span className="absolute h-3 w-[1.5px] bg-karima-brand transition-colors group-hover:bg-karima-brand/75" />
                        </span>
                    )}
                </span>
            </button>

            {sectionOpen && (
                <div className="pb-12">
                    {/* Rating Summary & Interactive 5-Star Distribution Histogram (Karima Style) */}
                    {totalReviews > 0 && (
                        <div className="mb-10 grid grid-cols-1 gap-10 border-b border-karima-brand/10 pb-10 lg:grid-cols-12 lg:gap-12">
                            <div className="flex flex-col justify-center lg:col-span-4">
                                <div className="flex items-baseline gap-4">
                                    <span className="font-serif text-6xl leading-none text-karima-brand">
                                        {averageRating.toFixed(1)}
                                    </span>
                                    <div
                                        className="flex items-center gap-0.5"
                                        aria-label={`${averageRating.toFixed(1)} out of 5 stars`}
                                    >
                                        {[1, 2, 3, 4, 5].map((star) => (
                                            <Star
                                                key={star}
                                                className={`h-5 w-5 shrink-0 ${
                                                    averageRating >= star - 0.25
                                                        ? 'fill-karima-brand text-karima-brand'
                                                        : 'fill-karima-brand/10 text-karima-brand/10'
                                                }`}
                                                aria-hidden="true"
                                            />
                                        ))}
                                    </div>
                                </div>
                                <p className="mt-2.5 text-xs font-light text-karima-brand/60">
                                    {locale === 'en'
                                        ? `Based on ${totalReviews} review${totalReviews > 1 ? 's' : ''}`
                                        : `Berdasarkan ${totalReviews} ulasan`}
                                </p>

                                <div className="mt-6">
                                    {renderReviewAction()}
                                </div>
                            </div>

                            {/* Karima 5-Star Visual Distribution Bars (Clickable Filter) */}
                            <div className="flex flex-col justify-center space-y-2 lg:col-span-8">
                                {[5, 4, 3, 2, 1].map((rating) => {
                                    const count = starBreakdown[rating] ?? 0;
                                    const percentage =
                                        totalReviews > 0
                                            ? (count / totalReviews) * 100
                                            : 0;
                                    const isActiveFilter =
                                        activeStarFilter === rating;

                                    return (
                                        <button
                                            key={rating}
                                            type="button"
                                            disabled={count === 0}
                                            onClick={() =>
                                                setActiveStarFilter((prev) =>
                                                    prev === rating
                                                        ? null
                                                        : rating,
                                                )
                                            }
                                            aria-pressed={isActiveFilter}
                                            className={`group flex w-full items-center py-0.5 text-left text-xs transition-opacity disabled:cursor-default ${
                                                activeStarFilter !== null &&
                                                !isActiveFilter
                                                    ? 'opacity-45 hover:opacity-80'
                                                    : 'opacity-100'
                                            }`}
                                        >
                                            <div className="flex flex-1 items-center">
                                                <div className="flex w-22 shrink-0 items-center gap-0.5 sm:w-24">
                                                    {[1, 2, 3, 4, 5].map(
                                                        (star) => (
                                                            <Star
                                                                key={star}
                                                                className={`h-3.5 w-3.5 shrink-0 ${
                                                                    rating >=
                                                                    star
                                                                        ? isActiveFilter
                                                                            ? 'fill-karima-brand text-karima-brand'
                                                                            : 'fill-karima-brand/55 text-karima-brand/55 group-hover:fill-karima-brand group-hover:text-karima-brand'
                                                                        : 'fill-karima-brand/10 text-karima-brand/10'
                                                                }`}
                                                                aria-hidden="true"
                                                            />
                                                        ),
                                                    )}
                                                </div>
                                                <div className="ml-3 flex-1 sm:ml-4">
                                                    <div className="h-3 w-full overflow-hidden bg-karima-base/80">
                                                        <div
                                                            className={`h-full transition-all duration-500 ${
                                                                isActiveFilter
                                                                    ? 'bg-karima-brand'
                                                                    : 'bg-karima-brand/55 group-hover:bg-karima-brand/80'
                                                            }`}
                                                            style={{
                                                                width: `${percentage}%`,
                                                            }}
                                                        />
                                                    </div>
                                                </div>
                                            </div>
                                            <span className="ml-4 w-10 text-right font-light text-karima-brand/60 tabular-nums">
                                                ({count})
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    )}

                    {/* Moderation Confirmation Notice */}
                    {submittedSuccess && (
                        <div className="mb-8 border border-karima-brand/15 bg-karima-base/45 p-5">
                            <p className="font-serif text-base text-karima-brand">
                                {locale === 'en'
                                    ? 'Thank you for your review'
                                    : 'Terima kasih atas ulasan Anda'}
                            </p>
                            <p className="mt-1 text-xs font-light text-karima-ink/65">
                                {locale === 'en'
                                    ? 'Your review is currently under brief moderation and will appear once approved.'
                                    : 'Ulasan Anda sedang dalam proses moderasi singkat dan akan segera tampil setelah disetujui.'}
                            </p>
                        </div>
                    )}

                    {/* Authenticated User's Own Review Status Card */}
                    {userReview && !showForm && (
                        <div className="mb-8 border border-karima-brand/15 bg-karima-base/30 p-5 md:p-6">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="flex flex-wrap items-center gap-3">
                                    <span className="text-[10px] font-medium tracking-[0.25em] text-karima-brand uppercase">
                                        {locale === 'en'
                                            ? 'Your Review'
                                            : 'Ulasan Anda'}
                                    </span>
                                    {renderReviewStateBadge(userReview.state)}
                                </div>
                                <button
                                    type="button"
                                    onClick={openEditForm}
                                    className="inline-flex items-center gap-1.5 text-[10px] font-medium tracking-[0.2em] text-karima-brand uppercase transition-colors hover:text-karima-brand/70"
                                >
                                    <Pencil className="h-3 w-3" />
                                    {locale === 'en' ? 'Edit' : 'Edit Ulasan'}
                                </button>
                            </div>
                            <div className="mt-3 flex items-center gap-3">
                                <div
                                    className="flex items-center gap-0.5"
                                    aria-label={`${userReview.rating} out of 5 stars`}
                                >
                                    {[1, 2, 3, 4, 5].map((star) => (
                                        <Star
                                            key={star}
                                            className={`h-3.5 w-3.5 shrink-0 ${
                                                userReview.rating >= star
                                                    ? 'fill-karima-brand text-karima-brand'
                                                    : 'fill-karima-brand/10 text-karima-brand/10'
                                            }`}
                                            aria-hidden="true"
                                        />
                                    ))}
                                </div>
                                <h4 className="text-sm font-medium text-karima-brand">
                                    {userReview.summary}
                                </h4>
                            </div>
                            <p className="mt-2 text-sm leading-relaxed font-light text-karima-ink/75">
                                {userReview.body}
                            </p>
                        </div>
                    )}

                    {/* Clean Karima Editorial Review Form */}
                    {showForm && (canReview || (isEditing && userReview)) && (
                        <form
                            onSubmit={handleSubmit}
                            className="mb-10 border border-karima-brand/10 bg-karima-base/25 p-6 md:p-8"
                        >
                            <h3 className="font-serif text-xl text-karima-brand">
                                {isEditing
                                    ? locale === 'en'
                                        ? 'Edit Your Review'
                                        : 'Edit Ulasan Anda'
                                    : locale === 'en'
                                      ? 'Write a Review'
                                      : 'Tulis Ulasan'}
                            </h3>
                            <p className="mt-1 text-xs font-light text-karima-ink/60">
                                {locale === 'en'
                                    ? `Reviewing ${productName} as ${auth.user?.name ?? ''}.`
                                    : `Mengulas ${productName} sebagai ${auth.user?.name ?? ''}.`}
                            </p>

                            {form.errors.product_id && (
                                <div className="mt-4 border border-karima-sale/30 bg-red-50/70 px-4 py-3 text-xs text-karima-sale">
                                    {form.errors.product_id}
                                </div>
                            )}

                            <div className="mt-6 space-y-5">
                                <div>
                                    <span className="block text-[10px] font-medium tracking-[0.25em] text-karima-brand uppercase">
                                        {locale === 'en'
                                            ? 'Your Rating'
                                            : 'Penilaian Anda'}
                                    </span>
                                    <div className="mt-2 flex items-center gap-1">
                                        {[1, 2, 3, 4, 5].map((star) => (
                                            <button
                                                key={star}
                                                type="button"
                                                onClick={() =>
                                                    form.setData('rating', star)
                                                }
                                                onMouseEnter={() =>
                                                    setHoverRating(star)
                                                }
                                                onMouseLeave={() =>
                                                    setHoverRating(0)
                                                }
                                                aria-label={`${star} stars`}
                                                className="p-0.5 transition-transform hover:scale-110 focus-visible:ring-1 focus-visible:ring-karima-brand focus-visible:outline-none"
                                            >
                                                <Star
                                                    className={`h-5 w-5 ${
                                                        (hoverRating ||
                                                            form.data.rating) >=
                                                        star
                                                            ? 'fill-karima-gold text-karima-gold'
                                                            : 'text-karima-brand/20'
                                                    }`}
                                                />
                                            </button>
                                        ))}
                                    </div>
                                    {form.errors.rating && (
                                        <p className="mt-1 text-xs text-karima-sale">
                                            {form.errors.rating}
                                        </p>
                                    )}
                                </div>

                                <div>
                                    <label
                                        htmlFor="review-summary"
                                        className="block text-[10px] font-medium tracking-[0.25em] text-karima-brand uppercase"
                                    >
                                        {locale === 'en'
                                            ? 'Summary'
                                            : 'Judul Singkat'}
                                    </label>
                                    <input
                                        id="review-summary"
                                        type="text"
                                        required
                                        minLength={3}
                                        maxLength={150}
                                        value={form.data.summary}
                                        onChange={(e) =>
                                            form.setData(
                                                'summary',
                                                e.target.value,
                                            )
                                        }
                                        placeholder={
                                            locale === 'en'
                                                ? 'Soft fabric & elegant drape'
                                                : 'Bahan adem dan jatuh elegan'
                                        }
                                        className="mt-1.5 w-full border border-karima-brand/15 bg-white px-3.5 py-2.5 text-sm font-light text-karima-ink placeholder:text-karima-ink/35 focus:border-karima-brand focus:outline-none"
                                    />
                                    {form.errors.summary && (
                                        <p className="mt-1 text-xs text-karima-sale">
                                            {form.errors.summary}
                                        </p>
                                    )}
                                </div>

                                <div>
                                    <label
                                        htmlFor="review-body"
                                        className="block text-[10px] font-medium tracking-[0.25em] text-karima-brand uppercase"
                                    >
                                        {locale === 'en'
                                            ? 'Your Review'
                                            : 'Isi Ulasan'}
                                    </label>
                                    <textarea
                                        id="review-body"
                                        required
                                        rows={4}
                                        minLength={10}
                                        maxLength={1500}
                                        value={form.data.body}
                                        onChange={(e) =>
                                            form.setData('body', e.target.value)
                                        }
                                        placeholder={
                                            locale === 'en'
                                                ? 'Share fit, fabric comfort, and colour accuracy...'
                                                : 'Bagikan pengalaman tentang ukuran, kenyamanan bahan, dan warna...'
                                        }
                                        className="mt-1.5 w-full resize-none border border-karima-brand/15 bg-white px-3.5 py-2.5 text-sm font-light text-karima-ink placeholder:text-karima-ink/35 focus:border-karima-brand focus:outline-none"
                                    />
                                    {form.errors.body && (
                                        <p className="mt-1 text-xs text-karima-sale">
                                            {form.errors.body}
                                        </p>
                                    )}
                                </div>

                                <div className="flex items-center gap-4 pt-1">
                                    <button
                                        type="submit"
                                        disabled={form.processing}
                                        className="bg-karima-brand px-7 py-2.5 text-[10px] font-semibold tracking-[0.25em] text-[#edd3db] uppercase transition-colors hover:bg-black disabled:opacity-50"
                                    >
                                        {form.processing
                                            ? '...'
                                            : isEditing
                                              ? locale === 'en'
                                                  ? 'Save Changes'
                                                  : 'Simpan Perubahan'
                                              : locale === 'en'
                                                ? 'Submit Review'
                                                : 'Kirim Ulasan'}
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setShowForm(false);
                                            setIsEditing(false);
                                        }}
                                        className="text-xs font-light text-karima-ink/55 transition-colors hover:text-karima-brand"
                                    >
                                        {locale === 'en' ? 'Cancel' : 'Batal'}
                                    </button>
                                </div>
                            </div>
                        </form>
                    )}

                    {/* Karima Tab Header Bar + Minimal Sort/Filter Controls */}
                    <div className="mb-8 flex flex-wrap items-end justify-between gap-4 border-b border-karima-brand/10">
                        <div className="flex items-center gap-4">
                            <span className="border-b-2 border-karima-brand pb-3 text-sm font-medium text-karima-brand">
                                {locale === 'en' ? 'Reviews' : 'Ulasan'}
                                <span className="ml-1.5 rounded-full bg-karima-brand/5 px-1.5 py-0.5 align-top text-[10px] opacity-65">
                                    {totalReviews}
                                </span>
                            </span>

                            {activeStarFilter !== null && (
                                <button
                                    type="button"
                                    onClick={() => setActiveStarFilter(null)}
                                    className="mb-2.5 inline-flex items-center gap-1.5 border border-karima-brand/20 px-2.5 py-1 text-[10px] font-light tracking-wider text-karima-brand uppercase transition hover:border-karima-brand"
                                >
                                    {activeStarFilter}★ &times;
                                </button>
                            )}
                        </div>

                        {totalReviews > 1 && (
                            <div className="mb-2.5 flex items-center gap-2">
                                <label
                                    htmlFor="reviews-sort"
                                    className="text-[10px] font-light tracking-[0.2em] text-karima-ink/45 uppercase"
                                >
                                    {locale === 'en' ? 'Sort' : 'Urutkan'}
                                </label>
                                <select
                                    id="reviews-sort"
                                    value={sortBy}
                                    onChange={(e) =>
                                        setSortBy(e.target.value as ReviewSort)
                                    }
                                    className="border border-karima-brand/15 bg-white px-2.5 py-1 text-[11px] font-light text-karima-brand focus:border-karima-brand focus:outline-none"
                                >
                                    <option value="latest">
                                        {locale === 'en' ? 'Latest' : 'Terbaru'}
                                    </option>
                                    <option value="highest">
                                        {locale === 'en'
                                            ? 'Highest Rating'
                                            : 'Rating Tertinggi'}
                                    </option>
                                    <option value="lowest">
                                        {locale === 'en'
                                            ? 'Lowest Rating'
                                            : 'Rating Terendah'}
                                    </option>
                                </select>
                            </div>
                        )}
                    </div>

                    {/* Karima Empty State or Review List */}
                    {totalReviews === 0 ? (
                        <div className="py-10 text-center">
                            <div className="flex flex-col items-center justify-center space-y-4">
                                <div className="flex gap-1" aria-hidden="true">
                                    {[1, 2, 3, 4, 5].map((star) => (
                                        <Star
                                            key={star}
                                            className="h-5 w-5 text-karima-brand/20"
                                            strokeWidth={1.25}
                                        />
                                    ))}
                                </div>
                                <p className="font-serif text-lg text-karima-brand/60">
                                    {locale === 'en'
                                        ? 'Be the first to review this item'
                                        : 'Jadilah yang pertama mengulas produk ini'}
                                </p>
                                {!showForm && !userReview && (
                                    <div className="mt-1">
                                        {renderReviewAction()}
                                    </div>
                                )}
                            </div>
                        </div>
                    ) : displayedReviews.length === 0 ? (
                        <div className="py-10 text-center">
                            <p className="text-sm font-light text-karima-ink/60">
                                {locale === 'en'
                                    ? 'No reviews match the selected rating filter.'
                                    : 'Tidak ada ulasan dengan filter rating tersebut.'}
                            </p>
                        </div>
                    ) : (
                        <div className="space-y-9">
                            {displayedReviews.map((review) => (
                                <article
                                    id={`review-${review.id}`}
                                    key={review.id}
                                    className="flex scroll-mt-24 flex-col space-y-3.5 border-b border-karima-brand/5 pb-9 last:border-0"
                                >
                                    {/* Header: Author Name, Verified Badge & Date */}
                                    <div className="flex flex-wrap items-center justify-between gap-4 text-sm">
                                        <div className="flex flex-wrap items-center gap-2.5">
                                            <h4 className="text-xs font-semibold tracking-wide text-karima-brand uppercase">
                                                {review.author}
                                            </h4>
                                            {review.is_verified_purchase && (
                                                <span className="inline-flex items-center gap-1 text-[10px] font-medium tracking-wider text-emerald-800 uppercase">
                                                    <BadgeCheck
                                                        className="h-3.5 w-3.5"
                                                        aria-hidden="true"
                                                    />
                                                    {locale === 'en'
                                                        ? 'Verified Purchase'
                                                        : 'Pembeli Terverifikasi'}
                                                </span>
                                            )}
                                        </div>
                                        {review.created_at && (
                                            <time
                                                dateTime={review.created_at}
                                                className="text-[10px] font-light tracking-wider text-karima-brand/40 uppercase"
                                            >
                                                {new Date(
                                                    review.created_at,
                                                ).toLocaleDateString(
                                                    locale === 'en'
                                                        ? 'en-GB'
                                                        : 'id-ID',
                                                    {
                                                        day: 'numeric',
                                                        month: 'short',
                                                        year: 'numeric',
                                                    },
                                                )}
                                            </time>
                                        )}
                                    </div>

                                    {/* Rating Stars & Headline */}
                                    <div className="flex items-center gap-3.5">
                                        <div
                                            className="flex items-center gap-0.5"
                                            aria-label={`${review.rating} out of 5 stars`}
                                        >
                                            {[1, 2, 3, 4, 5].map((star) => (
                                                <Star
                                                    key={star}
                                                    className={`h-3.5 w-3.5 shrink-0 ${
                                                        review.rating >= star
                                                            ? 'fill-karima-brand text-karima-brand'
                                                            : 'fill-karima-brand/10 text-karima-brand/10'
                                                    }`}
                                                    aria-hidden="true"
                                                />
                                            ))}
                                        </div>
                                        <h3 className="text-sm font-medium text-karima-brand">
                                            {review.summary}
                                        </h3>
                                    </div>

                                    {/* Review Body (True 300 Light Weight) */}
                                    <p className="text-sm leading-relaxed font-light text-karima-ink/75">
                                        {review.body}
                                    </p>

                                    {/* Footer: Product Name & Share */}
                                    <div className="flex items-center justify-between pt-1.5 text-[10px] font-light tracking-wider text-karima-brand/40 uppercase">
                                        <span>{productName}</span>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                handleShareReview(review.id)
                                            }
                                            className="inline-flex items-center gap-1.5 transition-colors hover:text-karima-brand"
                                        >
                                            {sharedReviewId === review.id ? (
                                                <>
                                                    <Check className="h-3 w-3 text-emerald-700" />
                                                    {locale === 'en'
                                                        ? 'Copied'
                                                        : 'Tersalin'}
                                                </>
                                            ) : (
                                                <>
                                                    <Share2
                                                        className="h-3 w-3"
                                                        strokeWidth={1.5}
                                                    />
                                                    {locale === 'en'
                                                        ? 'Share'
                                                        : 'Bagikan'}
                                                </>
                                            )}
                                        </button>
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </div>
            )}
        </section>
    );
}
