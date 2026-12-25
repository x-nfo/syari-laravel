import { AlertCircle, Check, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';

interface FlashToastProps {
    success: string | null;
    error: string | null;
}

export function FlashToast({ success, error }: FlashToastProps) {
    const message = error ?? success;
    const variant: 'error' | 'success' = error ? 'error' : 'success';
    const [dismissedKey, setDismissedKey] = useState<string | null>(null);
    const [paused, setPaused] = useState(false);

    const activeKey = message ? `${variant}:${message}` : null;
    const isVisible = Boolean(activeKey && activeKey !== dismissedKey);

    useEffect(() => {
        if (!activeKey || !isVisible || paused) {
            return;
        }
        const timer = window.setTimeout(() => {
            setDismissedKey(activeKey);
        }, 4500);

        return () => window.clearTimeout(timer);
    }, [activeKey, isVisible, paused]);

    if (!isVisible || !message || typeof document === 'undefined') {
        return null;
    }

    return createPortal(
        <div
            role="status"
            aria-live="polite"
            onMouseEnter={() => setPaused(true)}
            onMouseLeave={() => setPaused(false)}
            className="fixed top-20 right-4 left-4 z-[95] mx-auto max-w-sm sm:right-6 sm:left-auto sm:mx-0"
        >
            <div
                className={`flex items-start gap-3 border bg-white px-4 py-3.5 shadow-xl ${
                    variant === 'error'
                        ? 'border-karima-sale/30'
                        : 'border-karima-brand/20'
                }`}
            >
                {variant === 'error' ? (
                    <AlertCircle
                        className="mt-0.5 h-4 w-4 shrink-0 text-karima-sale"
                        strokeWidth={1.75}
                    />
                ) : (
                    <span className="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-karima-brand text-[#edd3db]">
                        <Check className="h-2.5 w-2.5" strokeWidth={2.5} />
                    </span>
                )}

                <p className="flex-1 text-xs leading-relaxed font-light text-karima-ink">
                    {message}
                </p>

                <button
                    type="button"
                    onClick={() => setDismissedKey(activeKey)}
                    aria-label="Close notification"
                    className="-mt-0.5 -mr-1 p-1 text-karima-ink/40 transition-colors hover:text-karima-brand"
                >
                    <X className="h-3.5 w-3.5" strokeWidth={1.5} />
                </button>
            </div>
        </div>,
        document.body,
    );
}
