import { Head, useForm } from '@inertiajs/react';
import { Instagram, Mail, MessageCircle } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';

interface UnderConstructionProps {
    locale?: string;
    storeName?: string;
    logoUrl?: string | null;
    maintenanceTitle?: string;
    maintenanceMessage?: string;
    countdownDate: string | null;
    whatsappUrl?: string | null;
    instagramUrl?: string | null;
    tiktokUrl?: string | null;
    csHours?: string | null;
}

interface TimeLeft {
    days: number;
    hours: number;
    minutes: number;
    seconds: number;
}

function computeTimeLeft(targetIso: string): TimeLeft | null {
    const diffMs = new Date(targetIso).getTime() - Date.now();

    if (Number.isNaN(diffMs) || diffMs <= 0) {
        return null;
    }

    const totalSeconds = Math.floor(diffMs / 1000);

    return {
        days: Math.floor(totalSeconds / 86400),
        hours: Math.floor((totalSeconds % 86400) / 3600),
        minutes: Math.floor((totalSeconds % 3600) / 60),
        seconds: totalSeconds % 60,
    };
}

function pad2(value: number): string {
    return String(value).padStart(2, '0');
}

export default function UnderConstruction({
    locale = 'id',
    storeName = 'Karima Syari',
    logoUrl = null,
    maintenanceTitle,
    maintenanceMessage,
    countdownDate,
    whatsappUrl = null,
    instagramUrl = null,
    tiktokUrl = null,
    csHours = null,
}: UnderConstructionProps) {
    const isEn = locale === 'en';
    const title =
        maintenanceTitle || (isEn ? 'Coming Soon' : 'Segera Hadir');
    const message =
        maintenanceMessage ||
        (isEn
            ? 'We are preparing our latest collection and a brand new shopping experience for you.'
            : 'Kami sedang menyiapkan koleksi dan pengalaman belanja terbaru untuk Anda.');

    const [timeLeft, setTimeLeft] = useState<TimeLeft | null>(null);
    const newsletterForm = useForm({ email: '' });

    useEffect(() => {
        if (!countdownDate) {
            return;
        }

        const tick = () => setTimeLeft(computeTimeLeft(countdownDate));
        tick();
        const timer = window.setInterval(tick, 1000);

        return () => window.clearInterval(timer);
    }, [countdownDate]);

    function submitNewsletter(event: FormEvent) {
        event.preventDefault();
        newsletterForm.post('/api/newsletter', {
            preserveScroll: true,
            onSuccess: () => newsletterForm.reset(),
        });
    }

    const units = timeLeft
        ? [
              { value: pad2(timeLeft.days), label: isEn ? 'Days' : 'Hari' },
              { value: pad2(timeLeft.hours), label: isEn ? 'Hours' : 'Jam' },
              {
                  value: pad2(timeLeft.minutes),
                  label: isEn ? 'Minutes' : 'Menit',
              },
              {
                  value: pad2(timeLeft.seconds),
                  label: isEn ? 'Seconds' : 'Detik',
              },
          ]
        : null;

    return (
        <>
            <Head title={`${title} — ${storeName}`}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <div className="flex min-h-screen flex-col items-center justify-center bg-karima-base px-6 py-16 text-center text-karima-ink">
                <div className="w-full max-w-lg">
                    {logoUrl ? (
                        <img
                            src={logoUrl}
                            alt={storeName}
                            width={160}
                            height={48}
                            className="mx-auto h-12 w-auto object-contain"
                        />
                    ) : (
                        <p className="font-serif text-2xl tracking-[0.3em] text-karima-brand uppercase">
                            {storeName}
                        </p>
                    )}

                    <h1 className="mt-10 font-serif text-4xl text-karima-brand md:text-5xl">
                        {title}
                    </h1>
                    <p className="mx-auto mt-4 max-w-md text-sm leading-relaxed text-karima-ink/75">
                        {message}
                    </p>

                    {units && (
                        <div className="mt-10">
                            <p className="mb-3 text-[11px] font-semibold tracking-[0.25em] text-karima-accent uppercase">
                                {isEn ? 'Opening in' : 'Dibuka dalam'}
                            </p>
                            <div className="flex justify-center gap-2">
                                {units.map((unit) => (
                                    <div
                                        key={unit.label}
                                        className="flex min-w-16 flex-col items-center rounded bg-karima-brand px-3 py-2 text-white"
                                    >
                                        <span className="font-mono text-lg leading-none font-bold tabular-nums">
                                            {unit.value}
                                        </span>
                                        <span className="mt-1 text-[9px] tracking-wider uppercase opacity-80">
                                            {unit.label}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}

                    <form
                        onSubmit={submitNewsletter}
                        className="mx-auto mt-10 flex w-full max-w-md items-center gap-2 border-b border-karima-brand/30 focus-within:border-karima-brand"
                    >
                        <input
                            type="email"
                            required
                            value={newsletterForm.data.email}
                            onChange={(event) =>
                                newsletterForm.setData('email', event.target.value)
                            }
                            placeholder={
                                isEn
                                    ? 'Enter your email address'
                                    : 'Masukkan alamat email Anda'
                            }
                            aria-label={
                                isEn ? 'Email for launch news' : 'Email info peluncuran'
                            }
                            className="w-full border-none bg-transparent py-3 text-sm font-light text-karima-ink placeholder:text-karima-ink/45 focus:outline-none"
                        />
                        <button
                            type="submit"
                            disabled={newsletterForm.processing}
                            className="shrink-0 py-2 text-[11px] font-bold tracking-[0.25em] text-karima-brand uppercase transition-colors hover:text-karima-gold disabled:opacity-50"
                        >
                            {newsletterForm.processing
                                ? '...'
                                : isEn
                                  ? 'Notify me'
                                  : 'Beri tahu saya'}
                        </button>
                    </form>
                    {newsletterForm.recentlySuccessful && (
                        <p className="mt-2 text-xs text-karima-accent">
                            {isEn
                                ? 'Thank you, we will notify you at launch.'
                                : 'Terima kasih, kami akan mengabari saat toko dibuka.'}
                        </p>
                    )}

                    {(whatsappUrl || instagramUrl || tiktokUrl) && (
                        <div className="mt-10 flex flex-wrap items-center justify-center gap-3">
                            {whatsappUrl && (
                                <a
                                    href={whatsappUrl}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex items-center gap-2 rounded bg-karima-brand px-5 py-2.5 text-xs font-semibold tracking-widest text-white uppercase transition-colors hover:bg-karima-accent"
                                >
                                    <MessageCircle className="h-4 w-4" />
                                    WhatsApp
                                </a>
                            )}
                            {instagramUrl && (
                                <a
                                    href={instagramUrl}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex items-center gap-2 rounded border border-karima-brand/40 px-5 py-2.5 text-xs font-semibold tracking-widest text-karima-brand uppercase transition-colors hover:border-karima-brand"
                                >
                                    <Instagram className="h-4 w-4" />
                                    Instagram
                                </a>
                            )}
                            {tiktokUrl && (
                                <a
                                    href={tiktokUrl}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex items-center gap-2 rounded border border-karima-brand/40 px-5 py-2.5 text-xs font-semibold tracking-widest text-karima-brand uppercase transition-colors hover:border-karima-brand"
                                >
                                    TikTok
                                </a>
                            )}
                        </div>
                    )}

                    {csHours && (
                        <p className="mt-8 flex items-center justify-center gap-2 text-xs tracking-wide text-karima-ink/60">
                            <Mail className="h-3.5 w-3.5" />
                            {csHours}
                        </p>
                    )}
                </div>
            </div>
        </>
    );
}
