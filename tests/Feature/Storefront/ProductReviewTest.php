<?php

use App\Enums\OrderState;
use App\Enums\ReviewState;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

function createReviewTestProduct(string $slug = 'abaya-safiya', bool $enabled = true): array
{
    $product = Product::query()->create([
        'slug' => $slug,
        'name' => ['id' => 'Abaya Safiya', 'en' => 'Safiya Abaya'],
        'is_enabled' => $enabled,
    ]);

    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => strtoupper($slug).'-M',
        'name' => ['id' => 'Ukuran M', 'en' => 'Size M'],
        'price' => 450000,
        'stock_on_hand' => 10,
    ]);

    return [$product, $variant];
}

function createOrderForProduct(User $user, Product $product, ProductVariant $variant, OrderState $state): Order
{
    $order = Order::query()->create([
        'code' => 'KRM-'.strtoupper(bin2hex(random_bytes(4))),
        'user_id' => $user->id,
        'customer_email' => $user->email,
        'customer_name' => $user->name,
        'state' => $state,
        'shipping_address' => ['street_line1' => 'Jl. Melati No. 1', 'city' => 'Jakarta'],
        'subtotal' => 450000,
        'discount_total' => 0,
        'shipping_total' => 15000,
        'grand_total' => 465000,
        'placed_at' => now()->subDays(5),
        'delivered_at' => $state === OrderState::Delivered ? now()->subDay() : null,
    ]);

    $order->items()->create([
        'product_id' => $product->id,
        'product_variant_id' => $variant->id,
        'product_name' => 'Abaya Safiya',
        'variant_name' => 'Ukuran M',
        'sku' => $variant->sku,
        'unit_price' => 450000,
        'discount_amount' => 0,
        'quantity' => 1,
        'line_total' => 450000,
        'weight' => 400,
    ]);

    return $order;
}

test('guests cannot submit product reviews', function (): void {
    [$product] = createReviewTestProduct();

    $this->post('/api/reviews', [
        'product_id' => $product->id,
        'rating' => 5,
        'summary' => 'Bahan sangat adem',
        'body' => 'Jahitannya rapi sekali dan sangat nyaman dipakai harian.',
    ])->assertUnauthorized();

    expect(ProductReview::query()->count())->toBe(0);
});

test('authenticated user without a delivered order cannot submit a review', function (): void {
    [$product, $variant] = createReviewTestProduct();
    $user = User::factory()->create();

    // Even if user has a Paid or Shipped order, review is not allowed until Delivered.
    createOrderForProduct($user, $product, $variant, OrderState::Shipped);

    $this->actingAs($user)
        ->withHeader('X-Inertia', 'true')
        ->from('/id/products/'.$product->slug)
        ->post('/api/reviews', [
            'product_id' => $product->id,
            'rating' => 5,
            'summary' => 'Belum sampai tapi bagus',
            'body' => 'Saya belum terima barangnya namun sudah coba kirim ulasan.',
        ])
        ->assertRedirect('/id/products/'.$product->slug)
        ->assertSessionHasErrors('product_id');

    expect(ProductReview::query()->count())->toBe(0);
});

