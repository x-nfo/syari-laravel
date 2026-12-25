import { X } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

export interface SizeGuideData {
    id: number;
    name: string;
    unit_default: string;
    columns: string[];
    rows: Array<Record<string, string | null>>;
    tolerance_note: string | null;
}

interface SizeGuideModalProps {
    open: boolean;
    onClose: () => void;
    sizeGuide?: SizeGuideData | null;
    contentHtml?: string | null;
    locale: string;
}

type Unit = 'cm' | 'in';

const CM_PER_INCH = 2.54;

const DEFAULT_SIZE_ROWS = [
    { size: 'S', chest: '96', length: '136', sleeve: '58' },
    { size: 'M', chest: '102', length: '138', sleeve: '59' },
    { size: 'L', chest: '108', length: '140', sleeve: '60' },
    { size: 'XL', chest: '116', length: '142', sleeve: '61' },
    { size: 'XXL', chest: '124', length: '144', sleeve: '62' },
];

const NUMERIC_PATTERN = /^-?\d+(?:\.\d+)?$/;

function convertValue(
    raw: string | null,
    unitDefault: Unit,
    unit: Unit,
): string {
    if (raw === null || raw.trim() === '') {
        return '–';
    }
    if (NUMERIC_PATTERN.test(raw.trim())) {
        const numeric = Number(raw);
        const converted =
            unitDefault === unit
                ? numeric
                : unit === 'in'
                  ? numeric / CM_PER_INCH
                  : numeric * CM_PER_INCH;

        return `${Math.round(converted * 10) / 10} ${unit}`;
    }

    return raw;
}

