<?php

namespace App\Http\Middleware;

use App\Models\SiteSetting;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class SetStorefrontLocale
{
    private const string PREVIEW_COOKIE = 'karima_preview';

    /**
     * Routes a visitor may still reach while the storefront is closed.
     * Login/registration must stay reachable so admins can sign in.
     */
    private const array BYPASS_ROUTE_NAMES = [
        'storefront.under-construction',
        'storefront.sign-in',
        'storefront.sign-up',
        'storefront.forgot-password',
        'storefront.password-reset',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $lang = $request->route('lang');
        $locale = is_string($lang) && in_array($lang, ['id', 'en'], true) ? $lang : 'id';

        app()->setLocale($locale);
        URL::defaults(['lang' => $locale]);

        $settings = SiteSetting::current();

        if (! $settings->under_construction || $this->canBypass($request)) {
            return $next($request);
        }

        // Inertia XHR cannot render a 503 document; reload the same URL so the
        // browser performs a full-page visit that renders the 503 HTML directly.
        if ($request->header('X-Inertia')) {
            return Inertia::location($request->fullUrl());
        }

        // Serve the maintenance page at the exact URL the visitor requested
        // (no redirect), so the browser address bar stays clean (spec).
        return self::maintenanceResponse();
    }

    /**
     * Build the under-construction response. Reused by the dedicated route so
     * admins and direct visitors get the same page even when bypassing.
     */
    public static function maintenanceResponse(): Response
    {
        $settings = SiteSetting::current();
        $locale = app()->getLocale();

        $response = response()->view('storefront.under-construction', [
            'locale' => $locale,
            'storeName' => $settings->store_name ?: 'Karima Syari',
            'logoUrl' => $settings->logoUrl(),
            'title' => $settings->maintenanceTitle($locale),
            'message' => $settings->maintenanceMessage($locale),
            'countdownDate' => $settings->countdown_date,
            'whatsappUrl' => $settings->whatsappUrl(),
            'email' => $settings->admin_email,
            'instagramUrl' => $settings->instagram_url,
            'tiktokUrl' => $settings->tiktok_url,
            'csHours' => $settings->cs_hours,
        ], $settings->under_construction ? Response::HTTP_SERVICE_UNAVAILABLE : Response::HTTP_OK);

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, max-age=0');

        if ($settings->under_construction) {
            $response->headers->set('Retry-After', (string) $settings->retryAfterSeconds());
        }

        return $response;
    }

    private function canBypass(Request $request): bool
    {
        $user = $request->user() ?? $request->user('web');

        if ($user instanceof User && $user->isAdmin()) {
            return true;
        }

        if ($request->routeIs(self::BYPASS_ROUTE_NAMES)) {
            return true;
        }

        return $this->hasPreviewToken($request);
    }

    /**
     * Optional client preview: append ?preview_token=<token> once, the token is
     * then remembered in an encrypted cookie so shared links keep working.
     */
    private function hasPreviewToken(Request $request): bool
    {
        $token = trim((string) config('services.karima.preview_token', ''));

        if ($token === '') {
            return false;
        }

        $provided = $request->query('preview_token');

        if (is_string($provided) && $provided !== '' && hash_equals($token, $provided)) {
            Cookie::queue(self::PREVIEW_COOKIE, $token, 60 * 24 * 7);

            return true;
        }

        $cookie = $request->cookie(self::PREVIEW_COOKIE);

        return is_string($cookie) && $cookie !== '' && hash_equals($token, $cookie);
    }
}
