<?php

use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\CatalogTransferDownloadController;
use App\Http\Controllers\PaymentReceiptDownloadController;
use App\Http\Controllers\Storefront\AccountController;
use App\Http\Controllers\Storefront\CartController;
use App\Http\Controllers\Storefront\CatalogController;
use App\Http\Controllers\Storefront\CheckoutController;
use App\Http\Controllers\Storefront\ContentController;
use App\Http\Controllers\Storefront\HomeController;
use App\Http\Controllers\Storefront\OrderTrackingController;
use App\Http\Controllers\Storefront\RajaOngkirController;
use App\Http\Controllers\Storefront\SitemapController;
use App\Http\Middleware\SetStorefrontLocale;
use App\Support\AuthRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

// Root redirects to default Indonesian storefront
Route::get('/', static fn (): RedirectResponse => redirect()->route('storefront.home', ['lang' => 'id']))->name('home');

// Dynamic XML Sitemap
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

// Expiring signed links for sensitive payment receipts
Route::get('/payment-receipts/{order}', PaymentReceiptDownloadController::class)
    ->whereNumber('order')
    ->middleware(['signed', 'throttle:receipt'])
    ->name('storefront.checkout.receipt.download');

// Storefront AJAX / Form Endpoints
Route::prefix('api')->middleware('throttle:api')->group(function (): void {
    Route::post('/cart/items', [CartController::class, 'addItem'])->name('api.cart.add');
    Route::patch('/cart/items/{cartItem}', [CartController::class, 'updateItem'])->name('api.cart.update');
    Route::delete('/cart/items/{cartItem}', [CartController::class, 'removeItem'])->name('api.cart.remove');
    Route::post('/cart/coupon', [CartController::class, 'applyCoupon'])
        ->middleware('throttle:coupon')
        ->name('api.cart.coupon.apply');
    Route::delete('/cart/coupon', [CartController::class, 'removeCoupon'])->name('api.cart.coupon.remove');
    Route::post('/cart/shipping', [CartController::class, 'setShipping'])->name('api.cart.shipping');

    Route::get('/rajaongkir/destinations', [RajaOngkirController::class, 'destinations'])->name('api.rajaongkir.destinations');
    Route::post('/rajaongkir/cost', [RajaOngkirController::class, 'cost'])
        ->middleware('throttle:rajaongkir')
        ->name('api.rajaongkir.cost');

    Route::post('/newsletter', [ContentController::class, 'subscribeNewsletter'])
        ->middleware('throttle:newsletter')
        ->name('api.newsletter.subscribe');
    Route::post('/reviews', [ContentController::class, 'submitReview'])
        ->middleware(['auth', 'throttle:reviews'])
        ->name('api.reviews.store');
    Route::patch('/reviews/{productReview}', [ContentController::class, 'updateReview'])
        ->middleware(['auth', 'throttle:reviews'])
        ->name('api.reviews.update');
    Route::post('/wishlist/toggle', [AccountController::class, 'toggleWishlist'])
        ->middleware('auth')
        ->name('api.wishlist.toggle');
});

