import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { trackPixel, type MetaPixelFlash } from '@/lib/meta-pixel';

// Module scope on purpose: survives layout remounts, so a flash is reported once.
let lastHandledNonce: number | null = null;

/**
 * Reports server-flashed pixel events (e.g. AddToCart after a cart POST).
 * The server is the source of truth for ids and values.
 */
export function useMetaPixelFlash(
    flash: MetaPixelFlash | null | undefined,
): void {
    useEffect(() => {
        if (!flash || flash.nonce === lastHandledNonce) {
            return;
        }

        lastHandledNonce = flash.nonce;
        trackPixel(flash.event, flash.params);
    }, [flash]);
}

/**
 * SPA navigations never reload the document, so the inline PageView only covers
 * the first load. Report later path changes (not query-only or partial reloads).
 */
export function trackSpaPageViews(): void {
    if (typeof window === 'undefined') {
        return;
    }

    let lastPath = window.location.pathname;

    router.on('navigate', (event) => {
        const path = new URL(event.detail.page.url, window.location.origin)
            .pathname;

        if (path === lastPath) {
            return;
        }

        lastPath = path;
        trackPixel('PageView');
    });
}
