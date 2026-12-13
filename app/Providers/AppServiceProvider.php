<?php

namespace App\Providers;

use App\Http\Controllers\Auth\TwoFactorAuthenticatedSessionController;
use App\Http\Requests\Auth\TwoFactorLoginRequest;
use App\Models\Activity;
use App\Models\Article;
use App\Models\Asset;
use App\Models\CatalogTransfer;
use App\Models\Collection;
use App\Models\ColorSwatch;
use App\Models\Customer;
use App\Models\Facet;
use App\Models\FacetValue;
use App\Models\FeaturedCollection;
use App\Models\HeroBanner;
use App\Models\NewsletterSubscription;
use App\Models\Order;
use App\Models\Page;
use App\Models\PopupBanner;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\PromoBanner;
use App\Models\Promotion;
use App\Models\Role;
use App\Models\Staff;
use App\Models\StockMovement;
use App\Models\User;
use App\Observers\AssetObserver;
use App\Policies\ActivityPolicy;
use App\Policies\ArticlePolicy;
use App\Policies\AssetPolicy;
use App\Policies\CatalogTransferPolicy;
use App\Policies\CollectionPolicy;
use App\Policies\ColorSwatchPolicy;
use App\Policies\FacetPolicy;
use App\Policies\FacetValuePolicy;
use App\Policies\FeaturedCollectionPolicy;
use App\Policies\HeroBannerPolicy;
use App\Policies\NewsletterSubscriptionPolicy;
use App\Policies\OrderPolicy;
use App\Policies\PagePolicy;
use App\Policies\PopupBannerPolicy;
use App\Policies\ProductPolicy;
use App\Policies\ProductReviewPolicy;
use App\Policies\ProductVariantPolicy;
use App\Policies\PromoBannerPolicy;
use App\Policies\PromotionPolicy;
use App\Policies\RolePolicy;
use App\Policies\StockMovementPolicy;
use App\Policies\UserPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\TransportInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            \Laravel\Fortify\Http\Requests\TwoFactorLoginRequest::class,
            TwoFactorLoginRequest::class,
        );

        $this->app->bind(
            \Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController::class,
            TwoFactorAuthenticatedSessionController::class,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
        $this->configureDefaults();
        $this->configureDatabaseSchema();
        $this->configureTrustedProxies();
        $this->configureAuthorization();
        $this->configureMediaLibrary();
        $this->configureBrevoMailer();
    }

    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', static fn (Request $request) => Limit::perMinute(60)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('coupon', static fn (Request $request) => Limit::perMinute(20)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('checkout', static fn (Request $request) => Limit::perMinute(10)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('receipt', static fn (Request $request) => Limit::perMinute(10)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('rajaongkir', static fn (Request $request) => Limit::perMinute(30)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('reviews', static fn (Request $request) => Limit::perMinute(5)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('contact', static fn (Request $request) => Limit::perMinute(5)
            ->by((string) $request->ip()));

        RateLimiter::for('newsletter', static fn (Request $request) => Limit::perMinute(5)
            ->by((string) $request->ip()));

        // Two buckets: per IP (distributed guessing) and per submitted code
        // (repeated attempts against one order).
        RateLimiter::for('track-order', static fn (Request $request) => [
            Limit::perMinute(5)->by('ip:'.$request->ip()),
            Limit::perMinute(3)->by('code:'.$request->ip().'|'.strtoupper(trim((string) $request->input('order_code')))),
        ]);

        RateLimiter::for('account-write', static fn (Request $request) => Limit::perMinute(15)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
    }

    /**
     * Trust the cPanel/Cloudflare reverse proxy so HTTPS URLs, cookies and
     * redirects are generated correctly. Wildcard `*` is rejected in production
     * to prevent IP/host spoofing if the origin IP is ever reached directly.
     */
    protected function configureTrustedProxies(): void
    {
        $trustedProxies = trim((string) config('app.trusted_proxies', ''));

        if ($trustedProxies === '') {
            return;
        }

        if (in_array($trustedProxies, ['*', '**'], true)) {
            TrustProxies::at(
                $this->app->environment('production')
                    ? [
                        '127.0.0.1',
                        '::1',
                        '173.245.48.0/20',
                        '103.21.244.0/22',
                        '103.22.200.0/22',
                        '103.31.4.0/22',
                        '141.101.64.0/18',
                        '108.162.192.0/18',
                        '190.93.240.0/20',
                        '188.114.96.0/20',
                        '197.234.240.0/22',
                        '198.41.128.0/17',
                        '162.158.0.0/15',
                        '104.16.0.0/13',
                        '104.24.0.0/14',
                        '172.64.0.0/13',
                        '131.0.72.0/22',
                    ]
                    : $trustedProxies,
            );

            return;
        }

        TrustProxies::at(
            array_values(array_filter(array_map('trim', explode(',', $trustedProxies)))),
        );
    }

    /**
     * Apply the optional 191-character index prefix only on legacy MySQL
     * hosts that still use the 767-byte InnoDB key limit. Modern cPanel
     * MySQL 8 / MariaDB 10.4 servers support utf8mb4 VARCHAR(255) indexes.
     */
    protected function configureDatabaseSchema(): void
    {
        if ((bool) config('database.legacy_index_limit', false)) {
            Schema::defaultStringLength(191);
        }
    }

    /**
     * Guard media assets so files cannot be deleted while still referenced.
     */
    protected function configureMediaLibrary(): void
    {
        Asset::observe(AssetObserver::class);
    }

    /**
     * Register RBAC policies and Super Admin gate with hard domain safety invariants.
     */
    protected function configureAuthorization(): void
    {
        $policies = [
            Activity::class => ActivityPolicy::class,
            Order::class => OrderPolicy::class,
            Product::class => ProductPolicy::class,
            Collection::class => CollectionPolicy::class,
            Asset::class => AssetPolicy::class,
            ColorSwatch::class => ColorSwatchPolicy::class,
            Facet::class => FacetPolicy::class,
            FacetValue::class => FacetValuePolicy::class,
            ProductVariant::class => ProductVariantPolicy::class,
            StockMovement::class => StockMovementPolicy::class,
            Promotion::class => PromotionPolicy::class,
            Article::class => ArticlePolicy::class,
            Page::class => PagePolicy::class,
            HeroBanner::class => HeroBannerPolicy::class,
            FeaturedCollection::class => FeaturedCollectionPolicy::class,
            PromoBanner::class => PromoBannerPolicy::class,
            PopupBanner::class => PopupBannerPolicy::class,
            ProductReview::class => ProductReviewPolicy::class,
            NewsletterSubscription::class => NewsletterSubscriptionPolicy::class,
            User::class => UserPolicy::class,
            Staff::class => UserPolicy::class,
            Customer::class => UserPolicy::class,
            Role::class => RolePolicy::class,
            CatalogTransfer::class => CatalogTransferPolicy::class,
        ];

        foreach ($policies as $model => $policy) {
            Gate::policy($model, $policy);
        }

        Gate::before(static function (User $user, string $ability, array $arguments): ?bool {
            if (! $user->isSuperAdmin()) {
                return null;
            }

            $target = $arguments[0] ?? null;

            // Never allow self-deletion even for Super Admin
            if ($ability === 'delete' && $target instanceof User && $target->is($user)) {
                return false;
            }

            // Never allow deleting system RBAC roles
            if ($ability === 'delete' && $target instanceof Role && ($target->is_system || $target->isProtectedSystemRole())) {
                return false;
            }

            // Preserve immutable domain ledgers (Orders, StockMovements, Inventory SKU direct CRUD)
            if (in_array($ability, ['create', 'delete', 'deleteAny'], true)) {
                $modelClass = is_object($target) ? $target::class : (is_string($target) ? $target : null);

                if (in_array($modelClass, [Order::class, StockMovement::class, ProductVariant::class], true)) {
                    return false;
                }
            }

            if ($ability === 'update') {
                $modelClass = is_object($target) ? $target::class : (is_string($target) ? $target : null);

                if ($modelClass === StockMovement::class) {
                    return false;
                }
            }

            return true;
        });
    }

    /**
     * Register the Brevo API mail transport.
     */
    protected function configureBrevoMailer(): void
    {
        Mail::extend('brevo', function (): TransportInterface {
            $apiKey = (string) config('services.brevo.key', '');

            return (new BrevoTransportFactory)->create(
                new Dsn('brevo+api', 'default', $apiKey),
            );
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
