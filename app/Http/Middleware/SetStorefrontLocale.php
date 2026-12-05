<?php

namespace App\Http\Middleware;

use App\Models\SiteSetting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

class SetStorefrontLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $lang = $request->route('lang');
        $locale = is_string($lang) && in_array($lang, ['id', 'en'], true) ? $lang : 'id';

        app()->setLocale($locale);
        URL::defaults(['lang' => $locale]);

        $settings = SiteSetting::current();
        $isAdmin = ($request->user()?->isAdmin() ?? false)
            || ($request->user('web')?->isAdmin() ?? false);

        if (
            $settings->under_construction
            && ! $isAdmin
            && ! $request->routeIs('storefront.under-construction')
        ) {
            return redirect()->route('storefront.under-construction', ['lang' => $locale]);
        }

        return $next($request);
    }
}
