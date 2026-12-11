<?php

namespace App\Support;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class AuthRedirect
{
    /**
     * Resolve the post-authentication home URL for the given user.
     */
    public static function homeFor(?Authenticatable $user, ?Request $request = null): string
    {
        if (self::canAccessAdminPanel($user)) {
            return Filament::getPanel('admin')->getUrl();
        }

        $locale = self::resolveLocale($user, $request);

        return route('storefront.account', ['lang' => $locale], absolute: false);
    }

    /**
     * Build a redirect response (supporting Inertia external redirects to Filament).
     */
    public static function intendedResponse(Request $request, ?Authenticatable $user = null, string $querySuffix = ''): Response
    {
        $resolvedUser = $user ?? self::resolveAuthenticatedUser($request);
        $defaultUrl = self::homeFor($resolvedUser, $request).$querySuffix;
        $targetUrl = redirect()->intended($defaultUrl)->getTargetUrl();

        if (self::canAccessAdminPanel($resolvedUser) || self::isAdminUrl($targetUrl)) {
            return Inertia::location($targetUrl);
        }

        return redirect()->to($targetUrl);
    }

    /**
     * Resolve the currently authenticated user across customer and staff guards.
     */
    public static function resolveAuthenticatedUser(Request $request): ?Authenticatable
    {
        return $request->user() ?? auth()->guard('web')->user();
    }

    private static function canAccessAdminPanel(?Authenticatable $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        return $user->canAccessPanel(Filament::getPanel('admin'));
    }

    private static function resolveLocale(?Authenticatable $user, ?Request $request): string
    {
        $userLocale = $user instanceof User ? $user->locale : null;

        if (is_string($userLocale) && in_array($userLocale, ['id', 'en'], true)) {
            return $userLocale;
        }

        $routeLang = $request?->route('lang');
        if (is_string($routeLang) && in_array($routeLang, ['id', 'en'], true)) {
            return $routeLang;
        }

        $appLocale = app()->getLocale();

        return in_array($appLocale, ['id', 'en'], true) ? $appLocale : 'id';
    }

    private static function isAdminUrl(string $url): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $adminPath = '/'.trim((string) Filament::getPanel('admin')->getPath(), '/');

        return $path === $adminPath || str_starts_with($path, $adminPath.'/');
    }
}
