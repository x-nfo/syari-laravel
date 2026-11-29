<?php

namespace App\Services;

use App\Enums\OrderState;
use App\Enums\ReviewState;
use App\Models\Order;
use App\Models\ProductReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class ProductReviewService
{
    public const DEFAULT_DISPLAY_LIMIT = 50;

    public function findVerifiedOrderForProduct(User $user, int $productId): ?Order
    {
        return Order::query()
            ->where('user_id', $user->id)
            ->where('state', OrderState::Delivered)
            ->whereHas('items', static function ($query) use ($productId): void {
                $query->where('product_id', $productId)
                    ->orWhereHas('variant', static fn ($vq) => $vq->where('product_id', $productId));
            })
            ->latest('delivered_at')
            ->latest('id')
            ->first();
    }

    public function hasVerifiedPurchase(User $user, int $productId): bool
    {
        return $this->findVerifiedOrderForProduct($user, $productId) !== null;
    }

    public function findUserReview(User $user, int $productId): ?ProductReview
    {
        return ProductReview::query()
            ->where('product_id', $productId)
            ->where('user_id', $user->id)
            ->first();
    }

    /**
     * @return EloquentCollection<int, ProductReview>
     */
    public function approvedReviewsForProduct(int $productId, int $limit = self::DEFAULT_DISPLAY_LIMIT): EloquentCollection
    {
        return ProductReview::query()
            ->with('user')
            ->where('product_id', $productId)
            ->where('state', ReviewState::Approved)
            ->latest()
            ->limit($limit)
            ->get();
    }

    /**
     * @return array{total: int, average: float, breakdown: array<int, int>}
     */
    public function reviewSummaryForProduct(int $productId): array
    {
        $rows = ProductReview::query()
            ->selectRaw('rating, COUNT(*) as aggregate')
            ->where('product_id', $productId)
            ->where('state', ReviewState::Approved)
            ->groupBy('rating')
            ->get();

        $breakdown = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $total = 0;
        $weightedSum = 0;

        foreach ($rows as $row) {
            $rating = (int) $row->getAttribute('rating');
            $count = (int) $row->getAttribute('aggregate');
            if ($rating >= 1 && $rating <= 5) {
                $breakdown[$rating] = $count;
                $total += $count;
                $weightedSum += $rating * $count;
            }
        }

        return [
            'total' => $total,
            'average' => $total > 0 ? round($weightedSum / $total, 2) : 0.0,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * @return array{
     *     can_review: bool,
     *     is_authenticated: bool,
     *     has_verified_purchase: bool,
     *     user_review: array<string, mixed>|null
     * }
     */
    public function reviewContextForUser(?User $user, int $productId): array
    {
        if ($user === null) {
            return [
                'can_review' => false,
                'is_authenticated' => false,
                'has_verified_purchase' => false,
                'user_review' => null,
            ];
        }

        $existingReview = $this->findUserReview($user, $productId);
        $hasVerifiedPurchase = $existingReview !== null
            ? ($existingReview->is_verified_purchase || $this->hasVerifiedPurchase($user, $productId))
            : $this->hasVerifiedPurchase($user, $productId);

        return [
            'can_review' => $hasVerifiedPurchase && $existingReview === null,
            'is_authenticated' => true,
            'has_verified_purchase' => $hasVerifiedPurchase,
            'user_review' => $existingReview !== null ? $this->formatReview($existingReview) : null,
        ];
    }

    /**
     * @return array{
     *     id: int,
     *     author: string,
     *     summary: string,
     *     body: string,
     *     rating: int,
     *     is_verified_purchase: bool,
     *     state: string,
     *     created_at: string|null,
     *     updated_at: string|null
     * }
     */
    public function formatReview(ProductReview $review): array
    {
        return [
            'id' => $review->id,
            'author' => $review->author_name !== null && $review->author_name !== ''
                ? $review->author_name
                : ($review->user !== null ? $review->user->name : 'Pelanggan'),
            'summary' => $review->summary,
            'body' => $review->body,
            'rating' => $review->rating,
            'is_verified_purchase' => $review->is_verified_purchase,
            'state' => $review->state->value,
            'created_at' => $review->created_at?->toIso8601String(),
            'updated_at' => $review->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @throws ValidationException
     */
    public function submit(
        User $user,
        int $productId,
        int $rating,
        string $summary,
        string $body,
    ): ProductReview {
        $verifiedOrder = $this->findVerifiedOrderForProduct($user, $productId);
        if ($verifiedOrder === null) {
            throw ValidationException::withMessages([
                'product_id' => 'Anda hanya dapat mengulas produk yang sudah dibeli dan pesanannya berstatus Selesai.',
            ]);
        }

        if ($this->findUserReview($user, $productId) !== null) {
            throw ValidationException::withMessages([
                'product_id' => 'Anda sudah memberikan ulasan untuk produk ini. Silakan edit ulasan Anda jika ingin memperbarui.',
            ]);
        }

        try {
            return ProductReview::query()->create([
                'product_id' => $productId,
                'user_id' => $user->id,
                'order_id' => $verifiedOrder->id,
                'author_name' => $user->name,
                'rating' => $rating,
                'summary' => trim($summary),
                'body' => trim($body),
                'is_verified_purchase' => true,
                'state' => ReviewState::Pending,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'product_id' => 'Anda sudah memberikan ulasan untuk produk ini. Silakan edit ulasan Anda jika ingin memperbarui.',
            ]);
        }
    }

    public function update(
        User $user,
        ProductReview $review,
        int $rating,
        string $summary,
        string $body,
    ): ProductReview {
        abort_if($review->user_id !== $user->id, 403);

        $review->update([
            'author_name' => $user->name,
            'rating' => $rating,
            'summary' => trim($summary),
            'body' => trim($body),
            'state' => ReviewState::Pending,
        ]);

        return $review->refresh();
    }
}
