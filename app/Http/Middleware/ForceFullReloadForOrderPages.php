<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pages whose URL carries an order code (a bearer secret) must be entered through a
 * real document load, never an Inertia (history.pushState) visit.
 *
 * Why: when the visitor arrives from any other storefront page, the tracking scripts
 * (Meta Pixel, gtag) are already running in memory. They hook history.pushState and
 * would report the order-code URL. A hard load of these routes does not include the
 * tracking scripts at all (see $hideAnalytics in resources/views/app.blade.php).
 */
class ForceFullReloadForOrderPages
{
    /** @var array<int, string> */
    private const array ROUTES = [
        'storefront.checkout.confirmation',
        'storefront.checkout.success',
        'storefront.track-order',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->shouldForceReload($request)) {
            return $next($request);
        }

        // Keep flash messages (e.g. "receipt uploaded") alive for the hard load.
        if ($request->hasSession()) {
            $request->session()->reflash();
        }

        return Inertia::location($request->fullUrl());
    }

    private function shouldForceReload(Request $request): bool
    {
        if (! $request->isMethod('GET') || ! $request->headers->has('X-Inertia')) {
            return false;
        }

        if (! $request->routeIs(...self::ROUTES)) {
            return false;
        }

        // Polling / partial reloads of the page the visitor is already on.
        if ($request->headers->has('X-Inertia-Partial-Component')) {
            return false;
        }

        // Same-page follow-ups (e.g. cancel/upload then back()). No Referer means
        // unknown origin of the visit, so take the safe path and reload.
        $referer = $request->headers->get('referer');
        $refererPath = is_string($referer) ? parse_url($referer, PHP_URL_PATH) : null;

        return ! (is_string($refererPath) && rawurldecode($refererPath) === rawurldecode($request->getPathInfo()));
    }
}