test('verified buyer can submit only one review per product and cannot spoof author name', function (): void {
    [$product, $variant] = createReviewTestProduct();
    $buyer = User::factory()->create(['name' => 'Aisyah Rahma']);
    $order = createOrderForProduct($buyer, $product, $variant, OrderState::Delivered);

    // First review succeeds
    $this->actingAs($buyer)
        ->withHeader('X-Inertia', 'true')
        ->from('/id/products/'.$product->slug)
        ->post('/api/reviews', [
            'product_id' => $product->id,
            'rating' => 5,
            'author_name' => 'Nama Palsu',
            'summary' => 'Bahan jatuh elegan',
            'body' => 'Kainnya lembut, tidak menerawang, dan warna sesuai foto katalog.',
        ])
        ->assertRedirect('/id/products/'.$product->slug)
        ->assertSessionHas('success');

    $review = ProductReview::query()->firstOrFail();
    expect($review->user_id)->toBe($buyer->id)
        ->and($review->order_id)->toBe($order->id)
        ->and($review->author_name)->toBe('Aisyah Rahma')
        ->and($review->is_verified_purchase)->toBeTrue()
        ->and($review->state)->toBe(ReviewState::Pending);

    // Second review attempt is blocked (both Inertia redirect and raw API 422)
    $this->actingAs($buyer)
        ->withHeader('X-Inertia', 'true')
        ->from('/id/products/'.$product->slug)
        ->post('/api/reviews', [
            'product_id' => $product->id,
            'rating' => 4,
            'summary' => 'Ulasan kedua',
            'body' => 'Mencoba mengirim ulasan kedua untuk produk yang sama.',
        ])
        ->assertRedirect('/id/products/'.$product->slug)
        ->assertSessionHasErrors('product_id');

    $this->flushHeaders()
        ->actingAs($buyer)
        ->post('/api/reviews', [
            'product_id' => $product->id,
            'rating' => 4,
            'summary' => 'Ulasan kedua via API',
            'body' => 'Mencoba mengirim ulasan kedua lewat JSON API.',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('product_id');

    expect(ProductReview::query()->where('product_id', $product->id)->where('user_id', $buyer->id)->count())->toBe(1);
});

test('database enforces unique review per product and user', function (): void {
    [$product] = createReviewTestProduct();
    $user = User::factory()->create();

    ProductReview::query()->create([
        'product_id' => $product->id,
        'user_id' => $user->id,
        'author_name' => $user->name,
        'rating' => 5,
        'summary' => 'Review pertama',
        'body' => 'Kualitas bahan sangat memuaskan untuk harga ini.',
        'is_verified_purchase' => true,
        'state' => ReviewState::Approved,
    ]);

    expect(fn () => ProductReview::query()->create([
        'product_id' => $product->id,
        'user_id' => $user->id,
        'author_name' => $user->name,
        'rating' => 4,
        'summary' => 'Review duplikat',
        'body' => 'Seharusnya gagal di level unique constraint database.',
        'is_verified_purchase' => true,
        'state' => ReviewState::Pending,
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('owner can edit their own review and state returns to pending moderation while others get 403', function (): void {
    [$product, $variant] = createReviewTestProduct();
    $owner = User::factory()->create(['name' => 'Fatimah']);
    $otherUser = User::factory()->create(['name' => 'Zainab']);
    $order = createOrderForProduct($owner, $product, $variant, OrderState::Delivered);

    $review = ProductReview::query()->create([
        'product_id' => $product->id,
        'user_id' => $owner->id,
        'order_id' => $order->id,
        'author_name' => $owner->name,
        'rating' => 4,
        'summary' => 'Bagus tapi agak panjang',
        'body' => 'Bahannya adem sekali, hanya bagian lengan sedikit kepanjangan.',
        'is_verified_purchase' => true,
        'state' => ReviewState::Approved,
    ]);

    // Another user cannot edit
    $this->actingAs($otherUser)
        ->patch("/api/reviews/{$review->id}", [
            'rating' => 1,
            'summary' => 'Coba ubah punya orang',
            'body' => 'Tidak boleh diizinkan mengubah ulasan pengguna lain.',
        ])
        ->assertForbidden();

    // Owner can edit -> returns to pending
    $this->actingAs($owner)
        ->from('/id/products/'.$product->slug)
        ->patch("/api/reviews/{$review->id}", [
            'rating' => 5,
            'summary' => 'Setelah dicuci makin nyaman',
            'body' => 'Ternyata setelah dipakai seharian sangat adem dan nyaman sekali.',
        ])
        ->assertRedirect('/id/products/'.$product->slug)
        ->assertSessionHas('success');

    $review->refresh();
    expect($review->rating)->toBe(5)
        ->and($review->summary)->toBe('Setelah dicuci makin nyaman')
        ->and($review->state)->toBe(ReviewState::Pending);
});

test('disabled products and short review text fail validation', function (): void {
    [$disabledProduct, $variant] = createReviewTestProduct('abaya-draft', false);
    $buyer = User::factory()->create();
    createOrderForProduct($buyer, $disabledProduct, $variant, OrderState::Delivered);

    $this->actingAs($buyer)
        ->withHeader('X-Inertia', 'true')
        ->from('/id')
        ->post('/api/reviews', [
            'product_id' => $disabledProduct->id,
            'rating' => 5,
            'summary' => 'OK',
            'body' => 'Pendek',
        ])
        ->assertSessionHasErrors(['product_id', 'summary', 'body']);
});

test('product detail page exposes accurate review summary and user review eligibility context', function (): void {
    [$product, $variant] = createReviewTestProduct();
    $existingReviewer = User::factory()->create(['name' => 'Maryam']);
    $eligibleBuyer = User::factory()->create(['name' => 'Khadijah']);
    $nonBuyer = User::factory()->create(['name' => 'Hafsah']);

    $existingOrder = createOrderForProduct($existingReviewer, $product, $variant, OrderState::Delivered);
    createOrderForProduct($eligibleBuyer, $product, $variant, OrderState::Delivered);

    ProductReview::query()->create([
        'product_id' => $product->id,
        'user_id' => $existingReviewer->id,
        'order_id' => $existingOrder->id,
        'author_name' => $existingReviewer->name,
        'rating' => 5,
        'summary' => 'Sangat direkomendasikan',
        'body' => 'Kualitas kain premium dan jahitannya sangat rapi sekali.',
        'is_verified_purchase' => true,
        'state' => ReviewState::Approved,
    ]);

    // Guest sees approved review summary, cannot review
    $this->get('/id/products/'.$product->slug)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.review_summary.total', 1)
            ->where('product.review_summary.average', 5)
            ->where('product.review_summary.breakdown.5', 1)
            ->where('product.review_context.is_authenticated', false)
            ->where('product.review_context.can_review', false)
            ->where('product.review_context.user_review', null));

    // Authenticated non-buyer cannot review
    $this->actingAs($nonBuyer)
        ->get('/id/products/'.$product->slug)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.review_context.is_authenticated', true)
            ->where('product.review_context.has_verified_purchase', false)
            ->where('product.review_context.can_review', false));

    // Verified buyer who hasn't reviewed yet can review
    $this->actingAs($eligibleBuyer)
        ->get('/id/products/'.$product->slug)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.review_context.is_authenticated', true)
            ->where('product.review_context.has_verified_purchase', true)
            ->where('product.review_context.can_review', true)
            ->where('product.review_context.user_review', null));

    // Buyer who already reviewed sees their own review and can_review = false
    $this->actingAs($existingReviewer)
        ->get('/id/products/'.$product->slug)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.review_context.can_review', false)
            ->where('product.review_context.user_review.summary', 'Sangat direkomendasikan')
            ->where('product.review_context.user_review.state', 'approved'));
});
