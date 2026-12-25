import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Clock, RefreshCw, Upload, X } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import {
    useLiveOrderStatus,
    type OrderStatusChangeKind,
} from '@/hooks/use-live-order-status';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    formatIdr,
    formatTaxRate,
    type StorefrontSharedProps,
} from '@/layouts/storefront-layout';

interface ConfirmationProps {
    order: {
        code: string;
        state: string;
        state_label: string;
        can_cancel: boolean;
        can_confirm_delivery: boolean;
        needs_refund: boolean;
        payment_rejection_reason: string | null;
        cancel_reason: string | null;
        customer_name: string;
        customer_email: string;
        shipping_courier: string | null;
        shipping_service: string | null;
        shipping_tracking_number: string | null;
        grand_total: number;
        subtotal: number;
        discount_total: number;
        shipping_total: number;
        tax_enabled?: boolean;
        tax_name?: string;
        tax_rate?: number;
        tax_inclusive?: boolean;
        taxable_amount?: number;
        tax_total?: number;
        payment_receipt_url: string | null;
        payment_receipt_type?: 'image' | 'pdf';
        admin_whatsapp_url?: string | null;
        can_upload_receipt?: boolean;
        receipt_upload_count?: number;
        max_receipt_uploads?: number;
        placed_at: string;
        payment_expires_at?: string | null;
        payment_expires_at_iso?: string | null;
        server_now_iso?: string | null;
        remaining_payment_seconds?: number | null;
        is_within_payment_grace?: boolean;
        is_payment_expired?: boolean;
        paid_at: string | null;
        processing_at: string | null;
        shipped_at: string | null;
        delivered_at: string | null;
        cancelled_at: string | null;
        refunded_at: string | null;
        applied_promotions?: Array<{
            id: number;
            name: string;
            code: string | null;
            bucket: string;
            is_automatic: boolean;
            discount_amount: number;
        }>;
        items: Array<{
            id: number;
            product_name: string;
            variant_name: string;
            quantity: number;
            line_total: number;
            image_url?: string | null;
        }>;
    };
    isSuccessView?: boolean;
}

const PROGRESS_STEPS = [
    { key: 'awaiting_payment', idLabel: 'Bayar', enLabel: 'Payment' },
    { key: 'payment_submitted', idLabel: 'Verifikasi', enLabel: 'Verify' },
    { key: 'paid', idLabel: 'Lunas', enLabel: 'Paid' },
    { key: 'processing', idLabel: 'Diproses', enLabel: 'Processing' },
    { key: 'shipped', idLabel: 'Dikirim', enLabel: 'Shipped' },
    { key: 'delivered', idLabel: 'Selesai', enLabel: 'Delivered' },
] as const;

function stateBadgeClass(state: string): string {
    switch (state) {
        case 'awaiting_payment':
            return 'bg-amber-100 text-amber-800';
        case 'payment_submitted':
            return 'bg-sky-100 text-sky-800';
        case 'paid':
        case 'delivered':
            return 'bg-emerald-100 text-emerald-800';
        case 'processing':
        case 'shipped':
            return 'bg-indigo-100 text-indigo-800';
        case 'cancelled':
            return 'bg-red-100 text-red-800';
        case 'refunded':
            return 'bg-stone-200 text-stone-800';
        default:
            return 'bg-stone-100 text-stone-700';
    }
}

const CANCEL_REASONS = [
    {
        value: 'change_product',
        idLabel: 'Ingin mengubah produk atau ukuran',
        enLabel: 'Want to change product or size',
    },
    {
        value: 'change_address',
        idLabel: 'Ingin mengubah alamat atau kurir pengiriman',
        enLabel: 'Want to change delivery address or courier',
    },
    {
        value: 'change_promo',
        idLabel: 'Ingin mengganti kode promo',
        enLabel: 'Want to change the promo code',
    },
    {
        value: 'other',
        idLabel: 'Lainnya',
        enLabel: 'Other',
    },
] as const;

function formatRemainingTime(ms: number, locale: string): string {
    const totalSeconds = Math.max(0, Math.floor(ms / 1000));
    const days = Math.floor(totalSeconds / 86400);
    const hours = Math.floor((totalSeconds % 86400) / 3600);
    const minutes = Math.floor((totalSeconds % 3600) / 60);
    const seconds = totalSeconds % 60;

    const pad = (n: number) => String(n).padStart(2, '0');
    const clock = `${pad(hours)}:${pad(minutes)}:${pad(seconds)}`;

    if (days > 0) {
        return locale === 'en' ? `${days}d ${clock}` : `${days} hari ${clock}`;
    }

    return clock;
}

function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function statusChangeBannerClass(kind: OrderStatusChangeKind): string {
    switch (kind) {
        case 'verified':
            return 'border-emerald-200 bg-emerald-50 text-emerald-900';
        case 'rejected':
        case 'expired':
        case 'cancelled':
            return 'border-red-200 bg-red-50 text-red-900';
        default:
            return 'border-sky-200 bg-sky-50 text-sky-900';
    }
}

