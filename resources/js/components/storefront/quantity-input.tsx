import { Minus, Plus } from 'lucide-react';
import {
    useEffect,
    useRef,
    useState,
    type ChangeEvent,
    type KeyboardEvent,
} from 'react';
import { toast } from 'sonner';

export type QuantityChangeSource = 'step' | 'commit';

export interface QuantityInputProps {
    value: number;
    min?: number;
    max: number;
    allowRemoveAtMin?: boolean;
    onChange: (
        nextQuantity: number,
        meta: { source: QuantityChangeSource },
    ) => void;
    onClampMax?: (clampedTo: number, attempted: number) => void;
    disabled?: boolean;
    busy?: boolean;
    locale?: string;
    size?: 'sm' | 'md' | 'lg';
    className?: string;
    ariaLabel?: string;
}

const SIZE_CLASSES: Record<
    NonNullable<QuantityInputProps['size']>,
    {
        wrapper: string;
        button: string;
        input: string;
        icon: string;
    }
> = {
    sm: {
        wrapper: 'h-8 w-24',
        button: 'w-7',
        input: 'text-xs',
        icon: 'h-3 w-3',
    },
    md: {
        wrapper: 'h-9 w-28',
        button: 'w-8',
        input: 'text-sm',
        icon: 'h-3.5 w-3.5',
    },
    lg: {
        wrapper: 'h-11 w-28 lg:h-12 lg:w-32',
        button: 'w-9 lg:w-10',
        input: 'text-xs lg:text-sm',
        icon: 'h-3.5 w-3.5',
    },
};

export function QuantityInput({
    value,
    min = 1,
    max,
    allowRemoveAtMin = false,
    onChange,
    onClampMax,
    disabled = false,
    busy = false,
    locale = 'id',
    size = 'md',
    className = '',
    ariaLabel,
}: QuantityInputProps) {
    const effectiveMax = Math.max(min, max);
    const [draft, setDraft] = useState<string>(() => String(value));
    const isFocusedRef = useRef(false);
    const inputRef = useRef<HTMLInputElement | null>(null);
    const styles = SIZE_CLASSES[size];

    useEffect(() => {
        if (!isFocusedRef.current) {
            setDraft(String(value));
        }
    }, [value]);

    const minusDisabled = disabled || (!allowRemoveAtMin && value <= min);
    const plusDisabled = disabled || value >= effectiveMax;

    function showMaxClampFeedback(clampedTo: number, attempted: number) {
        if (onClampMax) {
            onClampMax(clampedTo, attempted);

            return;
        }

        toast.warning(
            locale === 'en'
                ? `Maximum available quantity is ${clampedTo}.`
                : `Jumlah maksimal yang tersedia adalah ${clampedTo}.`,
        );
    }

    function commitDraft() {
        const trimmed = draft.trim();

        if (trimmed === '') {
            const fallback = Math.min(effectiveMax, Math.max(min, value));
            setDraft(String(fallback));
            if (fallback !== value) {
                onChange(fallback, { source: 'commit' });
            }

            return;
        }

        const parsed = Number.parseInt(trimmed, 10);
        if (!Number.isFinite(parsed) || parsed <= 0) {
            setDraft(String(min));
            if (min !== value) {
                onChange(min, { source: 'commit' });
            }

            return;
        }

        if (parsed > effectiveMax) {
            setDraft(String(effectiveMax));
            showMaxClampFeedback(effectiveMax, parsed);
            if (effectiveMax !== value) {
                onChange(effectiveMax, { source: 'commit' });
            }

            return;
        }

        if (parsed < min) {
            setDraft(String(min));
            if (min !== value) {
                onChange(min, { source: 'commit' });
            }

            return;
        }

        setDraft(String(parsed));
        if (parsed !== value) {
            onChange(parsed, { source: 'commit' });
        }
    }

    function stepBy(delta: number) {
        if (disabled) {
            return;
        }

        const parsedDraft = Number.parseInt(draft, 10);
        const current =
            /^\d+$/.test(draft) &&
            Number.isFinite(parsedDraft) &&
            parsedDraft > 0
                ? parsedDraft
                : value;

        if (delta < 0 && current <= min) {
            if (allowRemoveAtMin) {
                onChange(0, { source: 'step' });
            }

            return;
        }

        const next = Math.min(effectiveMax, Math.max(min, current + delta));
        setDraft(String(next));

        if (next !== value) {
            onChange(next, { source: 'step' });
        }
    }

    function handleInputChange(event: ChangeEvent<HTMLInputElement>) {
        const digitsOnly = event.target.value.replace(/[^0-9]/g, '');
        setDraft(digitsOnly);
    }

    function handleKeyDown(event: KeyboardEvent<HTMLInputElement>) {
        if (event.key === 'Enter') {
            event.preventDefault();
            commitDraft();
            inputRef.current?.blur();

            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            setDraft(String(value));
            inputRef.current?.blur();

            return;
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();
            stepBy(1);

            return;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            stepBy(-1);
        }
    }

    const decreaseLabel =
        allowRemoveAtMin && value <= min
            ? locale === 'en'
                ? 'Remove from cart'
                : 'Hapus dari keranjang'
            : locale === 'en'
              ? 'Decrease quantity'
              : 'Kurangi jumlah';

    const increaseLabel =
        value >= effectiveMax
            ? locale === 'en'
                ? 'Maximum available stock reached'
                : 'Batas stok maksimal tercapai'
            : locale === 'en'
              ? 'Increase quantity'
              : 'Tambah jumlah';

    return (
        <div
            role="group"
            aria-label={ariaLabel ?? (locale === 'en' ? 'Quantity' : 'Jumlah')}
            className={`flex shrink-0 items-center justify-between border border-karima-brand/25 bg-white ${styles.wrapper} ${className}`}
        >
            <button
                type="button"
                disabled={minusDisabled}
                onClick={() => stepBy(-1)}
                aria-label={decreaseLabel}
                title={decreaseLabel}
                className={`flex h-full shrink-0 items-center justify-center text-karima-brand transition-colors hover:bg-karima-brand/10 disabled:cursor-not-allowed disabled:opacity-35 ${styles.button}`}
            >
                <Minus className={styles.icon} strokeWidth={1.5} />
            </button>

            <input
                ref={inputRef}
                type="text"
                inputMode="numeric"
                pattern="[0-9]*"
                disabled={disabled}
                value={draft}
                onFocus={(event) => {
                    isFocusedRef.current = true;
                    event.currentTarget.select();
                }}
                onBlur={() => {
                    isFocusedRef.current = false;
                    commitDraft();
                }}
                onChange={handleInputChange}
                onKeyDown={handleKeyDown}
                aria-label={locale === 'en' ? 'Quantity value' : 'Nilai jumlah'}
                className={`h-full min-w-0 flex-1 bg-transparent text-center font-medium text-karima-brand tabular-nums outline-none focus:bg-karima-base/40 disabled:cursor-not-allowed disabled:opacity-50 ${
                    busy ? 'opacity-50' : 'opacity-100'
                } ${styles.input}`}
            />

            <button
                type="button"
                disabled={plusDisabled}
                onClick={() => stepBy(1)}
                aria-label={increaseLabel}
                title={increaseLabel}
                className={`flex h-full shrink-0 items-center justify-center text-karima-brand transition-colors hover:bg-karima-brand/10 disabled:cursor-not-allowed disabled:opacity-30 ${styles.button}`}
            >
                <Plus className={styles.icon} strokeWidth={1.5} />
            </button>
        </div>
    );
}