export function SizeGuideModal({
    open,
    onClose,
    sizeGuide,
    contentHtml,
    locale,
}: SizeGuideModalProps) {
    const [unit, setUnit] = useState<Unit>('cm');
    const titleId = useId();
    const panelRef = useRef<HTMLDivElement | null>(null);

    const unitDefault: Unit = sizeGuide?.unit_default === 'in' ? 'in' : 'cm';

    useEffect(() => {
        if (!open) {
            return;
        }
        setUnit(unitDefault);
    }, [open, unitDefault]);

    useEffect(() => {
        if (!open) {
            return;
        }
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const onKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                onClose();
                return;
            }
            if (e.key !== 'Tab' || panelRef.current === null) {
                return;
            }
            const focusable = panelRef.current.querySelectorAll<HTMLElement>(
                'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])',
            );
            if (focusable.length === 0) {
                return;
            }
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
        };
        window.addEventListener('keydown', onKeyDown);

        const focusTimer = window.setTimeout(() => {
            panelRef.current
                ?.querySelector<HTMLElement>('[data-autofocus]')
                ?.focus();
        }, 50);

        return () => {
            document.body.style.overflow = prev;
            window.removeEventListener('keydown', onKeyDown);
            window.clearTimeout(focusTimer);
        };
    }, [open, onClose]);

    if (!open || typeof document === 'undefined') {
        return null;
    }

    const columns =
        sizeGuide !== null &&
        sizeGuide !== undefined &&
        sizeGuide.columns.length > 0
            ? sizeGuide.columns
            : ['Size', 'Lingkar Dada', 'Panjang Badan', 'Panjang Lengan'];
    const rows: Array<Record<string, string | null>> =
        sizeGuide !== null &&
        sizeGuide !== undefined &&
        sizeGuide.rows.length > 0
            ? sizeGuide.rows
            : DEFAULT_SIZE_ROWS.map((row) => ({
                  Size: row.size,
                  'Lingkar Dada': row.chest,
                  'Panjang Badan': row.length,
                  'Panjang Lengan': row.sleeve,
              }));

    return createPortal(
        <div
            className="fixed inset-0 z-[100] flex items-end justify-center overscroll-contain bg-black/55 p-0 backdrop-blur-[2px] sm:items-center sm:p-4"
            onClick={onClose}
        >
            <div
                ref={panelRef}
                role="dialog"
                aria-modal="true"
                aria-labelledby={titleId}
                className="relative flex max-h-[88vh] w-full max-w-xl flex-col overflow-hidden rounded-none border border-karima-brand/25 bg-karima-base"
                onClick={(e) => e.stopPropagation()}
            >
                <div className="flex items-start justify-between border-b border-karima-brand/10 px-6 pt-6 pb-4 md:px-8">
                    <div>
                        <span className="text-[10px] font-semibold tracking-[0.3em] text-karima-accent uppercase">
                            Karima Fit Guide
                        </span>
                        <h2
                            id={titleId}
                            className="mt-1 font-serif text-2xl text-karima-brand"
                        >
                            {sizeGuide?.name ||
                                (locale === 'en'
                                    ? 'Size Guide'
                                    : 'Panduan Ukuran')}
                        </h2>
                    </div>
                    <button
                        type="button"
                        data-autofocus
                        onClick={onClose}
                        aria-label={locale === 'en' ? 'Close' : 'Tutup'}
                        className="flex h-9 w-9 items-center justify-center text-karima-ink/70 hover:bg-karima-base hover:text-karima-brand focus-visible:ring-1 focus-visible:ring-karima-brand focus-visible:outline-none"
                    >
                        <X className="h-5 w-5" />
                    </button>
                </div>

                <div className="flex-1 overflow-y-auto px-6 py-6 md:px-8">
                    {contentHtml ? (
                        <div
                            className="prose prose-sm max-w-none text-karima-ink/85"
                            dangerouslySetInnerHTML={{ __html: contentHtml }}
                        />
                    ) : (
                        <>
                            <div className="mb-4 flex items-center justify-between gap-3">
                                <p className="text-xs leading-relaxed text-karima-ink/65">
                                    {locale === 'en'
                                        ? 'Switch units to compare measurements in centimetres or inches.'
                                        : 'Ganti satuan untuk membandingkan ukuran dalam sentimeter atau inci.'}
                                </p>
                                <div
                                    role="group"
                                    aria-label={
                                        locale === 'en'
                                            ? 'Measurement unit'
                                            : 'Satuan ukuran'
                                    }
                                    className="inline-flex shrink-0 overflow-hidden border border-karima-brand/20"
                                >
                                    {(['cm', 'in'] as const).map((option) => (
                                        <button
                                            key={option}
                                            type="button"
                                            aria-pressed={unit === option}
                                            onClick={() => setUnit(option)}
                                            className={`px-3 py-1.5 text-[11px] font-medium tracking-widest uppercase transition-colors ${
                                                unit === option
                                                    ? 'bg-karima-brand text-[#edd3db]'
                                                    : 'bg-transparent text-karima-brand hover:bg-karima-base'
                                            }`}
                                        >
                                            {option}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className="-mx-1 overflow-x-auto pb-2">
                                <table className="w-full min-w-max border-collapse text-left text-xs">
                                    <thead>
                                        <tr className="border-b border-karima-brand/20 bg-karima-base/50 text-[11px] tracking-widest text-karima-brand uppercase">
                                            {columns.map((column, index) => (
                                                <th
                                                    key={column}
                                                    scope="col"
                                                    className={`px-3 py-2.5 whitespace-nowrap ${
                                                        index === 0
                                                            ? 'sticky left-0 z-10 bg-karima-base shadow-[1px_0_0_0_rgba(74,32,30,0.1)]'
                                                            : ''
                                                    }`}
                                                >
                                                    {column}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-karima-brand/10">
                                        {rows.map((row, rowIndex) => (
                                            <tr
                                                key={`row-${rowIndex}`}
                                                className="hover:bg-karima-base/30"
                                            >
                                                {columns.map(
                                                    (column, colIndex) => (
                                                        <td
                                                            key={`${rowIndex}-${column}`}
                                                            className={`px-3 py-2.5 whitespace-nowrap ${
                                                                colIndex === 0
                                                                    ? 'sticky left-0 z-10 bg-karima-base font-semibold text-karima-heading shadow-[1px_0_0_0_rgba(71,26,27,0.2)]'
                                                                    : 'text-karima-ink/80'
                                                            }`}
                                                        >
                                                            {colIndex === 0
                                                                ? (row[
                                                                      column
                                                                  ] ?? '–')
                                                                : convertValue(
                                                                      row[
                                                                          column
                                                                      ] ?? null,
                                                                      unitDefault,
                                                                      unit,
                                                                  )}
                                                        </td>
                                                    ),
                                                )}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <p className="mt-4 border-t border-karima-brand/10 pt-3 text-[11px] leading-relaxed text-karima-ink/60">
                                {sizeGuide?.tolerance_note ||
                                    (locale === 'en'
                                        ? 'Measurements use a tolerance of ± 1–2 cm due to manual tailoring.'
                                        : 'Toleransi ukuran ± 1–2 cm karena jahitan manual.')}
                            </p>
                        </>
                    )}
                </div>
            </div>
        </div>,
        document.body,
    );
}