export default function CheckoutConfirmation({
    order,
    isSuccessView = false,
}: ConfirmationProps) {
    const { locale, siteSettings } = usePage<StorefrontSharedProps>().props;
    const receiptForm = useForm<{ receipt: File | null }>({ receipt: null });
    const receiptInputRef = useRef<HTMLInputElement>(null);
    const [receiptPreview, setReceiptPreview] = useState<string | null>(null);
    const receiptFile = receiptForm.data.receipt;
    const cancelForm = useForm<{ cancel_reason: string }>({
        cancel_reason: '',
    });
    const [isCancelDialogOpen, setIsCancelDialogOpen] = useState(false);
    const [selectedCancelReason, setSelectedCancelReason] = useState('');
    const [otherCancelReason, setOtherCancelReason] = useState('');

    const isAwaitingPayment = order.state === 'awaiting_payment';
    const isPaymentSubmitted = order.state === 'payment_submitted';
    const isPaymentPending = isAwaitingPayment || isPaymentSubmitted;
    const receiptUploadCount = order.receipt_upload_count ?? 0;
    const maxReceiptUploads = order.max_receipt_uploads ?? 3;
    const isReceiptLimitReached = receiptUploadCount >= maxReceiptUploads;
    const canUploadReceipt = order.can_upload_receipt === true;
    const hasRejectionReason = Boolean(order.payment_rejection_reason);
    const [isReceiptPreviewOpen, setIsReceiptPreviewOpen] = useState(false);
    const triggeredDeadlineKeysRef = useRef<Set<string>>(new Set());

    const {
        isPolling,
        isChecking,
        isTimedOut,
        statusChange,
        checkNow,
        dismissStatusChange,
    } = useLiveOrderStatus({
        orderCode: order.code,
        state: order.state,
        stateLabel: order.state_label,
        isPaymentExpired: Boolean(order.is_payment_expired),
        paymentRejectionReason: order.payment_rejection_reason,
        needsRefund: order.needs_refund,
        isBusy: receiptForm.processing || cancelForm.processing,
    });
    const isCancelledOrRefunded = ['cancelled', 'refunded'].includes(
        order.state,
    );
    const currentStepIndex = PROGRESS_STEPS.findIndex(
        (step) => step.key === order.state,
    );

    const [remainingMs, setRemainingMs] = useState<number | null>(() => {
        if (!isAwaitingPayment || !order.payment_expires_at_iso) {
            return null;
        }

        const target = Date.parse(order.payment_expires_at_iso);
        if (Number.isNaN(target)) {
            return null;
        }

        const serverNow = order.server_now_iso
            ? Date.parse(order.server_now_iso)
            : Number.NaN;
        const estimatedServerNow = Number.isNaN(serverNow)
            ? Date.now()
            : serverNow;

        return Math.max(0, target - estimatedServerNow);
    });
    const [graceRemainingMs, setGraceRemainingMs] = useState<number | null>(
        () => {
            if (!isAwaitingPayment || !order.payment_expires_at_iso) {
                return null;
            }

            const target = Date.parse(order.payment_expires_at_iso);
            if (Number.isNaN(target)) {
                return null;
            }

            const serverNow = order.server_now_iso
                ? Date.parse(order.server_now_iso)
                : Number.NaN;
            const estimatedServerNow = Number.isNaN(serverNow)
                ? Date.now()
                : serverNow;

            return Math.max(0, target + 5 * 60 * 1000 - estimatedServerNow);
        },
    );

    useEffect(() => {
        if (!isAwaitingPayment || !order.payment_expires_at_iso) {
            setRemainingMs(null);
            setGraceRemainingMs(null);

            return;
        }

        const target = Date.parse(order.payment_expires_at_iso);
        if (Number.isNaN(target)) {
            setRemainingMs(null);
            setGraceRemainingMs(null);

            return;
        }

        const serverNow = order.server_now_iso
            ? Date.parse(order.server_now_iso)
            : Number.NaN;
        const clockOffsetMs = Number.isNaN(serverNow)
            ? 0
            : serverNow - Date.now();
        const graceTarget = target + 5 * 60 * 1000;

        const update = () => {
            const synchronizedNow = Date.now() + clockOffsetMs;
            setRemainingMs(Math.max(0, target - synchronizedNow));
            setGraceRemainingMs(Math.max(0, graceTarget - synchronizedNow));
        };

        update();
        const timer = window.setInterval(update, 1000);

        return () => window.clearInterval(timer);
    }, [isAwaitingPayment, order.payment_expires_at_iso, order.server_now_iso]);

    useEffect(() => {
        if (!receiptFile || !receiptFile.type.startsWith('image/')) {
            setReceiptPreview(null);

            return;
        }

        const url = URL.createObjectURL(receiptFile);
        setReceiptPreview(url);

        return () => URL.revokeObjectURL(url);
    }, [receiptFile]);

    const isDeadlineExpired =
        isAwaitingPayment &&
        (Boolean(order.is_payment_expired) ||
            (graceRemainingMs !== null && graceRemainingMs <= 0));

    const isInGraceWindow =
        isAwaitingPayment &&
        !isDeadlineExpired &&
        (Boolean(order.is_within_payment_grace) ||
            (remainingMs !== null &&
                remainingMs <= 0 &&
                graceRemainingMs !== null &&
                graceRemainingMs > 0));

    useEffect(() => {
        if (!isAwaitingPayment || !order.payment_expires_at_iso) {
            return;
        }

        const deadlineKey = order.payment_expires_at_iso;

        if (
            remainingMs !== null &&
            remainingMs <= 0 &&
            !order.is_within_payment_grace &&
            !order.is_payment_expired
        ) {
            const mainKey = `${deadlineKey}:main`;
            if (!triggeredDeadlineKeysRef.current.has(mainKey)) {
                triggeredDeadlineKeysRef.current.add(mainKey);
                checkNow();
            }
        }

        if (
            graceRemainingMs !== null &&
            graceRemainingMs <= 0 &&
            !order.is_payment_expired
        ) {
            const graceKey = `${deadlineKey}:grace`;
            if (!triggeredDeadlineKeysRef.current.has(graceKey)) {
                triggeredDeadlineKeysRef.current.add(graceKey);
                checkNow();
            }
        }
    }, [
        isAwaitingPayment,
        order.payment_expires_at_iso,
        order.is_within_payment_grace,
        order.is_payment_expired,
        remainingMs,
        graceRemainingMs,
        checkNow,
    ]);

    function clearReceipt() {
        receiptForm.setData('receipt', null);
        receiptForm.clearErrors('receipt');

        if (receiptInputRef.current) {
            receiptInputRef.current.value = '';
        }
    }

    function submitReceipt(e: FormEvent) {
        e.preventDefault();
        receiptForm.post(
            `/${locale}/checkout/confirmation/${order.code}/receipt`,
            {
                forceFormData: true,
            },
        );
    }

    function openCancelDialog() {
        setSelectedCancelReason('');
        setOtherCancelReason('');
        cancelForm.setData('cancel_reason', '');
        cancelForm.clearErrors();
        setIsCancelDialogOpen(true);
    }

    function selectCancelReason(value: string) {
        setSelectedCancelReason(value);

        if (value === 'other') {
            cancelForm.setData('cancel_reason', otherCancelReason);
        } else {
            const option = CANCEL_REASONS.find(
                (reason) => reason.value === value,
            );
            cancelForm.setData(
                'cancel_reason',
                option
                    ? locale === 'en'
                        ? option.enLabel
                        : option.idLabel
                    : '',
            );
        }
    }

    function updateOtherCancelReason(value: string) {
        setOtherCancelReason(value);
        cancelForm.setData('cancel_reason', value);
    }

    function cancelOrder(e: FormEvent) {
        e.preventDefault();
        cancelForm.post(
            `/${locale}/checkout/confirmation/${order.code}/cancel`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    setIsCancelDialogOpen(false);
                },
            },
        );
    }

    function confirmDelivery() {
        router.post(
            `/${locale}/checkout/confirmation/${order.code}/confirm-delivery`,
        );
    }

    const headerEyebrow = isCancelledOrRefunded
        ? locale === 'en'
            ? 'Order Status'
            : 'Status Pesanan'
        : isPaymentPending
          ? isSuccessView || order.state === 'payment_submitted'
              ? locale === 'en'
                  ? 'Payment Proof Received'
                  : 'Bukti Transfer Diterima'
              : locale === 'en'
                ? 'Payment Instructions'
                : 'Instruksi Pembayaran'
          : locale === 'en'
            ? 'Order Details'
            : 'Detail Pesanan';

    return (
        <>
            <Head title={`Order #${order.code}`} />
            <div className="mx-auto max-w-3xl px-4 py-12 lg:px-8">
                <div className="rounded-none border border-karima-brand/20 bg-karima-base p-8">
                    <p className="text-xs font-semibold tracking-widest text-karima-accent uppercase">
                        {headerEyebrow}
                    </p>
                    <div className="mt-2 flex flex-wrap items-center justify-between gap-3">
                        <h1 className="font-serif text-3xl text-karima-brand">
                            #{order.code}
                        </h1>
                        <span
                            className={`inline-flex rounded-full px-3 py-1 text-xs font-semibold transition-colors ${
                                isDeadlineExpired
                                    ? 'bg-red-100 text-red-800'
                                    : stateBadgeClass(order.state)
                            }`}
                        >
                            {isDeadlineExpired
                                ? locale === 'en'
                                    ? 'Payment Expired'
                                    : 'Kedaluwarsa'
                                : order.state_label}
                        </span>
                    </div>
                    <div className="mt-1 flex flex-wrap items-center justify-between gap-2">
                        <p className="text-sm text-karima-ink/70">
                            {order.placed_at}
                        </p>
                        {isPolling && (
                            <div className="inline-flex items-center gap-2 text-xs text-karima-ink/65">
                                <span
                                    aria-hidden="true"
                                    className="h-2 w-2 animate-pulse rounded-full bg-emerald-500"
                                />
                                <span>
                                    {isPaymentPending
                                        ? locale === 'en'
                                            ? 'Monitoring payment status...'
                                            : 'Memantau status pembayaran...'
                                        : locale === 'en'
                                          ? 'Monitoring order status...'
                                          : 'Memantau status pesanan...'}
                                </span>
                            </div>
                        )}
                        {isTimedOut && (
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="text-xs text-karima-ink/60">
                                    {locale === 'en'
                                        ? 'Auto-check paused.'
                                        : 'Pemantauan otomatis dijeda.'}
                                </span>
                                <button
                                    type="button"
                                    onClick={checkNow}
                                    disabled={isChecking}
                                    className="inline-flex items-center gap-1.5 rounded border border-karima-base bg-stone-50 px-2.5 py-1 text-xs font-semibold text-karima-brand transition-colors hover:bg-karima-base/40 disabled:cursor-not-allowed disabled:opacity-60"
                                >
                                    <RefreshCw
                                        aria-hidden="true"
                                        className={`h-3 w-3 ${isChecking ? 'animate-spin' : ''}`}
                                    />
                                    {locale === 'en'
                                        ? 'Check Latest Status'
                                        : 'Periksa Status Terbaru'}
                                </button>
                            </div>
                        )}
                    </div>

                    {statusChange && (
                        <div
                            role="status"
                            className={`mt-5 flex items-start justify-between gap-3 rounded-lg border p-4 text-sm transition-all ${statusChangeBannerClass(statusChange.kind)}`}
                        >
                            <div>
                                <p className="font-semibold">
                                    {statusChange.kind === 'verified'
                                        ? locale === 'en'
                                            ? 'Payment status updated: Payment Verified'
                                            : 'Status diperbarui: Pembayaran Diterima'
                                        : statusChange.kind === 'rejected'
                                          ? locale === 'en'
                                              ? 'Payment proof was rejected'
                                              : 'Bukti pembayaran ditolak'
                                          : statusChange.kind === 'expired'
                                            ? locale === 'en'
                                                ? 'Payment deadline has expired'
                                                : 'Batas waktu pembayaran telah berakhir'
                                            : statusChange.kind === 'cancelled'
                                              ? locale === 'en'
                                                  ? 'Order has been cancelled'
                                                  : 'Pesanan telah dibatalkan'
                                              : locale === 'en'
                                                ? `Order status updated: ${statusChange.stateLabel}`
                                                : `Status pesanan diperbarui: ${statusChange.stateLabel}`}
                                </p>
                                {statusChange.kind === 'rejected' &&
                                    statusChange.rejectionReason && (
                                        <p className="mt-1 text-xs opacity-90">
                                            {statusChange.rejectionReason}
                                        </p>
                                    )}
                            </div>
                            <button
                                type="button"
                                onClick={dismissStatusChange}
                                aria-label={
                                    locale === 'en' ? 'Dismiss' : 'Tutup'
                                }
                                className="shrink-0 rounded p-1 opacity-70 transition-opacity hover:opacity-100"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                    )}

                    {/* Order Progress Stepper */}
                    {!isCancelledOrRefunded && currentStepIndex >= 0 && (
                        <div className="mt-6 grid grid-cols-3 gap-2 sm:grid-cols-6">
                            {PROGRESS_STEPS.map((step, index) => {
                                const completed = index <= currentStepIndex;
                                return (
                                    <div
                                        key={step.key}
                                        className={`rounded-md border px-2 py-2 text-center text-[11px] font-semibold ${
                                            completed
                                                ? 'border-karima-brand bg-karima-brand/10 text-karima-brand'
                                                : 'border-karima-base bg-stone-50 text-karima-ink/45'
                                        }`}
                                    >
                                        {locale === 'en'
                                            ? step.enLabel
                                            : step.idLabel}
                                    </div>
                                );
                            })}
                        </div>
                    )}

                    {/* Payment Rejection Notice */}
                    {order.state === 'awaiting_payment' &&
                        order.payment_rejection_reason && (
                            <div className="mt-6 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                                <p className="font-semibold">
                                    {locale === 'en'
                                        ? 'Previous Payment Proof Was Rejected'
                                        : 'Bukti Transfer Sebelumnya Ditolak'}
                                </p>
                                <p className="mt-1 text-xs">
                                    {order.payment_rejection_reason}
                                </p>
                            </div>
                        )}

                    {/* Cancelled / Refunded Notice */}
                    {isCancelledOrRefunded && (
                        <div className="mt-6 rounded-lg border border-red-200 bg-red-50/70 p-5 text-sm text-red-900">
                            <p className="font-semibold">
                                {order.state === 'refunded'
                                    ? locale === 'en'
                                        ? 'This order has been cancelled and refunded.'
                                        : 'Pesanan ini telah dibatalkan dan dana telah dikembalikan.'
                                    : locale === 'en'
                                      ? 'This order has been cancelled.'
                                      : 'Pesanan ini telah dibatalkan.'}
                            </p>
                            {order.cancel_reason && (
                                <p className="mt-1 text-xs text-red-800/80">
                                    {locale === 'en' ? 'Reason' : 'Alasan'}:{' '}
                                    {order.cancel_reason}
                                </p>
                            )}
                            {order.needs_refund && (
                                <p className="mt-2 text-xs font-medium text-amber-800">
                                    {locale === 'en'
                                        ? 'Your refund is currently being processed by our team.'
                                        : 'Pengembalian dana Anda sedang diproses oleh tim kami.'}
                                </p>
                            )}
                            {order.refunded_at && (
                                <p className="mt-1 text-xs text-stone-600">
                                    {locale === 'en'
                                        ? 'Refunded at'
                                        : 'Dana dikembalikan pada'}
                                    : {order.refunded_at}
                                </p>
                            )}
                        </div>
                    )}

                    {/* Shipping & Tracking Card */}
                    {(order.shipping_tracking_number ||
                        ['shipped', 'delivered'].includes(order.state)) && (
                        <div className="mt-6 rounded-lg border border-karima-base bg-karima-base/30 p-5">
                            <p className="text-xs font-semibold tracking-widest text-karima-accent uppercase">
                                {locale === 'en'
                                    ? 'Shipping Information'
                                    : 'Informasi Pengiriman'}
                            </p>
                            <div className="mt-2 space-y-1 text-sm text-karima-ink">
                                {order.shipping_courier && (
                                    <p>
                                        <span className="text-karima-ink/65">
                                            {locale === 'en'
                                                ? 'Courier'
                                                : 'Kurir'}
                                            :{' '}
                                        </span>
                                        <span className="font-semibold uppercase">
                                            {order.shipping_courier}{' '}
                                            {order.shipping_service ?? ''}
                                        </span>
                                    </p>
                                )}
                                {order.shipping_tracking_number && (
                                    <p>
                                        <span className="text-karima-ink/65">
                                            {locale === 'en'
                                                ? 'Tracking Number'
                                                : 'Nomor Resi'}
                                            :{' '}
                                        </span>
                                        <span className="font-mono font-bold text-karima-brand">
                                            {order.shipping_tracking_number}
                                        </span>
                                    </p>
                                )}
                                {order.shipped_at && (
                                    <p className="text-xs text-karima-ink/65">
                                        {locale === 'en'
                                            ? 'Shipped at'
                                            : 'Dikirim pada'}
                                        : {order.shipped_at}
                                    </p>
                                )}
                                {order.delivered_at && (
                                    <p className="text-xs text-emerald-700">
                                        {locale === 'en'
                                            ? 'Delivered at'
                                            : 'Diterima pada'}
                                        : {order.delivered_at}
                                    </p>
                                )}
                            </div>
                            {order.can_confirm_delivery && (
                                <div className="mt-4">
                                    <button
                                        type="button"
                                        onClick={confirmDelivery}
                                        className="rounded bg-emerald-700 px-5 py-2 text-xs font-semibold tracking-wider text-[#edd3db] uppercase hover:bg-emerald-800"
                                    >
                                        {locale === 'en'
                                            ? 'Confirm Order Received'
                                            : 'Konfirmasi Pesanan Diterima'}
                                    </button>
                                </div>
                            )}
                        </div>
                    )}

                    {/* Bank Transfer Card (ONLY while awaiting payment / verification) */}
                    {isPaymentPending && (
                        <div className="mt-6 rounded-lg border border-karima-base bg-karima-base/40 p-6 text-center">
                            <p className="text-xs tracking-widest text-karima-accent uppercase">
                                {locale === 'en'
                                    ? 'Total Amount'
                                    : 'Total Pembayaran'}
                            </p>
                            <p className="mt-1 text-3xl font-bold text-karima-brand">
                                {formatIdr(order.grand_total)}
                            </p>
                            {order.discount_total > 0 && (
                                <div className="mt-2 space-y-0.5 text-xs text-emerald-700">
                                    <p className="font-semibold">
                                        {locale === 'en'
                                            ? `Total Savings: -${formatIdr(order.discount_total)}`
                                            : `Total Hemat: -${formatIdr(order.discount_total)}`}
                                    </p>
                                    {order.applied_promotions &&
                                        order.applied_promotions.length > 0 && (
                                            <p className="text-[11px] text-emerald-800/80">
                                                {order.applied_promotions
                                                    .map(
                                                        (p) =>
                                                            `${p.code ?? (locale === 'en' ? 'Auto' : 'Otomatis')} (${p.name})`,
                                                    )
                                                    .join(' + ')}
                                            </p>
                                        )}
                                </div>
                            )}
                            <hr className="my-4 border-karima-accent/20" />
                            <p className="text-sm font-semibold">
                                {siteSettings.bank_name}
                            </p>
                            <p className="mt-1 font-mono text-2xl font-bold text-karima-brand">
                                {siteSettings.bank_account_number}
                            </p>
                            <p className="mt-1 text-sm">
                                a.n. {siteSettings.bank_account_holder}
                            </p>
                            {isAwaitingPayment && (
                                <div
                                    className={`mt-4 inline-flex flex-col items-center gap-1 rounded-md border px-4 py-2.5 text-xs ${
                                        isDeadlineExpired
                                            ? 'border-red-200 bg-red-50 text-red-800'
                                            : 'border-amber-200 bg-amber-50/90 text-amber-900'
                                    }`}
                                >
                                    <div className="flex items-center gap-1.5 font-semibold">
                                        <Clock className="h-3.5 w-3.5 shrink-0" />
                                        {isDeadlineExpired ? (
                                            <span>
                                                {locale === 'en'
                                                    ? 'Payment deadline has passed'
                                                    : 'Batas waktu pembayaran telah berakhir'}
                                            </span>
                                        ) : isInGraceWindow ? (
                                            <span>
                                                {locale === 'en'
                                                    ? 'Grace period for uploading transfer proof'
                                                    : 'Masa tenggang unggah bukti transfer'}
                                            </span>
                                        ) : order.payment_expires_at ? (
                                            <span>
                                                {locale === 'en'
                                                    ? `Pay before ${order.payment_expires_at}`
                                                    : `Bayar sebelum ${order.payment_expires_at}`}
                                            </span>
                                        ) : (
                                            <span>
                                                {locale === 'en'
                                                    ? `Please complete transfer within ${siteSettings.payment_expiry_hours} hours.`
                                                    : `Mohon selesaikan transfer dalam ${siteSettings.payment_expiry_hours} jam.`}
                                            </span>
                                        )}
                                    </div>
                                    {!isDeadlineExpired &&
                                        isInGraceWindow &&
                                        graceRemainingMs !== null && (
                                            <span className="font-mono text-sm font-bold tracking-wider">
                                                {locale === 'en'
                                                    ? 'Grace time left: '
                                                    : 'Sisa masa tenggang: '}
                                                {formatRemainingTime(
                                                    graceRemainingMs,
                                                    locale,
                                                )}
                                            </span>
                                        )}
                                    {!isDeadlineExpired &&
                                        !isInGraceWindow &&
                                        remainingMs !== null && (
                                            <span className="font-mono text-sm font-bold tracking-wider">
                                                {locale === 'en'
                                                    ? 'Time left: '
                                                    : 'Sisa waktu: '}
                                                {formatRemainingTime(
                                                    remainingMs,
                                                    locale,
                                                )}
                                            </span>
                                        )}
                                </div>
                            )}
                            {siteSettings.payment_instructions && (
                                <p className="mt-2 text-xs text-karima-ink/75">
                                    {siteSettings.payment_instructions}
                                </p>
                            )}
                        </div>
                    )}

                    {/* Order Summary */}
                    {order.items.length > 0 && (
                        <div className="mt-6 rounded-lg border border-karima-base p-5">
                            <h2 className="font-serif text-lg text-karima-brand">
                                {locale === 'en'
                                    ? 'Order Summary'
                                    : 'Ringkasan Pesanan'}
                            </h2>
                            <div className="mt-3 divide-y divide-karima-base/60 text-sm">
                                {order.items.map((item) => (
                                    <div
                                        key={item.id}
                                        className="flex items-center justify-between py-2"
                                    >
                                        <div className="flex items-center gap-3">
                                            <div className="h-12 w-10 shrink-0 overflow-hidden rounded bg-karima-base">
                                                {item.image_url && (
                                                    <img
                                                        src={item.image_url}
                                                        alt={item.product_name}
                                                        className="h-full w-full object-cover"
                                                    />
                                                )}
                                            </div>
                                            <div>
                                                <p className="font-medium text-karima-ink">
                                                    {item.product_name}
                                                </p>
                                                <p className="text-xs text-karima-ink/60">
                                                    {item.variant_name} &times;{' '}
                                                    {item.quantity}
                                                </p>
                                            </div>
                                        </div>
                                        <span className="font-semibold text-karima-brand">
                                            {formatIdr(item.line_total)}
                                        </span>
                                    </div>
                                ))}
                            </div>
                            <div className="mt-3 space-y-1 border-t border-karima-base pt-3 text-xs text-karima-ink/75">
                                <div className="flex justify-between">
                                    <span>Subtotal</span>
                                    <span>{formatIdr(order.subtotal)}</span>
                                </div>
                                {order.discount_total > 0 && (
                                    <div className="flex justify-between text-emerald-700">
                                        <span>
                                            {locale === 'en'
                                                ? 'Discount'
                                                : 'Diskon'}
                                        </span>
                                        <span>
                                            -{formatIdr(order.discount_total)}
                                        </span>
                                    </div>
                                )}
                                <div className="flex justify-between">
                                    <span>
                                        {locale === 'en'
                                            ? 'Shipping'
                                            : 'Ongkos Kirim'}
                                    </span>
                                    <span>
                                        {formatIdr(order.shipping_total)}
                                    </span>
                                </div>
                                {order.tax_enabled &&
                                    !order.tax_inclusive &&
                                    (order.tax_total ?? 0) > 0 && (
                                        <div className="flex justify-between">
                                            <span>
                                                {order.tax_name ?? 'PPN'} (
                                                {formatTaxRate(
                                                    order.tax_rate ?? 0,
                                                )}
                                                %)
                                            </span>
                                            <span>
                                                {formatIdr(
                                                    order.tax_total ?? 0,
                                                )}
                                            </span>
                                        </div>
                                    )}
                                <div className="flex justify-between pt-1 text-sm font-bold text-karima-brand">
                                    <span>Total</span>
                                    <span>{formatIdr(order.grand_total)}</span>
                                </div>
                                {order.tax_enabled &&
                                    (order.tax_total ?? 0) > 0 && (
                                        <p className="pt-1 text-right text-[11px] text-karima-ink/60">
                                            {order.tax_inclusive
                                                ? locale === 'en'
                                                    ? `Includes ${order.tax_name ?? 'PPN'} ${formatTaxRate(order.tax_rate ?? 0)}%: ${formatIdr(order.tax_total ?? 0)} (DPP ${formatIdr(order.taxable_amount ?? 0)})`
                                                    : `Termasuk ${order.tax_name ?? 'PPN'} ${formatTaxRate(order.tax_rate ?? 0)}%: ${formatIdr(order.tax_total ?? 0)} (DPP ${formatIdr(order.taxable_amount ?? 0)})`
                                                : `DPP: ${formatIdr(order.taxable_amount ?? 0)}`}
                                            {siteSettings.tax_id_number
                                                ? ` • NPWP: ${siteSettings.tax_id_number}`
                                                : ''}
                                        </p>
                                    )}
                            </div>
                        </div>
                    )}

                    {/* Payment receipt status & upload form */}
                    {isPaymentSubmitted && (
                        <div className="mt-8 rounded-lg border border-sky-200 bg-sky-50 p-6">
                            <p className="text-sm font-medium text-sky-900">
                                {locale === 'en'
                                    ? 'Your transfer receipt has been received and is being verified by our admin team.'
                                    : 'Bukti transfer Anda telah diterima dan sedang diverifikasi oleh admin.'}
                            </p>
                            {order.payment_receipt_url &&
                                order.payment_receipt_type === 'image' && (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setIsReceiptPreviewOpen(true)
                                        }
                                        className="mt-3 inline-block text-xs font-semibold text-sky-800 underline hover:text-sky-950"
                                    >
                                        {locale === 'en'
                                            ? 'View submitted transfer receipt'
                                            : 'Lihat bukti transfer yang dikirim'}
                                    </button>
                                )}
                            {order.payment_receipt_url &&
                                order.payment_receipt_type === 'pdf' && (
                                    <a
                                        href={order.payment_receipt_url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="mt-3 inline-block text-xs font-semibold text-sky-800 underline hover:text-sky-950"
                                    >
                                        {locale === 'en'
                                            ? 'View submitted transfer receipt'
                                            : 'Lihat bukti transfer yang dikirim'}
                                    </a>
                                )}
                            {order.admin_whatsapp_url && (
                                <p className="mt-3 text-xs text-sky-800/80">
                                    {locale === 'en' ? (
                                        <>
                                            Uploaded the wrong payment proof?{' '}
                                            <a
                                                href={order.admin_whatsapp_url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="font-semibold underline hover:text-sky-950"
                                            >
                                                Contact Admin via WhatsApp
                                            </a>{' '}
                                            to reset your upload.
                                        </>
                                    ) : (
                                        <>
                                            Salah mengunggah file bukti
                                            transfer?{' '}
                                            <a
                                                href={order.admin_whatsapp_url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="font-semibold underline hover:text-sky-950"
                                            >
                                                Hubungi Admin via WhatsApp
                                            </a>{' '}
                                            untuk reset unggahan.
                                        </>
                                    )}
                                </p>
                            )}
                        </div>
                    )}

                    {['paid', 'processing', 'shipped', 'delivered'].includes(
                        order.state,
                    ) && (
                        <div className="mt-8 rounded-lg border border-emerald-200 bg-emerald-50 p-5 text-sm font-medium text-emerald-900">
                            {locale === 'en'
                                ? 'Your payment has been verified. Thank you for shopping with us.'
                                : 'Pembayaran Anda telah terverifikasi. Terima kasih telah berbelanja bersama kami.'}
                        </div>
                    )}

                    {isAwaitingPayment && isReceiptLimitReached && (
                        <div className="mt-8 rounded-lg border border-amber-200 bg-amber-50 p-6 text-sm text-amber-900">
                            {locale === 'en'
                                ? 'Maximum payment proof upload limit for this order has been reached. Please contact support for assistance.'
                                : 'Batas maksimal unggah bukti transfer untuk pesanan ini telah tercapai. Hubungi admin jika membutuhkan bantuan.'}
                        </div>
                    )}

                    {isAwaitingPayment && hasRejectionReason && (
                        <div className="mt-8 rounded-lg border border-red-200 bg-red-50 p-5 text-sm text-red-900">
                            <p className="font-semibold">
                                {locale === 'en'
                                    ? 'Your previous payment proof was rejected'
                                    : 'Bukti transfer sebelumnya ditolak admin'}
                            </p>
                            <p className="mt-1">
                                {order.payment_rejection_reason}
                            </p>
                        </div>
                    )}

                    {isAwaitingPayment &&
                        canUploadReceipt &&
                        !isDeadlineExpired && (
                            <form
                                onSubmit={submitReceipt}
                                className="mt-8 rounded-lg border border-karima-base p-6"
                            >
                                <h2 className="font-serif text-xl text-karima-brand">
                                    {locale === 'en'
                                        ? 'Upload Transfer Receipt'
                                        : 'Unggah Bukti Transfer'}
                                </h2>
                                <input
                                    ref={receiptInputRef}
                                    id="receipt-upload"
                                    type="file"
                                    accept="image/*,.pdf"
                                    required
                                    onChange={(e) =>
                                        receiptForm.setData(
                                            'receipt',
                                            e.target.files?.[0] ?? null,
                                        )
                                    }
                                    className="sr-only"
                                />
                                <label
                                    htmlFor="receipt-upload"
                                    className={`mt-4 flex cursor-pointer flex-col items-center justify-center gap-3 rounded-lg border-2 border-dashed px-4 py-8 text-center transition-colors ${
                                        receiptFile
                                            ? 'border-karima-brand bg-karima-base/40'
                                            : 'border-karima-brand/40 hover:border-karima-brand hover:bg-karima-base/40'
                                    }`}
                                >
                                    {receiptPreview ? (
                                        <img
                                            src={receiptPreview}
                                            alt={
                                                locale === 'en'
                                                    ? 'Receipt preview'
                                                    : 'Pratinjau bukti transfer'
                                            }
                                            className="max-h-40 rounded object-contain"
                                        />
                                    ) : (
                                        <Upload
                                            aria-hidden="true"
                                            className="h-7 w-7 text-karima-brand"
                                        />
                                    )}
                                    {receiptFile ? (
                                        <span className="text-xs font-semibold text-karima-ink/80">
                                            {receiptFile.name}
                                            <span className="block text-[11px] font-normal text-karima-ink/50">
                                                {formatBytes(receiptFile.size)}{' '}
                                                •{' '}
                                                {locale === 'en'
                                                    ? 'click to replace'
                                                    : 'klik untuk ganti'}
                                            </span>
                                        </span>
                                    ) : (
                                        <span className="text-sm text-karima-ink/70">
                                            {locale === 'en'
                                                ? 'Click to choose an image or PDF'
                                                : 'Klik untuk pilih gambar atau PDF'}
                                            <span className="mt-1 block text-[11px] text-karima-ink/45">
                                                JPG, PNG, WEBP, PDF
                                            </span>
                                        </span>
                                    )}
                                </label>
                                {receiptFile && (
                                    <button
                                        type="button"
                                        onClick={clearReceipt}
                                        className="mt-2 text-xs text-red-600 underline hover:text-red-800"
                                    >
                                        {locale === 'en'
                                            ? 'Remove file'
                                            : 'Hapus berkas'}
                                    </button>
                                )}
                                {receiptForm.errors.receipt && (
                                    <p className="mt-2 text-xs text-red-600">
                                        {receiptForm.errors.receipt}
                                    </p>
                                )}
                                <div className="mt-4 flex flex-wrap items-center gap-3">
                                    <button
                                        type="submit"
                                        disabled={
                                            receiptForm.processing ||
                                            !receiptFile
                                        }
                                        className="rounded bg-karima-brand px-6 py-2.5 text-xs font-semibold tracking-widest text-[#edd3db] uppercase hover:bg-karima-accent disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        {receiptForm.processing
                                            ? locale === 'en'
                                                ? 'Uploading…'
                                                : 'Mengunggah…'
                                            : locale === 'en'
                                              ? 'Submit Payment Proof'
                                              : 'Kirim Bukti Pembayaran'}
                                    </button>
                                    {hasRejectionReason && (
                                        <span className="text-xs text-karima-ink/60">
                                            {locale === 'en'
                                                ? `Remaining upload attempts: ${Math.max(0, maxReceiptUploads - receiptUploadCount)} of ${maxReceiptUploads}`
                                                : `Sisa kesempatan unggah: ${Math.max(0, maxReceiptUploads - receiptUploadCount)} dari ${maxReceiptUploads}`}
                                        </span>
                                    )}
                                </div>
                            </form>
                        )}

                    {/* Cancel Order (subtle link; opens confirmation dialog) */}
                    {order.can_cancel && (
                        <div className="mt-8 border-t border-karima-base/60 pt-4 text-center">
                            <button
                                type="button"
                                onClick={openCancelDialog}
                                className="text-xs font-medium text-karima-ink/50 underline underline-offset-2 hover:text-red-700"
                            >
                                {locale === 'en'
                                    ? 'Cancel this order'
                                    : 'Batalkan pesanan'}
                            </button>
                        </div>
                    )}
                </div>
            </div>

            <Dialog
                open={isReceiptPreviewOpen}
                onOpenChange={setIsReceiptPreviewOpen}
            >
                <DialogContent className="sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>
                            {locale === 'en'
                                ? 'Submitted Transfer Receipt'
                                : 'Bukti Transfer yang Dikirim'}
                        </DialogTitle>
                        <DialogDescription>
                            {locale === 'en'
                                ? 'Preview of the payment proof you uploaded.'
                                : 'Pratinjau bukti transfer yang Anda unggah.'}
                        </DialogDescription>
                    </DialogHeader>
                    {order.payment_receipt_url && (
                        <img
                            src={order.payment_receipt_url}
                            alt={
                                locale === 'en'
                                    ? 'Transfer receipt'
                                    : 'Bukti Transfer'
                            }
                            className="mx-auto max-h-[75vh] w-auto rounded-md object-contain"
                        />
                    )}
                    {order.payment_receipt_url && (
                        <a
                            href={order.payment_receipt_url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="text-center text-xs font-semibold text-karima-brand underline"
                        >
                            {locale === 'en'
                                ? 'Open in new tab'
                                : 'Buka di tab baru'}
                        </a>
                    )}
                </DialogContent>
            </Dialog>

            <Dialog
                open={isCancelDialogOpen}
                onOpenChange={setIsCancelDialogOpen}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            {locale === 'en'
                                ? 'Cancel this order?'
                                : 'Batalkan Pesanan ini?'}
                        </DialogTitle>
                        <DialogDescription>
                            {locale === 'en'
                                ? 'This action cannot be undone. Product stock will be released, and if you have already transferred payment, please contact admin first.'
                                : 'Tindakan ini tidak dapat dibatalkan. Stok produk akan dilepas dan jika Anda sudah melakukan transfer, silakan hubungi admin terlebih dahulu.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={cancelOrder} className="space-y-4">
                        <fieldset className="space-y-2">
                            <legend className="text-xs font-semibold tracking-wide text-karima-ink/70 uppercase">
                                {locale === 'en'
                                    ? 'Reason for cancelling'
                                    : 'Alasan pembatalan'}
                            </legend>
                            {CANCEL_REASONS.map((reason) => (
                                <label
                                    key={reason.value}
                                    className={`flex cursor-pointer items-start gap-2 rounded-md border px-3 py-2 text-sm transition-colors ${
                                        selectedCancelReason === reason.value
                                            ? 'border-karima-brand bg-karima-base/40'
                                            : 'border-karima-base hover:bg-karima-base/20'
                                    }`}
                                >
                                    <input
                                        type="radio"
                                        name="cancel_reason_option"
                                        value={reason.value}
                                        checked={
                                            selectedCancelReason ===
                                            reason.value
                                        }
                                        onChange={() =>
                                            selectCancelReason(reason.value)
                                        }
                                        className="mt-0.5 accent-karima-brand"
                                    />
                                    <span className="text-karima-ink/85">
                                        {locale === 'en'
                                            ? reason.enLabel
                                            : reason.idLabel}
                                    </span>
                                </label>
                            ))}
                        </fieldset>

                        {selectedCancelReason === 'other' && (
                            <input
                                type="text"
                                value={otherCancelReason}
                                onChange={(e) =>
                                    updateOtherCancelReason(e.target.value)
                                }
                                maxLength={255}
                                placeholder={
                                    locale === 'en'
                                        ? 'Tell us your reason'
                                        : 'Tuliskan alasan Anda'
                                }
                                className="w-full rounded-md border border-karima-base px-3 py-2 text-sm focus:border-karima-brand focus:outline-none"
                            />
                        )}

                        {cancelForm.errors.cancel_reason && (
                            <p className="text-xs text-red-600">
                                {cancelForm.errors.cancel_reason}
                            </p>
                        )}

                        <DialogFooter>
                            <button
                                type="button"
                                onClick={() => setIsCancelDialogOpen(false)}
                                className="rounded border border-karima-base px-4 py-2 text-xs font-semibold text-karima-ink/70 hover:bg-karima-base/30"
                            >
                                {locale === 'en' ? 'Go back' : 'Kembali'}
                            </button>
                            <button
                                type="submit"
                                disabled={
                                    cancelForm.processing ||
                                    cancelForm.data.cancel_reason.trim() === ''
                                }
                                className="rounded bg-red-600 px-4 py-2 text-xs font-semibold text-[#edd3db] hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {cancelForm.processing
                                    ? locale === 'en'
                                        ? 'Cancelling…'
                                        : 'Membatalkan…'
                                    : locale === 'en'
                                      ? 'Yes, cancel order'
                                      : 'Ya, Batalkan Pesanan'}
                            </button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
