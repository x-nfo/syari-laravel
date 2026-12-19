@php
    $siteSetting = null;
    try {
        $siteSetting = \App\Models\SiteSetting::current();
    } catch (\Throwable) {
        $siteSetting = null;
    }

    $defaultTitle = $siteSetting?->seo_meta_title ?: ($siteSetting?->store_name ?: config('app.name', 'Karima Syari'));
    $defaultDescription = $siteSetting?->seo_meta_description;
    $siteName = $siteSetting?->store_name ?: config('app.name', 'Karima Syari');
    $canonicalUrl = url()->current();
    $ogImageUrl = $siteSetting?->seoOgImageUrl();
    $customFaviconUrl = $siteSetting?->customFaviconUrl();
    $faviconUrl = $siteSetting?->faviconUrl() ?? \App\Models\SiteSetting::faviconFallbackUrl();
    $faviconIcoUrl = \App\Models\SiteSetting::faviconAssetUrl('favicon.ico');
    $faviconSvgUrl = \App\Models\SiteSetting::faviconAssetUrl('favicon.svg');
    $favicon16Url = \App\Models\SiteSetting::faviconAssetUrl('favicon-16x16.png');
    $favicon32Url = \App\Models\SiteSetting::faviconAssetUrl('favicon-32x32.png');
    $appleTouchIconUrl = \App\Models\SiteSetting::faviconAssetUrl('apple-touch-icon.png');
    $webmanifestUrl = \App\Models\SiteSetting::faviconAssetUrl('site.webmanifest');
    $gaId = $siteSetting?->google_analytics_id;
    $pixelId = $siteSetting?->meta_pixel_id;
    $validGaId = is_string($gaId) && preg_match('/^G-[A-Z0-9]+$/i', $gaId) === 1 ? $gaId : null;
    $validPixelId = is_string($pixelId) && preg_match('/^\d{5,20}$/', $pixelId) === 1 ? $pixelId : null;
    // Order codes in the URL are bearer secrets: never send them to analytics.
    $hideAnalytics = request()->routeIs('storefront.checkout.confirmation', 'storefront.checkout.success', 'storefront.track-order');

    $mediaBaseUrl = (string) config('filesystems.disks.r2.url', config('filesystems.disks.public.url', ''));
    $mediaScheme = parse_url($mediaBaseUrl, PHP_URL_SCHEME);
    $mediaHost = parse_url($mediaBaseUrl, PHP_URL_HOST);
    $mediaOrigin = is_string($mediaScheme) && is_string($mediaHost) ? "{$mediaScheme}://{$mediaHost}" : null;

    $lcpImageUrl = null;
    if (($page['component'] ?? null) === 'storefront/home') {
        $lcpImageUrl = data_get($page, 'props.heroBanners.0.image_url');
    } elseif (($page['component'] ?? null) === 'storefront/collection') {
        $lcpImageUrl = data_get($page, 'props.products.0.image_url');
    }
    $lcpImageUrl = is_string($lcpImageUrl) && $lcpImageUrl !== '' ? $lcpImageUrl : null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @if ($mediaOrigin)
            <link rel="preconnect" href="{{ $mediaOrigin }}" crossorigin>
            <link rel="dns-prefetch" href="{{ $mediaOrigin }}">
        @endif
        @if ($lcpImageUrl)
            <link rel="preload" as="image" href="{{ $lcpImageUrl }}" fetchpriority="high">
        @endif

        @if ($defaultDescription)
            <meta name="description" content="{{ $defaultDescription }}">
            <meta property="og:description" content="{{ $defaultDescription }}">
            <meta name="twitter:description" content="{{ $defaultDescription }}">
        @endif
        <link rel="canonical" href="{{ $canonicalUrl }}">
        <meta property="og:title" content="{{ $defaultTitle }}">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ $siteName }}">
        <meta property="og:url" content="{{ $canonicalUrl }}">
        <meta name="twitter:card" content="{{ $ogImageUrl ? 'summary_large_image' : 'summary' }}">
        <meta name="twitter:title" content="{{ $defaultTitle }}">
        @if ($ogImageUrl)
            <meta property="og:image" content="{{ $ogImageUrl }}">
            <meta name="twitter:image" content="{{ $ogImageUrl }}">
        @endif

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        @if ($customFaviconUrl)
            <link rel="icon" href="{{ $faviconUrl }}">
        @else
            <link rel="icon" href="{{ $faviconIcoUrl }}" sizes="any">
            <link rel="icon" type="image/svg+xml" href="{{ $faviconSvgUrl }}">
            <link rel="icon" type="image/png" sizes="32x32" href="{{ $favicon32Url }}">
            <link rel="icon" type="image/png" sizes="16x16" href="{{ $favicon16Url }}">
        @endif
        <link rel="apple-touch-icon" sizes="180x180" href="{{ $appleTouchIconUrl }}">
        <link rel="manifest" href="{{ $webmanifestUrl }}">

        @fonts

        @if (($validGaId || $validPixelId) && ! $hideAnalytics)
            {{-- Defense in depth: never start trackers on a document whose referrer is an order-code URL. --}}
            <script>
                window.__skipAnalytics = /\/(checkout\/(confirmation|success)|track-order)(\/|\?|$)/.test(document.referrer);
            </script>
        @endif

        @if ($validGaId && ! $hideAnalytics)
            <script>if (!window.__skipAnalytics) { var s = document.createElement('script'); s.async = true; s.src = 'https://www.googletagmanager.com/gtag/js?id={{ urlencode($validGaId) }}'; document.head.appendChild(s); }</script>
            <script>
                window.dataLayer = window.dataLayer || [];
                function gtag(){dataLayer.push(arguments);}
                if (!window.__skipAnalytics) {
                    gtag('js', new Date());
                    gtag('config', @js($validGaId));
                }
            </script>
        @endif

        @if ($validPixelId && ! $hideAnalytics)
            <script>
                if (!window.__skipAnalytics) {
                !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?
                n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;
                n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;
                t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,
                document,'script','https://connect.facebook.net/en_US/fbevents.js');
                fbq('init', @js($validPixelId));
                fbq('track', 'PageView');
                }
            </script>
        @endif

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ $defaultTitle }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
