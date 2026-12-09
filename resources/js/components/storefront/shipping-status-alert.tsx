import { AlertTriangle, Info, Loader2, RefreshCw } from 'lucide-react';

export type ShippingQuoteStatus =
    | 'idle'
    | 'loading'
    | 'ok'
    | 'stale_fallback'
    | 'empty'
    | 'error';

interface ShippingStatusAlertProps {
    status: ShippingQuoteStatus;
    message: string | null;
    locale: string;
    onRetry: () => void;
    whatsappUrl?: string | null;
}

export function ShippingStatusAlert({
    status,
    message,
    locale,
    onRetry,
    whatsappUrl,
}: ShippingStatusAlertProps) {
    if (status === 'loading') {
        return (
            <div
                role="status"
                aria-live="polite"
                className="mt-3 flex items-center gap-2 rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-xs font-medium text-neutral-700 dark:border-neutral-800 dark:bg-neutral-900 dark:text-neutral-200"
            >
                <Loader2 className="h-4 w-4 shrink-0 animate-spin" />
                <span>
                    {locale === 'en'
                        ? 'Calculating shipping rates...'
                        : 'Sedang menghitung tarif pengiriman...'}
                </span>
            </div>
        );
    }

    if (!message || status === 'idle' || status === 'ok') {
        return null;
    }

    const isError = status === 'error';

    return (
        <div
            role="alert"
            className={`mt-3 rounded-lg border px-3.5 py-3 text-xs ${
                isError
                    ? 'border-red-200 bg-red-50 text-red-800 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-200'
                    : 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200'
            }`}
        >
            <div className="flex items-start gap-2.5">
                {isError ? (
                    <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-red-600 dark:text-red-400" />
                ) : (
                    <Info className="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400" />
                )}
                <div className="flex-1 space-y-2">
                    <p>{message}</p>
                    <div className="flex flex-wrap items-center gap-3">
                        <button
                            type="button"
                            onClick={onRetry}
                            className="inline-flex items-center gap-1.5 font-medium underline underline-offset-4 hover:opacity-80"
                        >
                            <RefreshCw className="h-3.5 w-3.5" />
                            {locale === 'en' ? 'Retry' : 'Coba hitung ulang'}
                        </button>
                        {whatsappUrl ? (
                            <a
                                href={whatsappUrl}
                                target="_blank"
                                rel="noreferrer"
                                className="font-medium underline underline-offset-4 hover:opacity-80"
                            >
                                {locale === 'en'
                                    ? 'Calculate manually via Admin'
                                    : 'Hitung ongkir manual via Admin'}
                            </a>
                        ) : null}
                    </div>
                </div>
            </div>
        </div>
    );
}
