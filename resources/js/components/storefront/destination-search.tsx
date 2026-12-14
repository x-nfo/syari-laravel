import { useEffect, useRef, useState } from 'react';
import { Input } from '@/components/ui/input';

export interface DestinationOption {
    id: number;
    label: string;
    subdistrict_name?: string;
    district_name?: string;
    city_name?: string;
    province_name?: string;
    zip_code?: string;
}

/**
 * Format full Indonesian region hierarchy (kelurahan/kecamatan/kota) for the
 * `city` column (max 120 chars), falling back to `city_name` or `label`.
 */
export function formatDestinationCity(destination: DestinationOption): string {
    const parts = [
        destination.subdistrict_name,
        destination.district_name,
        destination.city_name,
    ]
        .map((part) => part?.trim() ?? '')
        .filter((part) => part !== '');

    const unique: string[] = [];
    for (const part of parts) {
        if (
            !unique.some(
                (existing) => existing.toLowerCase() === part.toLowerCase(),
            )
        ) {
            unique.push(part);
        }
    }

    if (unique.length > 0) {
        return unique.join(', ').slice(0, 120);
    }

    return (destination.city_name || destination.label || '')
        .trim()
        .slice(0, 120);
}

interface DestinationSearchProps {
    id?: string;
    value: string;
    selectedId: string;
    placeholder: string;
    emptyText: string;
    errorText: string;
    loadingText: string;
    invalid?: boolean;
    className?: string;
    onQueryChange: () => void;
    onSelect: (destination: DestinationOption) => void;
}

/**
 * Debounced RajaOngkir destination autocomplete. The parent owns the selected
 * destination id; any typing clears it via `onQueryChange` so a stale id is
 * never saved.
 */
export default function DestinationSearch({
    id,
    value,
    selectedId,
    placeholder,
    emptyText,
    errorText,
    loadingText,
    invalid = false,
    className,
    onQueryChange,
    onSelect,
}: DestinationSearchProps) {
    const [query, setQuery] = useState(value);
    const [options, setOptions] = useState<DestinationOption[]>([]);
    const [loading, setLoading] = useState(false);
    const [searched, setSearched] = useState(false);
    const [error, setError] = useState(false);
    const debounceRef = useRef<number | null>(null);
    const abortRef = useRef<AbortController | null>(null);

    useEffect(
        () => () => {
            if (debounceRef.current !== null) {
                window.clearTimeout(debounceRef.current);
            }
            abortRef.current?.abort();
        },
        [],
    );

    function search(keyword: string) {
        setQuery(keyword);
        setError(false);
        if (selectedId !== '') {
            onQueryChange();
        }
        if (debounceRef.current !== null) {
            window.clearTimeout(debounceRef.current);
        }
        abortRef.current?.abort();

        const trimmed = keyword.trim();
        if (trimmed.length < 3) {
            setOptions([]);
            setSearched(false);
            setLoading(false);
            return;
        }

        setLoading(true);
        debounceRef.current = window.setTimeout(async () => {
            const controller = new AbortController();
            abortRef.current = controller;
            try {
                const res = await fetch(
                    `/api/rajaongkir/destinations?search=${encodeURIComponent(trimmed)}`,
                    {
                        headers: { Accept: 'application/json' },
                        signal: controller.signal,
                    },
                );
                const json = (await res.json()) as {
                    data?: DestinationOption[];
                    error_code?: string;
                };
                if (abortRef.current !== controller) return;
                if (!res.ok || json.error_code) {
                    setOptions([]);
                    setError(true);
                } else {
                    setOptions(json.data ?? []);
                }
                setSearched(true);
            } catch (err) {
                if (err instanceof DOMException && err.name === 'AbortError') {
                    return;
                }
                if (abortRef.current !== controller) return;
                setOptions([]);
                setError(true);
                setSearched(true);
            } finally {
                if (abortRef.current === controller) setLoading(false);
            }
        }, 400);
    }

    function choose(destination: DestinationOption) {
        abortRef.current?.abort();
        setOptions([]);
        setSearched(false);
        setQuery(destination.label);
        onSelect(destination);
    }

    return (
        <div className="relative">
            <Input
                id={id}
                value={query}
                onChange={(event) => search(event.target.value)}
                placeholder={placeholder}
                aria-invalid={invalid}
                autoComplete="off"
                className={className}
            />
            {options.length > 0 && (
                <ul className="absolute z-20 mt-1 max-h-56 w-full overflow-auto rounded border border-karima-base bg-white shadow-lg">
                    {options.map((option) => (
                        <li key={option.id}>
                            <button
                                type="button"
                                onClick={() => choose(option)}
                                className="w-full px-4 py-2 text-left text-sm text-karima-ink hover:bg-karima-base"
                            >
                                {option.label}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {loading && (
                <p className="mt-1 text-xs text-karima-ink/60">{loadingText}</p>
            )}
            {error && (
                <p className="mt-1 text-xs text-amber-700">{errorText}</p>
            )}
            {!loading && !error && searched && options.length === 0 && (
                <p className="mt-1 text-xs text-karima-ink/60">{emptyText}</p>
            )}
        </div>
    );
}
