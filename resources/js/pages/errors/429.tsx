import { Head, Link, usePage } from '@inertiajs/react';
import { Clock, Home, RefreshCw, ShieldAlert } from 'lucide-react';
import { useEffect, useState } from 'react';
import { KarimaButton } from '@/components/storefront/karima-button';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';

interface TooManyRequestsProps {
    status?: number;
    retryAfter?: number | null;
}

function formatCountdown(seconds: number): string {
    if (seconds < 60) {
        return `${seconds} detik`;
    }

    const minutes = Math.floor(seconds / 60);
    const remainingSeconds = seconds % 60;

    if (remainingSeconds === 0) {
        return `${minutes} menit`;
    }

    return `${minutes} menit ${remainingSeconds} detik`;
}

export default function TooManyRequests({
    status = 429,
    retryAfter = null,
}: TooManyRequestsProps) {
    const shared = usePage<Partial<StorefrontSharedProps>>().props;
    const storeName = shared.siteSettings?.store_name || 'Karima Syari';
    const logoUrl =
        shared.siteSettings?.logo_url || '/images/logo/logo_karima_brown.svg';

    const initialSeconds =
        typeof retryAfter === 'number' && retryAfter > 0
            ? Math.ceil(retryAfter)
            : 0;

    const [remainingSeconds, setRemainingSeconds] =
        useState<number>(initialSeconds);

    useEffect(() => {
        setRemainingSeconds(initialSeconds);
    }, [initialSeconds]);

    useEffect(() => {
        if (remainingSeconds <= 0) {
            return;
        }

        const timer = window.setInterval(() => {
            setRemainingSeconds((prev) => (prev <= 1 ? 0 : prev - 1));
        }, 1000);

        return () => {
            window.clearInterval(timer);
        };
    }, [remainingSeconds]);

    const handleRetry = (): void => {
        window.location.reload();
    };

    return (
        <>
            <Head title={`${status} - Terlalu Banyak Permintaan`} />

            <div className="flex min-h-screen flex-col justify-between bg-karima-base px-4 py-10 text-karima-ink sm:px-6 lg:px-8">
                <header className="mx-auto flex w-full max-w-2xl justify-center">
                    <Link
                        href="/"
                        className="inline-flex items-center gap-3 transition-opacity hover:opacity-80"
                        aria-label={storeName}
                    >
                        <img
                            src={logoUrl}
                            alt={storeName}
                            className="h-9 w-auto object-contain"
                        />
                    </Link>
                </header>

                <main className="mx-auto my-8 w-full max-w-lg">
                    <div className="border border-karima-brand/15 bg-white px-6 py-10 text-center shadow-sm sm:px-10 sm:py-12">
                        <div className="mx-auto mb-6 flex h-14 w-14 items-center justify-center rounded-full border border-karima-gold/30 bg-karima-gold/10 text-karima-brand">
                            <ShieldAlert className="h-6 w-6" aria-hidden="true" />
                        </div>

                        <p className="font-sans text-xs font-semibold tracking-[0.25em] text-karima-gold uppercase">
                            Error {status}
                        </p>

                        <h1 className="mt-3 font-serif text-3xl tracking-tight text-karima-brand sm:text-4xl">
                            Terlalu Banyak Permintaan
                        </h1>

                        <p className="mt-4 font-sans text-sm leading-relaxed text-karima-ink/80 sm:text-base">
                            Aktivitas Anda terdeteksi terlalu cepat dalam waktu
                            singkat, seperti percobaan masuk, reset kata sandi,
                            atau pelacakan pesanan. Demi keamanan akun dan
                            kenyamanan bersama, kami membatasi permintaan untuk
                            sementara.
                        </p>

                        <div
                            className="mt-6 rounded-sm border border-karima-brand/10 bg-karima-base/60 px-4 py-4"
                            role="status"
                            aria-live="polite"
                        >
                            <div className="flex items-center justify-center gap-2 text-xs font-semibold tracking-[0.15em] text-karima-accent uppercase">
                                <Clock className="h-4 w-4" aria-hidden="true" />
                                <span>Waktu Tunggu</span>
                            </div>

                            {remainingSeconds > 0 ? (
                                <p className="mt-2 font-sans text-sm text-karima-ink">
                                    Anda dapat mencoba kembali dalam{' '}
                                    <span className="font-semibold text-karima-brand tabular-nums">
                                        {formatCountdown(remainingSeconds)}
                                    </span>
                                    .
                                </p>
                            ) : (
                                <p className="mt-2 font-sans text-sm text-karima-ink">
                                    Silakan tunggu beberapa saat sebelum mencoba
                                    kembali.
                                </p>
                            )}
                        </div>

                        <div className="mt-8 flex flex-col gap-3 sm:flex-row sm:justify-center">
                            <Link
                                href="/"
                                className="inline-flex items-center justify-center gap-2 border border-karima-brand bg-karima-brand px-6 py-3 font-sans text-xs font-semibold tracking-[0.2em] text-white uppercase transition-all duration-300 hover:border-karima-accent hover:bg-karima-accent focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:ring-offset-1 focus-visible:outline-none"
                            >
                                <Home className="h-4 w-4" aria-hidden="true" />
                                <span>Kembali ke Beranda</span>
                            </Link>

                            <KarimaButton
                                type="button"
                                variant="outline"
                                onClick={handleRetry}
                            >
                                <RefreshCw
                                    className="h-4 w-4"
                                    aria-hidden="true"
                                />
                                <span>Coba Lagi</span>
                            </KarimaButton>
                        </div>
                    </div>
                </main>

                <footer className="mx-auto w-full max-w-2xl text-center">
                    <p className="font-sans text-xs text-karima-ink/60">
                        &copy; {new Date().getFullYear()} {storeName}
                    </p>
                </footer>
            </div>
        </>
    );
}