// Localized Storefront Routes (/{lang}/...)
Route::prefix('{lang}')
    ->where(['lang' => 'id|en'])
    ->middleware(SetStorefrontLocale::class)
    ->group(function (): void {
        Route::get('/', [HomeController::class, 'index'])->name('storefront.home');
        Route::get('/flash-sale', [HomeController::class, 'flashSale'])->name('storefront.flash-sale');
        Route::get('/highlights', [HomeController::class, 'highlights'])->name('storefront.highlights');
        Route::get('/under-construction', [HomeController::class, 'underConstruction'])->name('storefront.under-construction');

        Route::get('/collections/{slug}', [CatalogController::class, 'collection'])->name('storefront.collection');
        Route::get('/products/{slug}', [CatalogController::class, 'product'])->name('storefront.product');
        Route::get('/search', [CatalogController::class, 'search'])->name('storefront.search');
        Route::get('/cart', [CartController::class, 'show'])->name('storefront.cart');

        // Checkout & Bank Transfer
        Route::get('/checkout', [CheckoutController::class, 'index'])->name('storefront.checkout');
        Route::post('/checkout', [CheckoutController::class, 'store'])
            ->middleware('throttle:checkout')
            ->name('storefront.checkout.store');
        Route::get('/checkout/confirmation/{orderCode}', [CheckoutController::class, 'confirmation'])->name('storefront.checkout.confirmation');
        Route::post('/checkout/confirmation/{orderCode}/receipt', [CheckoutController::class, 'uploadReceipt'])
            ->middleware('throttle:5,10')
            ->name('storefront.checkout.receipt');
        Route::post('/checkout/confirmation/{orderCode}/cancel', [CheckoutController::class, 'cancel'])
            ->middleware('throttle:checkout')
            ->name('storefront.checkout.cancel');
        Route::post('/checkout/confirmation/{orderCode}/confirm-delivery', [CheckoutController::class, 'confirmDelivery'])
            ->middleware('throttle:checkout')
            ->name('storefront.checkout.confirm-delivery');
        Route::get('/checkout/success/{orderCode}', [CheckoutController::class, 'success'])->name('storefront.checkout.success');

        // Guest order tracking (no login): order code + email
        Route::get('/track-order', [OrderTrackingController::class, 'show'])->name('storefront.track-order');
        Route::post('/track-order', [OrderTrackingController::class, 'lookup'])
            ->middleware('throttle:track-order')
            ->name('storefront.track-order.lookup');

        // Customer Account
        Route::middleware('auth')->prefix('account')->group(function (): void {
            Route::get('/', [AccountController::class, 'index'])->name('storefront.account');
            Route::get('/history', [AccountController::class, 'history'])->name('storefront.account.history');
            Route::get('/wishlist', [AccountController::class, 'wishlist'])->name('storefront.account.wishlist');

            Route::middleware('throttle:account-write')->group(function (): void {
                Route::patch('/profile', [AccountController::class, 'updateProfile'])->name('storefront.account.profile.update');
                Route::patch('/email', [AccountController::class, 'updateEmail'])->name('storefront.account.email.update');
                Route::put('/password', [AccountController::class, 'updatePassword'])->name('storefront.account.password.update');

                Route::post('/addresses', [AccountController::class, 'storeAddress'])->name('storefront.account.addresses.store');
                Route::patch('/addresses/{address}', [AccountController::class, 'updateAddress'])->name('storefront.account.addresses.update');
                Route::delete('/addresses/{address}', [AccountController::class, 'destroyAddress'])->name('storefront.account.addresses.destroy');
                Route::patch('/addresses/{address}/default', [AccountController::class, 'setDefaultAddress'])->name('storefront.account.addresses.default');
            });
        });

        // Legacy auth URL aliases -> Fortify
        Route::get('/sign-in', static fn (): RedirectResponse => redirect('/login'))->name('storefront.sign-in');
        Route::get('/sign-up', static fn (): RedirectResponse => redirect('/register'))->name('storefront.sign-up');
        Route::get('/forgot-password', static fn (): RedirectResponse => redirect('/forgot-password'))->name('storefront.forgot-password');
        Route::get('/password-reset', static function (Request $request): RedirectResponse {
            $token = trim((string) $request->query('token', ''));
            if ($token !== '') {
                $email = $request->query('email');

                return redirect()->route('password.reset', array_filter([
                    'token' => $token,
                    'email' => is_string($email) && $email !== '' ? $email : null,
                ]));
            }

            return redirect('/forgot-password');
        })->name('storefront.password-reset');

        // Blog & Content Pages
        Route::get('/blog', [ContentController::class, 'blogIndex'])->name('storefront.blog');
        Route::get('/blog/{slug}', [ContentController::class, 'blogShow'])->name('storefront.blog.show');
        Route::get('/contact', [ContentController::class, 'contact'])->name('storefront.contact');
        Route::post('/contact', [ContentController::class, 'submitContact'])
            ->middleware('throttle:contact')
            ->name('storefront.contact.submit');

        Route::get('/about', [ContentController::class, 'about'])->name('storefront.page.about');
        Route::get('/faq', [ContentController::class, 'faq'])->name('storefront.page.faq');
        Route::get('/how-to-buy', [ContentController::class, 'howToBuy'])->name('storefront.page.how-to-buy');
        Route::get('/privacy', [ContentController::class, 'privacy'])->name('storefront.page.privacy');
        Route::get('/shipping', [ContentController::class, 'shipping'])->name('storefront.page.shipping');
        Route::get('/terms', [ContentController::class, 'terms'])->name('storefront.page.terms');

        foreach (['returns', 'community', 'size-guide'] as $staticSlug) {
            Route::get("/{$staticSlug}", [ContentController::class, 'page'])
                ->defaults('slug', $staticSlug)
                ->name("storefront.page.{$staticSlug}");
        }

        // Dynamic CMS pages stay last inside {lang} so explicit storefront routes win.
        Route::get('/{slug}', [ContentController::class, 'page'])
            ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
            ->name('storefront.page.show');
    });

// Legacy non-localized SEO redirects (301)
Route::get('/flash-sale', static fn (): RedirectResponse => redirect('/id/flash-sale', 301));

foreach (['products/{slug}', 'collections/{slug}', 'blog/{slug}'] as $legacyPattern) {
    Route::get("/{$legacyPattern}", static fn (string $slug): RedirectResponse => redirect('/id/'.str_replace('{slug}', $slug, $legacyPattern), 301));
}

Route::middleware(['guest:customer', 'throttle:login'])->prefix('auth/google')->name('auth.google.')->group(function (): void {
    Route::get('/redirect', [GoogleAuthController::class, 'redirect'])->name('redirect');
    Route::get('/callback', [GoogleAuthController::class, 'callback'])->name('callback');
});

Route::middleware(['auth:customer,web'])->get('dashboard', static function (Request $request): SymfonyResponse {
    return AuthRedirect::intendedResponse($request);
})->name('dashboard');

Route::middleware(['auth:web'])->prefix('admin/catalog-transfers')->name('admin.catalog-transfers.')->group(function (): void {
    Route::get('/template', [CatalogTransferDownloadController::class, 'template'])
        ->name('template');
    Route::get('/{transfer}/download/{kind?}', [CatalogTransferDownloadController::class, 'download'])
        ->whereIn('kind', ['result', 'errors'])
        ->middleware('signed')
        ->name('download');
});

require __DIR__.'/settings.php';
