import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
interface UpdateOptions {
    mode: 'debounce' | 'immediate';
    maxQuantity: number;
}

const STEP_DEBOUNCE_MS = 300;

export function useCartQuantitySync() {
    const [optimisticQuantities, setOptimisticQuantities] = useState<
        Record<number, number>
    >({});
    const [pendingItems, setPendingItems] = useState<Record<number, boolean>>(
        {},
    );
    const [itemErrors, setItemErrors] = useState<Record<number, string>>({});

    const timersRef = useRef<Record<number, number>>({});
    const seqRef = useRef<Record<number, number>>({});

    useEffect(() => {
        const timers = timersRef.current;

        return () => {
            Object.values(timers).forEach((id) => window.clearTimeout(id));
        };
    }, []);

    function clearPending(itemId: number, seq: number) {
        if (seqRef.current[itemId] !== seq) {
            return;
        }

        setPendingItems((prev) => {
            if (!prev[itemId]) {
                return prev;
            }
            const next = { ...prev };
            delete next[itemId];

            return next;
        });
    }

    function clearOptimistic(itemId: number, seq: number) {
        if (seqRef.current[itemId] !== seq) {
            return;
        }

        setOptimisticQuantities((prev) => {
            if (prev[itemId] === undefined) {
                return prev;
            }
            const next = { ...prev };
            delete next[itemId];

            return next;
        });
    }

    function commitRequest(itemId: number, targetQty: number, seq: number) {
        if (seqRef.current[itemId] !== seq) {
            return;
        }

        if (targetQty <= 0) {
            router.delete(`/api/cart/items/${itemId}`, {
                preserveScroll: true,
                onSuccess: (page) => {
                    if (seqRef.current[itemId] !== seq) {
                        return;
                    }
                    const flashError = (
                        page.props as { flash?: { error?: string } }
                    ).flash?.error;
                    if (flashError) {
                        setItemErrors((prev) => ({
                            ...prev,
                            [itemId]: flashError,
                        }));
                    }
                    clearOptimistic(itemId, seq);
                },
                onError: (errors) => {
                    if (seqRef.current[itemId] !== seq) {
                        return;
                    }
                    const firstError =
                        Object.values(errors)[0] ?? 'Gagal menghapus item.';
                    setItemErrors((prev) => ({
                        ...prev,
                        [itemId]: String(firstError),
                    }));
                    clearOptimistic(itemId, seq);
                },
                onFinish: () => {
                    clearPending(itemId, seq);
                },
            });

            return;
        }

        router.patch(
            `/api/cart/items/${itemId}`,
            { quantity: targetQty },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    if (seqRef.current[itemId] !== seq) {
                        return;
                    }
                    const flashError = (
                        page.props as { flash?: { error?: string } }
                    ).flash?.error;
                    if (flashError) {
                        setItemErrors((prev) => ({
                            ...prev,
                            [itemId]: flashError,
                        }));
                    }
                    clearOptimistic(itemId, seq);
                },
                onError: (errors) => {
                    if (seqRef.current[itemId] !== seq) {
                        return;
                    }
                    const firstError =
                        Object.values(errors)[0] ??
                        'Gagal memperbarui jumlah item.';
                    setItemErrors((prev) => ({
                        ...prev,
                        [itemId]: String(firstError),
                    }));
                    clearOptimistic(itemId, seq);
                },
                onCancel: () => {
                    clearPending(itemId, seq);
                },
                onFinish: () => {
                    clearPending(itemId, seq);
                },
            },
        );
    }

    function updateItemQuantity(
        itemId: number,
        nextQuantity: number,
        options: UpdateOptions,
    ) {
        const existingTimer = timersRef.current[itemId];
        if (existingTimer !== undefined) {
            window.clearTimeout(existingTimer);
            delete timersRef.current[itemId];
        }

        const bounded =
            nextQuantity <= 0
                ? 0
                : Math.min(Math.max(1, options.maxQuantity), nextQuantity);
        const seq = (seqRef.current[itemId] ?? 0) + 1;
        seqRef.current[itemId] = seq;

        setItemErrors((prev) => {
            if (prev[itemId] === undefined) {
                return prev;
            }
            const next = { ...prev };
            delete next[itemId];

            return next;
        });

        if (bounded > 0) {
            setOptimisticQuantities((prev) => ({
                ...prev,
                [itemId]: bounded,
            }));
        }

        setPendingItems((prev) => ({ ...prev, [itemId]: true }));

        if (options.mode === 'debounce') {
            timersRef.current[itemId] = window.setTimeout(() => {
                delete timersRef.current[itemId];
                commitRequest(itemId, bounded, seq);
            }, STEP_DEBOUNCE_MS);
        } else {
            commitRequest(itemId, bounded, seq);
        }
    }

    function removeItem(itemId: number) {
        const existingTimer = timersRef.current[itemId];
        if (existingTimer !== undefined) {
            window.clearTimeout(existingTimer);
            delete timersRef.current[itemId];
        }

        const seq = (seqRef.current[itemId] ?? 0) + 1;
        seqRef.current[itemId] = seq;

        setPendingItems((prev) => ({ ...prev, [itemId]: true }));
        commitRequest(itemId, 0, seq);
    }

    function getDisplayQuantity(
        itemId: number,
        serverQuantity: number,
    ): number {
        return optimisticQuantities[itemId] ?? serverQuantity;
    }

    return {
        updateItemQuantity,
        removeItem,
        getDisplayQuantity,
        pendingItems,
        itemErrors,
    };
}
