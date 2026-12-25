import { useEffect, useState } from 'react';

interface TimeLeft {
    days: number;
    hours: number;
    minutes: number;
    seconds: number;
    expired: boolean;
}

function computeTimeLeft(targetIso: string): TimeLeft {
    const diffMs = new Date(targetIso).getTime() - Date.now();
    if (Number.isNaN(diffMs) || diffMs <= 0) {
        return { days: 0, hours: 0, minutes: 0, seconds: 0, expired: true };
    }

    const totalSeconds = Math.floor(diffMs / 1000);
    const days = Math.floor(totalSeconds / 86400);
    const hours = Math.floor((totalSeconds % 86400) / 3600);
    const minutes = Math.floor((totalSeconds % 3600) / 60);
    const seconds = totalSeconds % 60;

    return { days, hours, minutes, seconds, expired: false };
}

function pad2(value: number): string {
    return String(value).padStart(2, '0');
}

interface CountdownTimerProps {
    targetDate: string;
    locale?: string;
    variant?: 'blocks' | 'compact';
    tone?: 'dark' | 'light';
}

export function CountdownTimer({
    targetDate,
    locale = 'id',
    variant = 'blocks',
    tone = 'dark',
}: CountdownTimerProps) {
    const [timeLeft, setTimeLeft] = useState<TimeLeft | null>(null);

    useEffect(() => {
        const tick = () => setTimeLeft(computeTimeLeft(targetDate));
        tick();
        const timer = window.setInterval(tick, 1000);

        return () => window.clearInterval(timer);
    }, [targetDate]);

    if (timeLeft === null) {
        return (
            <span className="font-mono text-xs tracking-wider opacity-75">
                --:--:--
            </span>
        );
    }

    if (timeLeft.expired) {
        return (
            <span className="text-xs font-semibold tracking-wider uppercase">
                {locale === 'en' ? 'Ended' : 'Berakhir'}
            </span>
        );
    }

    if (variant === 'compact') {
        const prefix =
            timeLeft.days > 0
                ? `${timeLeft.days}${locale === 'en' ? 'd ' : 'h '}`
                : '';

        return (
            <span className="font-mono text-xs font-semibold tracking-wider tabular-nums">
                {prefix}
                {pad2(timeLeft.hours)}:{pad2(timeLeft.minutes)}:
                {pad2(timeLeft.seconds)}
            </span>
        );
    }

    const boxClass =
        tone === 'light'
            ? 'bg-white/15 text-[#edd3db] ring-1 ring-white/25'
            : 'bg-karima-brand text-[#edd3db]';
    const sepClass =
        tone === 'light' ? 'text-[#edd3db]/75' : 'text-karima-brand/70';

    const units = [
        ...(timeLeft.days > 0
            ? [
                  {
                      value: pad2(timeLeft.days),
                      label: locale === 'en' ? 'Days' : 'Hari',
                  },
              ]
            : []),
        {
            value: pad2(timeLeft.hours),
            label: locale === 'en' ? 'Hrs' : 'Jam',
        },
        {
            value: pad2(timeLeft.minutes),
            label: locale === 'en' ? 'Min' : 'Mnt',
        },
        {
            value: pad2(timeLeft.seconds),
            label: locale === 'en' ? 'Sec' : 'Dtk',
        },
    ];

    return (
        <div
            className="inline-flex items-center gap-1.5"
            aria-label={locale === 'en' ? 'Countdown timer' : 'Hitung mundur'}
        >
            {units.map((unit, idx) => (
                <div
                    key={unit.label}
                    className="inline-flex items-center gap-1.5"
                >
                    <div
                        className={`flex min-w-11 flex-col items-center rounded px-2 py-1 ${boxClass}`}
                    >
                        <span className="font-mono text-sm leading-none font-bold tabular-nums">
                            {unit.value}
                        </span>
                        <span className="mt-0.5 text-[9px] tracking-wider uppercase opacity-80">
                            {unit.label}
                        </span>
                    </div>
                    {idx < units.length - 1 && (
                        <span
                            className={`font-mono text-sm font-bold ${sepClass}`}
                        >
                            :
                        </span>
                    )}
                </div>
            ))}
        </div>
    );
}
