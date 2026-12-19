type Fbq = (...args: unknown[]) => void;

declare global {
    interface Window {
        fbq?: Fbq;
    }
}

export type MetaPixelEvent =
    | 'PageView'
    | 'ViewContent'
    | 'AddToCart'
    | 'InitiateCheckout';

export interface MetaPixelFlash {
    event: MetaPixelEvent;
    nonce: number;
    params?: Record<string, unknown>;
}

// URLs that carry an order code (a bearer secret). Mirrors $hideAnalytics in
// resources/views/app.blade.php and App\Http\Middleware\ForceFullReloadForOrderPages.
const SENSITIVE_PATH = /\/(checkout\/(confirmation|success)|track-order)(\/|$)/;

export function isSensitivePath(pathname: string): boolean {
    return SENSITIVE_PATH.test(pathname);
}

/**
 * Fire a standard Meta Pixel event. Silent no-op when the pixel is not loaded
 * (no Pixel ID configured, or the visitor is on an order-code page) and never
 * runs on a sensitive path as a second line of defense.
 */
export function trackPixel(
    event: MetaPixelEvent,
    params?: Record<string, unknown>,
): void {
    if (typeof window === 'undefined' || typeof window.fbq !== 'function') {
        return;
    }

    if (isSensitivePath(window.location.pathname)) {
        return;
    }

    if (params) {
        window.fbq('track', event, params);
    } else {
        window.fbq('track', event);
    }
}
