import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

const ACTIVE_POLLING_STATES = new Set([
    'pending',
    'awaiting_payment',
    'payment_submitted',
    'verifying_payment',
]);

const FINAL_STATES = new Set([
    'paid',
    'processing',
    'shipped',
    'delivered',
    'cancelled',
    'refunded',
    'expired',
]);

const DEFAULT_INTERVAL_MS = 15_000;
const DEFAULT_MAX_DURATION_MS = 25 * 60 * 1000;

export type OrderStatusChangeKind =
    | 'verified'
    | 'rejected'
    | 'expired'
    | 'cancelled'
    | 'updated';

export interface OrderStatusChange {
    kind: OrderStatusChangeKind;
    state: string;
    stateLabel: string;
    rejectionReason: string | null;
}

export interface UseLiveOrderStatusOptions {
    orderCode: string;
    state: string;
    stateLabel: string;
    isPaymentExpired: boolean;
    paymentRejectionReason: string | null;
    isBusy?: boolean;
    intervalMs?: number;
    maxDurationMs?: number;
}

export interface UseLiveOrderStatusReturn {
    isPolling: boolean;
    isChecking: boolean;
    isTimedOut: boolean;
    statusChange: OrderStatusChange | null;
    checkNow: () => void;
    dismissStatusChange: () => void;
}

function resolveChangeKind(
    state: string,
    isPaymentExpired: boolean,
    paymentRejectionReason: string | null,
): OrderStatusChangeKind {
    if (isPaymentExpired || state === 'expired') {
        return 'expired';
    }

    if (state === 'awaiting_payment' && Boolean(paymentRejectionReason)) {
        return 'rejected';
    }

    if (['paid', 'processing', 'shipped', 'delivered'].includes(state)) {
        return 'verified';
    }

    if (['cancelled', 'refunded'].includes(state)) {
        return 'cancelled';
    }

    return 'updated';
}

export function useLiveOrderStatus({
    orderCode,
    state,
    stateLabel,
    isPaymentExpired,
    paymentRejectionReason,
    isBusy = false,
    intervalMs = DEFAULT_INTERVAL_MS,
    maxDurationMs = DEFAULT_MAX_DURATION_MS,
}: UseLiveOrderStatusOptions): UseLiveOrderStatusReturn {
    const hasRejectionReason = Boolean(paymentRejectionReason);
    const shouldPoll =
        ACTIVE_POLLING_STATES.has(state) &&
        !FINAL_STATES.has(state) &&
        !isPaymentExpired &&
        !hasRejectionReason;

    const [isChecking, setIsChecking] = useState(false);
    const [isTimedOut, setIsTimedOut] = useState(false);
    const [statusChange, setStatusChange] = useState<OrderStatusChange | null>(
        null,
    );

    const inFlightRef = useRef(false);
    const isBusyRef = useRef(isBusy);
    const startedAtRef = useRef<number>(Date.now());
    const previousSnapshotRef = useRef<{
        orderCode: string;
        state: string;
        isPaymentExpired: boolean;
        paymentRejectionReason: string | null;
    }>({
        orderCode,
        state,
        isPaymentExpired,
        paymentRejectionReason,
    });

    useEffect(() => {
        isBusyRef.current = isBusy;
    }, [isBusy]);

    useEffect(() => {
        const prev = previousSnapshotRef.current;

        if (prev.orderCode !== orderCode) {
            previousSnapshotRef.current = {
                orderCode,
                state,
                isPaymentExpired,
                paymentRejectionReason,
            };
            startedAtRef.current = Date.now();
            setIsTimedOut(false);
            setStatusChange(null);

            return;
        }

        const hasChanged =
            prev.state !== state ||
            prev.isPaymentExpired !== isPaymentExpired ||
            prev.paymentRejectionReason !== paymentRejectionReason;

        if (hasChanged) {
            previousSnapshotRef.current = {
                orderCode,
                state,
                isPaymentExpired,
                paymentRejectionReason,
            };
            setStatusChange({
                kind: resolveChangeKind(
                    state,
                    isPaymentExpired,
                    paymentRejectionReason,
                ),
                state,
                stateLabel,
                rejectionReason: paymentRejectionReason,
            });
        }
    }, [
        orderCode,
        state,
        stateLabel,
        isPaymentExpired,
        paymentRejectionReason,
    ]);

    const reloadOrder = useCallback((manual = false) => {
        if (inFlightRef.current) {
            return;
        }

        if (!manual && isBusyRef.current) {
            return;
        }

        inFlightRef.current = true;
        setIsChecking(true);

        router.reload({
            only: ['order'],
            onFinish: () => {
                inFlightRef.current = false;
                setIsChecking(false);
            },
        });
    }, []);

    const checkNow = useCallback(() => {
        reloadOrder(true);
    }, [reloadOrder]);

    const dismissStatusChange = useCallback(() => {
        setStatusChange(null);
    }, []);

    useEffect(() => {
        if (!shouldPoll) {
            return;
        }

        if (isTimedOut) {
            return;
        }

        let intervalId: number | null = null;

        const stopInterval = () => {
            if (intervalId !== null) {
                window.clearInterval(intervalId);
                intervalId = null;
            }
        };

        const hasExceededMaxDuration = () =>
            Date.now() - startedAtRef.current >= maxDurationMs;

        const startInterval = () => {
            stopInterval();

            if (document.hidden) {
                return;
            }

            if (hasExceededMaxDuration()) {
                setIsTimedOut(true);

                return;
            }

            intervalId = window.setInterval(() => {
                if (document.hidden) {
                    return;
                }

                if (hasExceededMaxDuration()) {
                    setIsTimedOut(true);
                    stopInterval();

                    return;
                }

                reloadOrder(false);
            }, intervalMs);
        };

        const handleVisibilityChange = () => {
            if (document.hidden) {
                stopInterval();

                return;
            }

            if (hasExceededMaxDuration()) {
                setIsTimedOut(true);
                stopInterval();

                return;
            }

            reloadOrder(false);
            startInterval();
        };

        startInterval();
        document.addEventListener('visibilitychange', handleVisibilityChange);

        return () => {
            stopInterval();
            document.removeEventListener(
                'visibilitychange',
                handleVisibilityChange,
            );
        };
    }, [shouldPoll, isTimedOut, intervalMs, maxDurationMs, reloadOrder]);

    return {
        isPolling: shouldPoll && !isTimedOut,
        isChecking,
        isTimedOut: shouldPoll && isTimedOut,
        statusChange,
        checkNow,
        dismissStatusChange,
    };
}
