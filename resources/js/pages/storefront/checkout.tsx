import { Head, router, useForm, usePage } from '@inertiajs/react';
import { AlertCircle, Check, Tag, Truck, X } from 'lucide-react';
import {
    useEffect,
    useRef,
    useState,
    type FormEvent,
    type RefObject,
} from 'react';
import { toast } from 'sonner';
import GoogleAuthButton from '@/components/google-auth-button';
import InputError from '@/components/input-error';
import {
    ShippingStatusAlert,
    type ShippingQuoteStatus,
} from '@/components/storefront/shipping-status-alert';
import {
    formatIdr,
    formatTaxRate,
    type StorefrontSharedProps,
} from '@/layouts/storefront-layout';
import { trackPixel } from '@/lib/meta-pixel';

interface AppliedPromotionData {
    id?: number;
    name: string;
    code: string | null;
    bucket?: string;
    is_automatic: boolean;
    type: string;
    discount_value: number;
    discount_amount?: number;
    summary: string;
}

interface ShippingOption {
    id: string;
    courier_code: string;
    courier_name: string;
    service: string;
    description: string;
    cost: number;
    etd: string;
}

import {
    formatDestinationCity,
    type DestinationOption,
} from '@/components/storefront/destination-search';

interface SavedAddress {
    id: number;
    full_name: string;
    phone: string | null;
    street_line1: string;
    street_line2: string | null;
    city: string;
    province: string | null;
    postal_code: string | null;
    rajaongkir_destination_id: string | null;
    is_default_shipping: boolean;
    needs_region: boolean;
}

function stripInvisibleChars(value: string): string {
    return value
        .replace(/[\u200B-\u200F\u202A-\u202E\u2066-\u2069\uFEFF]/g, '')
        .replace(/[\u00A0\u202F]/g, ' ');
}

function sanitizeInputText(value: string): string {
    return stripInvisibleChars(value).trim();
}

function regionLabel(address: SavedAddress | null): string {
    if (address === null || !address.rajaongkir_destination_id) {
        return '';
    }

    return [address.city, address.province].filter(Boolean).join(', ');
}

interface CheckoutProps {
    addresses?: SavedAddress[];
    default_address?: SavedAddress | null;
    cart: {
        coupon_code: string | null;
        coupon_codes?: string[];
        items: Array<{
            id: number;
            variant_id?: number | null;
            quantity: number;
            product_name: string;
            variant_name: string;
            unit_price?: number;
            compare_at_price?: number | null;
            line_total: number;
            item_discount?: number;
            final_line_total?: number;
            image_url?: string | null;
        }>;
    };
    summary: {
        subtotal: number;
        product_discount?: number;
        order_discount?: number;
        discount_total: number;
        shipping_discount: number;
        shipping_total: number;
        tax_enabled?: boolean;
        tax_name?: string;
        tax_rate?: number;
        tax_inclusive?: boolean;
        tax_on_shipping?: boolean;
        taxable_amount?: number;
        tax_total?: number;
        grand_total: number;
        total_weight: number;
        applied_promotion: AppliedPromotionData | null;
        applied_promotions?: AppliedPromotionData[];
    };
}

export default function CheckoutPage({
    cart,
    summary,
    addresses = [],
    default_address: defaultAddress = null,
}: CheckoutProps) {
    const { locale, auth, siteSettings } =
        usePage<StorefrontSharedProps>().props;

    useEffect(() => {
        trackPixel('InitiateCheckout', {
            content_ids: cart.items
                .filter((item) => item.variant_id)
                .map((item) => String(item.variant_id)),
            content_type: 'product',
            num_items: cart.items.reduce((sum, item) => sum + item.quantity, 0),
            value: cart.items.reduce(
                (sum, item) => sum + (item.final_line_total ?? item.line_total),
                0,
            ),
            currency: 'IDR',
        });
        // Once per checkout page view.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);
    const [destQuery, setDestQuery] = useState(regionLabel(defaultAddress));
    const [selectedAddressId, setSelectedAddressId] = useState<number | null>(
        defaultAddress?.id ?? null,
    );
    const [destinations, setDestinations] = useState<DestinationOption[]>([]);
    const [loadingDestinations, setLoadingDestinations] = useState(false);
    const [hasSearchedDest, setHasSearchedDest] = useState(false);
    const [destError, setDestError] = useState<string | null>(null);
    const [shippingOptions, setShippingOptions] = useState<ShippingOption[]>(
        [],
    );
    const [loadingShipping, setLoadingShipping] = useState(false);
    const [shippingStatus, setShippingStatus] =
        useState<ShippingQuoteStatus>('idle');
    const [shippingError, setShippingError] = useState<string | null>(null);
    const [couponInput, setCouponInput] = useState('');
    const activeCouponCodes: string[] =
        cart.coupon_codes && cart.coupon_codes.length > 0
            ? cart.coupon_codes
            : cart.coupon_code
              ? [cart.coupon_code]
              : [];
    const [applyingCoupon, setApplyingCoupon] = useState(false);
    const destDebounceRef = useRef<number | null>(null);
    const costDebounceRef = useRef<number | null>(null);
    const destAbortRef = useRef<AbortController | null>(null);
    const costAbortRef = useRef<AbortController | null>(null);
    const contactSectionRef = useRef<HTMLElement | null>(null);
    const shippingSectionRef = useRef<HTMLElement | null>(null);
    const destInputRef = useRef<HTMLInputElement | null>(null);
    const firstShippingOptionRef = useRef<HTMLInputElement | null>(null);
    const customerNameRef = useRef<HTMLInputElement | null>(null);
    const customerEmailRef = useRef<HTMLInputElement | null>(null);
    const customerPhoneRef = useRef<HTMLInputElement | null>(null);
    const postalCodeRef = useRef<HTMLInputElement | null>(null);
    const streetLine1Ref = useRef<HTMLInputElement | null>(null);
    const cityRef = useRef<HTMLInputElement | null>(null);
    const provinceRef = useRef<HTMLInputElement | null>(null);
    const prevWeightRef = useRef<number>(summary.total_weight);
    const idempotencyKeyRef = useRef<string>('');
    if (idempotencyKeyRef.current === '') {
        idempotencyKeyRef.current =
            typeof globalThis.crypto?.randomUUID === 'function'
                ? globalThis.crypto.randomUUID()
                : `${Date.now()}-${Math.random().toString(36).slice(2)}`;
    }

    useEffect(() => {
        return () => {
            if (destDebounceRef.current !== null) {
                window.clearTimeout(destDebounceRef.current);
            }
            destAbortRef.current?.abort();
            costAbortRef.current?.abort();
        };
    }, []);

    const form = useForm({
        customer_name: defaultAddress?.full_name ?? auth.user?.name ?? '',
        customer_email: auth.user?.email ?? '',
        customer_phone: defaultAddress?.phone ?? '',
        street_line1: defaultAddress?.street_line1 ?? '',
        street_line2: defaultAddress?.street_line2 ?? '',
        city: defaultAddress?.city ?? '',
        province: defaultAddress?.province ?? '',
        postal_code: defaultAddress?.postal_code ?? '',
        rajaongkir_destination_id:
            defaultAddress?.rajaongkir_destination_id ?? '',
        address_id: defaultAddress?.id ?? (null as number | null),
        save_address: false,
        shipping_courier: '',
        shipping_service: '',
        shipping_cost: 0,
        shipping_etd: '',
        notes: '',
        idempotency_key: idempotencyKeyRef.current,
    });

    function resetShippingSelection(clearDestination = false) {
        costAbortRef.current?.abort();
        setLoadingShipping(false);
        setShippingOptions([]);
        setShippingError(null);
        setShippingStatus('idle');
        form.clearErrors(
            'rajaongkir_destination_id',
            'shipping_courier',
            'shipping_service',
        );
        form.setData((prev) => ({
            ...prev,
            ...(clearDestination ? { rajaongkir_destination_id: '' } : {}),
            shipping_courier: '',
            shipping_service: '',
            shipping_cost: 0,
            shipping_etd: '',
        }));
    }

    useEffect(() => {
        if (prevWeightRef.current === summary.total_weight) {
            return;
        }
        prevWeightRef.current = summary.total_weight;
        const destinationId = Number(form.data.rajaongkir_destination_id);
        resetShippingSelection();
        if (costDebounceRef.current !== null) {
            window.clearTimeout(costDebounceRef.current);
            costDebounceRef.current = null;
        }
        if (destinationId > 0) {
            costDebounceRef.current = window.setTimeout(() => {
                void fetchShippingOptions(destinationId);
            }, 400);
        }

        return () => {
            if (costDebounceRef.current !== null) {
                window.clearTimeout(costDebounceRef.current);
            }
        };
    }, [summary.total_weight]);

    useEffect(() => {
        const destinationId = Number(form.data.rajaongkir_destination_id);
        if (destinationId > 0) {
            void fetchShippingOptions(destinationId);
        }
        // Run once: rates for the auto-filled default address.
    }, []);

    function applyAddress(address: SavedAddress | null) {
        if (destDebounceRef.current !== null) {
            window.clearTimeout(destDebounceRef.current);
            destDebounceRef.current = null;
        }
        destAbortRef.current?.abort();
        setDestinations([]);
        setHasSearchedDest(false);
        setDestError(null);
        setSelectedAddressId(address?.id ?? null);
        setDestQuery(regionLabel(address));
        resetShippingSelection(true);
        form.clearErrors(
            'address_id',
            'customer_name',
            'customer_phone',
            'street_line1',
            'city',
            'province',
            'postal_code',
        );
        form.setData((prev) => ({
            ...prev,
            address_id: address?.id ?? null,
            save_address: false,
            customer_name: address?.full_name ?? prev.customer_name,
            customer_phone: address
                ? (address.phone ?? '')
                : prev.customer_phone,
            street_line1: address?.street_line1 ?? '',
            street_line2: address?.street_line2 ?? '',
            city: address?.city ?? '',
            province: address?.province ?? '',
            postal_code: address?.postal_code ?? '',
            rajaongkir_destination_id: address?.rajaongkir_destination_id ?? '',
        }));

        const destinationId = Number(address?.rajaongkir_destination_id ?? 0);
        if (destinationId > 0) {
            void fetchShippingOptions(destinationId);
        }
    }

    function editAddressField(
        key: 'street_line1' | 'city' | 'province' | 'postal_code',
        value: string,
    ) {
        setSelectedAddressId(null);
        form.clearErrors(key, 'address_id');
        form.setData((prev) => ({ ...prev, [key]: value, address_id: null }));
    }

    function formatShippingError(
        errorCode: string | undefined,
        fallbackMessage?: string,
    ): string {
        if (errorCode === 'rate_limited') {
            return locale === 'en'
                ? 'Shipping rate service is currently busy. Please try again shortly or contact our admin to confirm shipping manually.'
                : 'Layanan cek ongkos kirim sedang padat. Silakan coba beberapa saat lagi atau hubungi admin untuk konfirmasi ongkir manual.';
        }

        if (fallbackMessage) {
            return fallbackMessage;
        }

        return locale === 'en'
            ? 'Unable to load shipping rates right now. Please try again shortly or contact admin.'
            : 'Layanan cek ongkos kirim sedang mengalami gangguan sementara. Silakan coba lagi atau hubungi admin.';
    }

    function searchDestinations(keyword: string) {
        setDestQuery(keyword);
        setDestError(null);

        if (
            form.data.rajaongkir_destination_id !== '' ||
            form.data.shipping_courier !== '' ||
            form.data.shipping_service !== '' ||
            shippingOptions.length > 0 ||
            loadingShipping
        ) {
            resetShippingSelection(true);
        } else {
            setShippingError(null);
            form.clearErrors(
                'rajaongkir_destination_id',
                'shipping_courier',
                'shipping_service',
            );
        }

        if (destDebounceRef.current !== null) {
            window.clearTimeout(destDebounceRef.current);
            destDebounceRef.current = null;
        }
        destAbortRef.current?.abort();

        const trimmed = keyword.trim();
        if (trimmed.length < 3) {
            setDestinations([]);
            setHasSearchedDest(false);
            setLoadingDestinations(false);
            return;
        }

        setLoadingDestinations(true);
        destDebounceRef.current = window.setTimeout(async () => {
            const controller = new AbortController();
            destAbortRef.current = controller;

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
                    message?: string;
                };

                if (destAbortRef.current !== controller) {
                    return;
                }

                if (!res.ok || json.error_code) {
                    setDestinations([]);
                    setDestError(
                        formatShippingError(json.error_code, json.message),
                    );
                } else {
                    setDestinations(json.data ?? []);
                }
                setHasSearchedDest(true);
            } catch (err) {
                if (err instanceof DOMException && err.name === 'AbortError') {
                    return;
                }
                if (destAbortRef.current !== controller) {
                    return;
                }
                setDestinations([]);
                setHasSearchedDest(true);
                setDestError(formatShippingError(undefined));
            } finally {
                if (destAbortRef.current === controller) {
                    setLoadingDestinations(false);
                }
            }
        }, 400);
    }

    async function selectDestination(dest: DestinationOption) {
        if (destDebounceRef.current !== null) {
            window.clearTimeout(destDebounceRef.current);
            destDebounceRef.current = null;
        }
        destAbortRef.current?.abort();

        setDestinations([]);
        setHasSearchedDest(false);
        setDestError(null);
        setDestQuery(dest.label);
        resetShippingSelection();
        const nextCity = formatDestinationCity(dest) || form.data.city;
        const nextProvince = dest.province_name || form.data.province;
        const nextPostalCode = dest.zip_code || form.data.postal_code;
        const clearedFields: Array<'city' | 'province' | 'postal_code'> = [];
        if (sanitizeInputText(nextCity) !== '') clearedFields.push('city');
        if (sanitizeInputText(nextProvince) !== '') {
            clearedFields.push('province');
        }
        if (sanitizeInputText(nextPostalCode) !== '') {
            clearedFields.push('postal_code');
        }
        if (clearedFields.length > 0) {
            form.clearErrors(...clearedFields);
        }
        form.setData((prev) => ({
            ...prev,
            rajaongkir_destination_id: String(dest.id),
            city: formatDestinationCity(dest) || prev.city,
            province: dest.province_name || prev.province,
            postal_code: dest.zip_code || prev.postal_code,
        }));

        void fetchShippingOptions(dest.id);
    }

    async function fetchShippingOptions(destinationId: number) {
        if (!destinationId || destinationId <= 0) {
            setShippingOptions([]);
            setShippingStatus('error');
            const msg =
                locale === 'en'
                    ? 'Please select your shipping district or city first.'
                    : 'Kota atau kecamatan tujuan pengiriman belum dipilih.';
            setShippingError(msg);
            toast.warning(msg);
            return;
        }

        if (!summary.total_weight || summary.total_weight <= 0) {
            setShippingOptions([]);
            setShippingStatus('error');
            const msg =
                locale === 'en'
                    ? 'Cart shipping weight is invalid. Please check your cart items.'
                    : 'Berat keranjang belanja tidak valid atau bernilai nol.';
            setShippingError(msg);
            toast.error(msg);
            return;
        }

        costAbortRef.current?.abort();
        const controller = new AbortController();
        costAbortRef.current = controller;
        const timeoutId = window.setTimeout(() => {
            controller.abort(
                new DOMException('Request timeout', 'TimeoutError'),
            );
        }, 5500);

        setLoadingShipping(true);
        setShippingStatus('loading');
        setShippingError(null);
        try {
            const csrf =
                document.querySelector<HTMLMetaElement>(
                    'meta[name="csrf-token"]',
                )?.content ?? '';
            const res = await fetch('/api/rajaongkir/cost', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    Accept: 'application/json',
                },
                signal: controller.signal,
                body: JSON.stringify({
                    destination: destinationId,
                    weight: summary.total_weight,
                }),
            });
            const json = (await res.json()) as {
                status?: 'ok' | 'stale_fallback' | 'empty' | 'error';
                options?: ShippingOption[];
                error_code?: string;
                message?: string;
            };

            if (costAbortRef.current !== controller) {
                return;
            }

            if (!res.ok || json.status === 'error' || json.error_code) {
                setShippingOptions([]);
                setShippingStatus('error');
                const errMsg = formatShippingError(
                    json.error_code,
                    json.message,
                );
                setShippingError(errMsg);
                toast.error(errMsg);
                return;
            }

            const nextOptions = json.options ?? [];
            setShippingOptions(nextOptions);

            if (json.status === 'empty' || nextOptions.length === 0) {
                setShippingStatus('empty');
                const emptyMsg =
                    json.message ??
                    (locale === 'en'
                        ? 'No courier services are available for this route. Please try another area or contact admin.'
                        : 'Tidak ada layanan kurir yang tersedia untuk rute tujuan ini. Silakan pilih kecamatan lain atau hubungi admin.');
                setShippingError(emptyMsg);
                toast.warning(emptyMsg);
                return;
            }

            if (json.status === 'stale_fallback') {
                setShippingStatus('stale_fallback');
                const staleMsg =
                    json.message ??
                    (locale === 'en'
                        ? 'Showing cached shipping rates while the courier service is busy.'
                        : 'Tarif pengiriman ditampilkan dari data cadangan sementara karena layanan ekspedisi sedang sibuk.');
                setShippingError(staleMsg);
                toast.warning(staleMsg);
                return;
            }

            setShippingStatus('ok');
            setShippingError(null);
            toast.success(
                locale === 'en'
                    ? 'Shipping rates updated.'
                    : 'Tarif ongkos kirim berhasil diperbarui.',
            );
        } catch (err) {
            if (costAbortRef.current !== controller) {
                return;
            }
            if (err instanceof DOMException && err.name === 'AbortError') {
                return;
            }
            setShippingOptions([]);
            setShippingStatus('error');
            const timeoutOrNetMsg =
                err instanceof DOMException && err.name === 'TimeoutError'
                    ? locale === 'en'
                        ? 'Shipping rate request timed out. Please try again or contact admin for manual calculation.'
                        : 'Waktu pengecekan ongkos kirim habis. Silakan coba lagi atau hubungi admin untuk perhitungan manual.'
                    : formatShippingError(undefined);
            setShippingError(timeoutOrNetMsg);
            toast.error(timeoutOrNetMsg);
        } finally {
            window.clearTimeout(timeoutId);
            if (costAbortRef.current === controller) {
                setLoadingShipping(false);
            }
        }
    }

    function applyCouponCode() {
        const trimmed = couponInput.trim();
        if (!trimmed) return;
        setApplyingCoupon(true);
        router.post(
            '/api/cart/coupon',
            { coupon_code: trimmed },
            {
                preserveScroll: true,
                onSuccess: () => setCouponInput(''),
                onFinish: () => setApplyingCoupon(false),
            },
        );
    }

    function removeCouponCode(code?: string) {
        router.delete('/api/cart/coupon', {
            data: code ? { coupon_code: code } : {},
            preserveScroll: true,
            onSuccess: () => setCouponInput(''),
        });
    }

    function validateShippingSelection(): string | null {
        if (loadingShipping) {
            return locale === 'en'
                ? 'Please wait until shipping rates finish loading.'
                : 'Harap tunggu hingga tarif ongkos kirim selesai dimuat.';
        }

        if (form.data.rajaongkir_destination_id.trim() === '') {
            return locale === 'en'
                ? 'Please search and select your shipping district or city first.'
                : 'Silakan cari dan pilih kecamatan atau kota tujuan pengiriman terlebih dahulu.';
        }

        if (shippingOptions.length === 0) {
            return locale === 'en'
                ? 'Shipping options are not available for this destination. Please select another destination.'
                : 'Opsi kurir pengiriman belum tersedia untuk tujuan ini. Silakan pilih tujuan pengiriman yang valid.';
        }

        if (
            form.data.shipping_courier.trim() === '' ||
            form.data.shipping_service.trim() === ''
        ) {
            return locale === 'en'
                ? 'Please select a shipping courier and service first.'
                : 'Silakan pilih kurir dan layanan pengiriman terlebih dahulu.';
        }

        const matchedOption = shippingOptions.find(
            (opt) =>
                opt.courier_code === form.data.shipping_courier &&
                opt.service === form.data.shipping_service,
        );

        if (!matchedOption || form.data.shipping_cost !== matchedOption.cost) {
            return locale === 'en'
                ? 'Selected shipping service is outdated or invalid. Please choose a shipping option again.'
                : 'Pilihan kurir tidak valid atau sudah usang. Silakan pilih ulang layanan pengiriman.';
        }

        return null;
    }

    type BuyerFieldKey =
        | 'customer_name'
        | 'customer_email'
        | 'customer_phone'
        | 'postal_code'
        | 'street_line1'
        | 'city'
        | 'province';

    const buyerFieldRefs: Record<
        BuyerFieldKey,
        RefObject<HTMLInputElement | null>
    > = {
        customer_name: customerNameRef,
        customer_email: customerEmailRef,
        customer_phone: customerPhoneRef,
        postal_code: postalCodeRef,
        street_line1: streetLine1Ref,
        city: cityRef,
        province: provinceRef,
    };

    function focusBuyerField(field: BuyerFieldKey) {
        const el = buyerFieldRefs[field].current;
        if (!el) return;
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        window.setTimeout(() => {
            el.focus({ preventScroll: true });
        }, 150);
    }

    function validateBuyerFields(): BuyerFieldKey | null {
        const requiredFields: Array<{
            key: Exclude<BuyerFieldKey, 'province'>;
            min: number;
            idMsg: string;
            enMsg: string;
            idMinMsg: string;
            enMinMsg: string;
        }> = [
            {
                key: 'customer_name',
                min: 2,
                idMsg: 'Nama lengkap wajib diisi.',
                enMsg: 'Full name is required.',
                idMinMsg: 'Nama lengkap minimal 2 karakter.',
                enMinMsg: 'Full name must be at least 2 characters.',
            },
            {
                key: 'customer_email',
                min: 1,
                idMsg: 'Email wajib diisi.',
                enMsg: 'Email address is required.',
                idMinMsg: 'Email wajib diisi.',
                enMinMsg: 'Email address is required.',
            },
            {
                key: 'customer_phone',
                min: 6,
                idMsg: 'Nomor WhatsApp / HP wajib diisi.',
                enMsg: 'WhatsApp / phone number is required.',
                idMinMsg: 'Nomor WhatsApp / HP minimal 6 karakter.',
                enMinMsg:
                    'WhatsApp / phone number must be at least 6 characters.',
            },
            {
                key: 'postal_code',
                min: 3,
                idMsg: 'Kode pos wajib diisi.',
                enMsg: 'Postal code is required.',
                idMinMsg: 'Kode pos minimal 3 karakter.',
                enMinMsg: 'Postal code must be at least 3 characters.',
            },
            {
                key: 'street_line1',
                min: 5,
                idMsg: 'Alamat lengkap wajib diisi.',
                enMsg: 'Street address is required.',
                idMinMsg: 'Alamat lengkap minimal 5 karakter.',
                enMinMsg: 'Street address must be at least 5 characters.',
            },
            {
                key: 'city',
                min: 2,
                idMsg: 'Kota / kabupaten wajib diisi.',
                enMsg: 'City / regency is required.',
                idMinMsg: 'Kota / kabupaten minimal 2 karakter.',
                enMinMsg: 'City / regency must be at least 2 characters.',
            },
        ];

        const nextErrors: Partial<Record<BuyerFieldKey, string>> = {};
        let firstInvalid: BuyerFieldKey | null = null;

        for (const field of requiredFields) {
            const trimmed = sanitizeInputText(form.data[field.key]);
            if (trimmed === '') {
                nextErrors[field.key] =
                    locale === 'en' ? field.enMsg : field.idMsg;
                if (firstInvalid === null) {
                    firstInvalid = field.key;
                }
            } else if (trimmed.length < field.min) {
                nextErrors[field.key] =
                    locale === 'en' ? field.enMinMsg : field.idMinMsg;
                if (firstInvalid === null) {
                    firstInvalid = field.key;
                }
            }
        }

        const sanitizedEmail = sanitizeInputText(form.data.customer_email);
        if (
            !nextErrors.customer_email &&
            !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(sanitizedEmail)
        ) {
            nextErrors.customer_email =
                locale === 'en'
                    ? 'Please enter a valid email address.'
                    : 'Format email tidak valid.';
            if (firstInvalid === null) {
                firstInvalid = 'customer_email';
            }
        }

        const sanitizedPhone = sanitizeInputText(form.data.customer_phone);
        if (
            !nextErrors.customer_phone &&
            !/^(?=(?:\D*\d){6,})[0-9+\-\s().]+$/.test(sanitizedPhone)
        ) {
            nextErrors.customer_phone =
                locale === 'en'
                    ? 'WhatsApp / phone number must contain at least 6 digits and only digits, spaces, +, -, ., or parentheses.'
                    : 'Nomor WhatsApp / HP harus memuat minimal 6 angka dan hanya boleh berisi angka, spasi, tanda +, -, titik, atau kurung.';
            if (firstInvalid === null) {
                firstInvalid = 'customer_phone';
            }
        }

        form.clearErrors(
            'customer_name',
            'customer_email',
            'customer_phone',
            'postal_code',
            'street_line1',
            'city',
            'province',
        );

        if (firstInvalid !== null) {
            form.setError(nextErrors);
            return firstInvalid;
        }

        return null;
    }

    function submitCheckout(e: FormEvent) {
        e.preventDefault();
        const firstInvalidBuyerField = validateBuyerFields();
        if (firstInvalidBuyerField !== null) {
            focusBuyerField(firstInvalidBuyerField);
            return;
        }

        const errorMessage = validateShippingSelection();
        if (errorMessage !== null) {
            form.setError('shipping_courier', errorMessage);
            shippingSectionRef.current?.scrollIntoView({
                behavior: 'smooth',
                block: 'center',
            });
            window.setTimeout(() => {
                if (
                    form.data.rajaongkir_destination_id.trim() === '' ||
                    shippingOptions.length === 0
                ) {
                    destInputRef.current?.focus({ preventScroll: true });
                } else {
                    firstShippingOptionRef.current?.focus({
                        preventScroll: true,
                    });
                }
            }, 150);
            return;
        }

        form.clearErrors(
            'rajaongkir_destination_id',
            'shipping_courier',
            'shipping_service',
        );
        form.post(`/${locale}/checkout`, {
            preserveScroll: true,
            onError: (errors) => {
                const orderedBuyerKeys: BuyerFieldKey[] = [
                    'customer_name',
                    'customer_email',
                    'customer_phone',
                    'postal_code',
                    'street_line1',
                    'city',
                    'province',
                ];
                const firstServerError = orderedBuyerKeys.find((key) =>
                    Boolean(errors[key]),
                );
                if (firstServerError) {
                    focusBuyerField(firstServerError);
                    return;
                }

                if (errors.address_id) {
                    contactSectionRef.current?.scrollIntoView({
                        behavior: 'smooth',
                        block: 'center',
                    });
                    return;
                }

                if (
                    errors.rajaongkir_destination_id ||
                    errors.shipping_courier ||
                    errors.shipping_service
                ) {
                    shippingSectionRef.current?.scrollIntoView({
                        behavior: 'smooth',
                        block: 'center',
                    });
                }
            },
        });
    }

    const activeShippingError =
        form.errors.rajaongkir_destination_id ||
        form.errors.shipping_courier ||
        form.errors.shipping_service ||
        null;
    const hasSelectedShipping =
        form.data.shipping_courier.trim() !== '' &&
        form.data.shipping_service.trim() !== '';

    const appliedList: AppliedPromotionData[] =
        summary.applied_promotions && summary.applied_promotions.length > 0
            ? summary.applied_promotions
            : summary.applied_promotion
              ? [summary.applied_promotion]
              : [];

    const shippingPromo = appliedList.find(
        (promo) => promo.type === 'shipping_discount',
    );
    const activeShippingDiscount =
        shippingPromo && form.data.shipping_cost > 0
            ? shippingPromo.discount_value <= 0
                ? form.data.shipping_cost
                : Math.min(
                      form.data.shipping_cost,
                      shippingPromo.discount_value,
                  )
            : 0;
    const nonShippingDiscount = Math.max(
        0,
        summary.discount_total - summary.shipping_discount,
    );
    const effectiveDiscount = nonShippingDiscount + activeShippingDiscount;
    const netItemsSubtotal = Math.max(
        0,
        summary.subtotal - nonShippingDiscount,
    );
    const netShipping = Math.max(
        0,
        form.data.shipping_cost - activeShippingDiscount,
    );
    const taxEnabled = Boolean(summary.tax_enabled);
    const taxRate = summary.tax_rate ?? 0;
    const taxInclusive = summary.tax_inclusive ?? true;
    const taxOnShipping = Boolean(summary.tax_on_shipping);
    const taxBase = netItemsSubtotal + (taxOnShipping ? netShipping : 0);
    const effectiveTaxTotal =
        taxEnabled && taxRate > 0
            ? taxInclusive
                ? Math.round((taxBase * taxRate) / (100 + taxRate))
                : Math.round((taxBase * taxRate) / 100)
            : 0;
    const effectiveTaxableAmount =
        taxEnabled && taxRate > 0
            ? taxInclusive
                ? Math.max(0, taxBase - effectiveTaxTotal)
                : taxBase
            : 0;
    const effectiveTotal = Math.max(
        0,
        netItemsSubtotal +
            netShipping +
            (taxEnabled && !taxInclusive ? effectiveTaxTotal : 0),
    );

    return (
        <>
            <Head title="Checkout" />
            <div className="mx-auto max-w-7xl px-4 py-12 lg:px-8">
                <h1 className="font-serif text-3xl text-karima-brand">
                    Checkout
                </h1>

                <form
                    noValidate
                    onSubmit={submitCheckout}
                    className="mt-8 grid gap-10 lg:grid-cols-3"
                >
                    <div className="space-y-6 lg:col-span-2">
                        <section
                            ref={contactSectionRef}
                            className="rounded-lg border border-karima-base p-6"
                        >
                            <h2 className="font-serif text-xl text-karima-brand">
                                {locale === 'en'
                                    ? 'Contact & Shipping Address'
                                    : 'Data Penerima & Alamat Pengiriman'}
                            </h2>
                            {!auth.user && (
                                <div className="mt-4 rounded border border-karima-brand/15 bg-karima-base/20 p-4">
                                    <p className="mb-3 text-sm text-karima-ink">
                                        {locale === 'en'
                                            ? 'Sign in with Google for faster checkout and saved addresses.'
                                            : 'Masuk dengan Google untuk checkout lebih cepat dan gunakan alamat tersimpan.'}
                                    </p>
                                    <GoogleAuthButton
                                        label={
                                            locale === 'en'
                                                ? 'Continue with Google'
                                                : 'Masuk dengan Google'
                                        }
                                        intended={`/${locale}/checkout`}
                                        showSeparator={false}
                                    />
                                </div>
                            )}
                            {addresses.length > 0 && (
                                <div
                                    role="radiogroup"
                                    aria-label={
                                        locale === 'en'
                                            ? 'Saved addresses'
                                            : 'Alamat tersimpan'
                                    }
                                    className="mt-4 grid gap-3 md:grid-cols-2"
                                >
                                    {addresses.map((address) => (
                                        <button
                                            key={address.id}
                                            type="button"
                                            role="radio"
                                            aria-checked={
                                                selectedAddressId === address.id
                                            }
                                            onClick={() =>
                                                applyAddress(address)
                                            }
                                            className={`rounded-lg border-2 p-3 text-left text-sm transition-colors ${
                                                selectedAddressId === address.id
                                                    ? 'border-karima-brand bg-karima-brand/5'
                                                    : 'border-karima-base hover:border-karima-accent/60'
                                            }`}
                                        >
                                            <span className="flex flex-wrap items-center gap-2 font-semibold text-karima-ink">
                                                {address.full_name}
                                                {address.is_default_shipping && (
                                                    <span className="rounded bg-karima-base px-1.5 py-0.5 text-[10px] font-semibold text-karima-brand uppercase">
                                                        {locale === 'en'
                                                            ? 'Default'
                                                            : 'Utama'}
                                                    </span>
                                                )}
                                                {address.needs_region && (
                                                    <span className="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800">
                                                        {locale === 'en'
                                                            ? 'Complete region'
                                                            : 'Lengkapi wilayah'}
                                                    </span>
                                                )}
                                            </span>
                                            <span className="mt-1 block text-karima-ink/70">
                                                {address.street_line1}
                                                {address.street_line2
                                                    ? `, ${address.street_line2}`
                                                    : ''}
                                                , {address.city}
                                                {address.province
                                                    ? `, ${address.province}`
                                                    : ''}{' '}
                                                {address.postal_code ?? ''}
                                            </span>
                                        </button>
                                    ))}
                                    <button
                                        type="button"
                                        role="radio"
                                        aria-checked={
                                            selectedAddressId === null
                                        }
                                        onClick={() => applyAddress(null)}
                                        className={`rounded-lg border-2 border-dashed p-3 text-left text-sm font-semibold transition-colors ${
                                            selectedAddressId === null
                                                ? 'border-karima-brand bg-karima-brand/5 text-karima-brand'
                                                : 'border-karima-base text-karima-ink/70 hover:border-karima-accent/60'
                                        }`}
                                    >
                                        {locale === 'en'
                                            ? 'Ship to a different address'
                                            : 'Kirim ke alamat lain'}
                                    </button>
                                </div>
                            )}
                            <InputError
                                id="checkout-address_id-error"
                                role="alert"
                                message={form.errors.address_id}
                                className="mt-3 text-xs"
                            />
                            <div className="mt-4 grid gap-4 md:grid-cols-2">
                                <div>
                                    <input
                                        ref={customerNameRef}
                                        id="checkout-customer_name"
                                        maxLength={120}
                                        aria-required="true"
                                        aria-label={
                                            locale === 'en'
                                                ? 'Full Name'
                                                : 'Nama Lengkap'
                                        }
                                        aria-invalid={Boolean(
                                            form.errors.customer_name,
                                        )}
                                        aria-describedby={
                                            form.errors.customer_name
                                                ? 'checkout-customer_name-error'
                                                : undefined
                                        }
                                        placeholder={
                                            locale === 'en'
                                                ? 'Full Name'
                                                : 'Nama Lengkap'
                                        }
                                        value={form.data.customer_name}
                                        onChange={(e) => {
                                            form.clearErrors('customer_name');
                                            form.setData(
                                                'customer_name',
                                                e.target.value,
                                            );
                                        }}
                                        className={`w-full rounded border px-3 py-2.5 text-sm ${
                                            form.errors.customer_name
                                                ? 'border-rose-500 focus:border-rose-500 focus:outline-none'
                                                : 'border-karima-accent/30'
                                        }`}
                                    />
                                    <InputError
                                        id="checkout-customer_name-error"
                                        role="alert"
                                        message={form.errors.customer_name}
                                        className="mt-1 text-xs"
                                    />
                                </div>
                                <div>
                                    <input
                                        ref={customerEmailRef}
                                        id="checkout-customer_email"
                                        maxLength={150}
                                        aria-required="true"
                                        aria-label="Email"
                                        type="email"
                                        readOnly={Boolean(auth.user)}
                                        aria-invalid={Boolean(
                                            form.errors.customer_email,
                                        )}
                                        aria-describedby={
                                            form.errors.customer_email
                                                ? 'checkout-customer_email-error'
                                                : undefined
                                        }
                                        placeholder="Email"
                                        value={form.data.customer_email}
                                        onChange={(e) => {
                                            if (auth.user) return;
                                            form.clearErrors('customer_email');
                                            form.setData(
                                                'customer_email',
                                                e.target.value,
                                            );
                                        }}
                                        className={`w-full rounded border px-3 py-2.5 text-sm ${
                                            auth.user
                                                ? 'cursor-not-allowed bg-karima-base/40 text-karima-ink/75'
                                                : ''
                                        } ${
                                            form.errors.customer_email
                                                ? 'border-rose-500 focus:border-rose-500 focus:outline-none'
                                                : 'border-karima-accent/30'
                                        }`}
                                    />
                                    <InputError
                                        id="checkout-customer_email-error"
                                        role="alert"
                                        message={form.errors.customer_email}
                                        className="mt-1 text-xs"
                                    />
                                </div>
                                <div>
                                    <input
                                        ref={customerPhoneRef}
                                        id="checkout-customer_phone"
                                        maxLength={32}
                                        aria-required="true"
                                        aria-label={
                                            locale === 'en'
                                                ? 'WhatsApp / Phone'
                                                : 'No. WhatsApp / HP'
                                        }
                                        aria-invalid={Boolean(
                                            form.errors.customer_phone,
                                        )}
                                        aria-describedby={
                                            form.errors.customer_phone
                                                ? 'checkout-customer_phone-error'
                                                : undefined
                                        }
                                        placeholder={
                                            locale === 'en'
                                                ? 'WhatsApp / Phone'
                                                : 'No. WhatsApp / HP'
                                        }
                                        value={form.data.customer_phone}
                                        onChange={(e) => {
                                            form.clearErrors('customer_phone');
                                            form.setData(
                                                'customer_phone',
                                                stripInvisibleChars(
                                                    e.target.value,
                                                ),
                                            );
                                        }}
                                        className={`w-full rounded border px-3 py-2.5 text-sm ${
                                            form.errors.customer_phone
                                                ? 'border-rose-500 focus:border-rose-500 focus:outline-none'
                                                : 'border-karima-accent/30'
                                        }`}
                                    />
                                    <InputError
                                        id="checkout-customer_phone-error"
                                        role="alert"
                                        message={form.errors.customer_phone}
                                        className="mt-1 text-xs"
                                    />
                                </div>
                                <div>
                                    <input
                                        ref={postalCodeRef}
                                        id="checkout-postal_code"
                                        maxLength={20}
                                        aria-required="true"
                                        aria-label={
                                            locale === 'en'
                                                ? 'Postal Code'
                                                : 'Kode Pos'
                                        }
                                        aria-invalid={Boolean(
                                            form.errors.postal_code,
                                        )}
                                        aria-describedby={
                                            form.errors.postal_code
                                                ? 'checkout-postal_code-error'
                                                : undefined
                                        }
                                        placeholder={
                                            locale === 'en'
                                                ? 'Postal Code'
                                                : 'Kode Pos'
                                        }
                                        value={form.data.postal_code}
                                        onChange={(e) =>
                                            editAddressField(
                                                'postal_code',
                                                e.target.value,
                                            )
                                        }
                                        className={`w-full rounded border px-3 py-2.5 text-sm ${
                                            form.errors.postal_code
                                                ? 'border-rose-500 focus:border-rose-500 focus:outline-none'
                                                : 'border-karima-accent/30'
                                        }`}
                                    />
                                    <InputError
                                        id="checkout-postal_code-error"
                                        role="alert"
                                        message={form.errors.postal_code}
                                        className="mt-1 text-xs"
                                    />
                                </div>
                                <div className="md:col-span-2">
                                    <input
                                        ref={streetLine1Ref}
                                        id="checkout-street_line1"
                                        maxLength={255}
                                        aria-required="true"
                                        aria-label={
                                            locale === 'en'
                                                ? 'Street Address'
                                                : 'Alamat Lengkap'
                                        }
                                        aria-invalid={Boolean(
                                            form.errors.street_line1,
                                        )}
                                        aria-describedby={
                                            form.errors.street_line1
                                                ? 'checkout-street_line1-error'
                                                : undefined
                                        }
                                        placeholder={
                                            locale === 'en'
                                                ? 'Street Address'
                                                : 'Alamat Lengkap (Jalan, No. Rumah)'
                                        }
                                        value={form.data.street_line1}
                                        onChange={(e) =>
                                            editAddressField(
                                                'street_line1',
                                                e.target.value,
                                            )
                                        }
                                        className={`w-full rounded border px-3 py-2.5 text-sm ${
                                            form.errors.street_line1
                                                ? 'border-rose-500 focus:border-rose-500 focus:outline-none'
                                                : 'border-karima-accent/30'
                                        }`}
                                    />
                                    <InputError
                                        id="checkout-street_line1-error"
                                        role="alert"
                                        message={form.errors.street_line1}
                                        className="mt-1 text-xs"
                                    />
                                </div>
                                <div>
                                    <input
                                        ref={cityRef}
                                        id="checkout-city"
                                        maxLength={120}
                                        aria-required="true"
                                        aria-label={
                                            locale === 'en'
                                                ? 'City'
                                                : 'Kota / Kabupaten'
                                        }
                                        aria-invalid={Boolean(form.errors.city)}
                                        aria-describedby={
                                            form.errors.city
                                                ? 'checkout-city-error'
                                                : undefined
                                        }
                                        placeholder={
                                            locale === 'en'
                                                ? 'City'
                                                : 'Kota / Kabupaten'
                                        }
                                        value={form.data.city}
                                        onChange={(e) =>
                                            editAddressField(
                                                'city',
                                                e.target.value,
                                            )
                                        }
                                        className={`w-full rounded border px-3 py-2.5 text-sm ${
                                            form.errors.city
                                                ? 'border-rose-500 focus:border-rose-500 focus:outline-none'
                                                : 'border-karima-accent/30'
                                        }`}
                                    />
                                    <InputError
                                        id="checkout-city-error"
                                        role="alert"
                                        message={form.errors.city}
                                        className="mt-1 text-xs"
                                    />
                                </div>
                                <div>
                                    <input
                                        ref={provinceRef}
                                        id="checkout-province"
                                        maxLength={120}
                                        aria-label={
                                            locale === 'en'
                                                ? 'Province'
                                                : 'Provinsi'
                                        }
                                        aria-invalid={Boolean(
                                            form.errors.province,
                                        )}
                                        aria-describedby={
                                            form.errors.province
                                                ? 'checkout-province-error'
                                                : undefined
                                        }
                                        placeholder={
                                            locale === 'en'
                                                ? 'Province'
                                                : 'Provinsi'
                                        }
                                        value={form.data.province}
                                        onChange={(e) =>
                                            editAddressField(
                                                'province',
                                                e.target.value,
                                            )
                                        }
                                        className={`w-full rounded border px-3 py-2.5 text-sm ${
                                            form.errors.province
                                                ? 'border-rose-500 focus:border-rose-500 focus:outline-none'
                                                : 'border-karima-accent/30'
                                        }`}
                                    />
                                    <InputError
                                        id="checkout-province-error"
                                        role="alert"
                                        message={form.errors.province}
                                        className="mt-1 text-xs"
                                    />
                                </div>
                            </div>
                            {auth.user && selectedAddressId === null && (
                                <label className="mt-4 flex items-center gap-2 text-sm text-karima-ink">
                                    <input
                                        type="checkbox"
                                        checked={form.data.save_address}
                                        onChange={(e) =>
                                            form.setData(
                                                'save_address',
                                                e.target.checked,
                                            )
                                        }
                                    />
                                    {locale === 'en'
                                        ? 'Save this address to my address book'
                                        : 'Simpan alamat ini ke buku alamat'}
                                </label>
                            )}
                        </section>

                        {/* RajaOngkir Shipping Selector */}
                        <section
                            ref={shippingSectionRef}
                            aria-labelledby="shipping-courier-heading"
                            className={`rounded-lg border p-6 transition-colors ${
                                activeShippingError
                                    ? 'border-rose-400 bg-rose-50/20 ring-1 ring-rose-200 dark:border-rose-700 dark:bg-rose-950/10 dark:ring-rose-900/40'
                                    : 'border-karima-base dark:border-karima-gold/20'
                            }`}
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2
                                    id="shipping-courier-heading"
                                    className="flex items-center gap-2 font-serif text-xl text-karima-brand dark:text-karima-gold"
                                >
                                    <Truck className="h-5 w-5 shrink-0" />
                                    <span>
                                        {locale === 'en'
                                            ? 'Shipping Courier'
                                            : 'Pilih Pengiriman'}
                                    </span>
                                </h2>
                                <span className="text-xs font-medium text-karima-ink/65 dark:text-karima-base/60">
                                    {locale === 'en'
                                        ? `Weight: ${summary.total_weight} g`
                                        : `Berat: ${summary.total_weight} gr`}
                                </span>
                            </div>

                            {activeShippingError && (
                                <div
                                    id="shipping-selection-error"
                                    role="alert"
                                    aria-live="polite"
                                    className="mt-4 flex items-start gap-2.5 rounded-md border border-rose-300 bg-rose-50 p-3 text-xs font-medium text-rose-900 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-200"
                                >
                                    <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-rose-600 dark:text-rose-400" />
                                    <span>{activeShippingError}</span>
                                </div>
                            )}

                            <div className="relative mt-4">
                                <input
                                    ref={destInputRef}
                                    type="text"
                                    value={destQuery}
                                    onChange={(e) =>
                                        searchDestinations(e.target.value)
                                    }
                                    aria-invalid={
                                        Boolean(activeShippingError) &&
                                        form.data.rajaongkir_destination_id.trim() ===
                                            ''
                                    }
                                    placeholder={
                                        locale === 'en'
                                            ? 'Search district / city (min. 3 chars)...'
                                            : 'Cari kecamatan / kota (min. 3 huruf)...'
                                    }
                                    className={`w-full rounded border px-3 py-2.5 text-sm text-karima-ink transition-colors focus:ring-2 focus:ring-karima-brand/30 focus:outline-none ${
                                        Boolean(activeShippingError) &&
                                        form.data.rajaongkir_destination_id.trim() ===
                                            ''
                                            ? 'border-rose-400 focus:border-rose-500'
                                            : 'border-karima-accent/30 focus:border-karima-brand'
                                    }`}
                                />
                                {destinations.length > 0 && (
                                    <ul className="absolute z-20 mt-1 max-h-56 w-full overflow-auto rounded-none border border-karima-brand/25 bg-karima-base shadow-lg">
                                        {destinations.map((dest) => (
                                            <li key={dest.id}>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        void selectDestination(
                                                            dest,
                                                        )
                                                    }
                                                    className="w-full px-4 py-2 text-left text-sm text-karima-ink hover:bg-karima-base"
                                                >
                                                    {dest.label}
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>

                            {loadingDestinations && (
                                <p className="mt-2 text-xs text-karima-ink/60 dark:text-karima-base/60">
                                    {locale === 'en'
                                        ? 'Searching destinations...'
                                        : 'Mencari alamat tujuan...'}
                                </p>
                            )}

                            {destError && (
                                <div className="mt-3 rounded-md border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200">
                                    {destError}
                                </div>
                            )}

                            {!loadingDestinations &&
                                !destError &&
                                hasSearchedDest &&
                                destinations.length === 0 &&
                                destQuery.trim().length >= 3 && (
                                    <p className="mt-2 text-xs text-karima-ink/60 dark:text-karima-base/60">
                                        {locale === 'en'
                                            ? 'No matching destination found. Try another district or city keyword.'
                                            : 'Alamat tujuan tidak ditemukan. Coba kata kunci kecamatan atau kota lain.'}
                                    </p>
                                )}

                            <ShippingStatusAlert
                                status={shippingStatus}
                                message={shippingError}
                                locale={locale}
                                whatsappUrl={siteSettings.whatsapp_url}
                                onRetry={() => {
                                    const destId = Number(
                                        form.data.rajaongkir_destination_id,
                                    );
                                    void fetchShippingOptions(destId);
                                }}
                            />

                            {shippingOptions.length > 0 && (
                                <div
                                    role="radiogroup"
                                    aria-labelledby="shipping-courier-heading"
                                    aria-invalid={Boolean(activeShippingError)}
                                    aria-describedby={
                                        activeShippingError
                                            ? 'shipping-selection-error'
                                            : undefined
                                    }
                                    className="mt-4 space-y-2.5"
                                >
                                    {shippingOptions.map((opt, index) => {
                                        const isSelected =
                                            form.data.shipping_courier ===
                                                opt.courier_code &&
                                            form.data.shipping_service ===
                                                opt.service;
                                        const inputId = `shipping-option-${opt.id}`;

                                        return (
                                            <label
                                                key={opt.id}
                                                htmlFor={inputId}
                                                className={`flex w-full cursor-pointer items-start justify-between gap-3 rounded-lg border-2 p-3.5 transition-all focus-within:ring-2 focus-within:ring-karima-brand focus-within:ring-offset-2 sm:items-center sm:p-4 ${
                                                    isSelected
                                                        ? 'border-karima-brand bg-karima-brand/5 shadow-sm ring-1 ring-karima-brand/20'
                                                        : activeShippingError
                                                          ? 'border-rose-400 bg-transparent hover:border-karima-brand hover:bg-karima-brand/5'
                                                          : 'border-karima-brand/20 bg-transparent hover:border-karima-brand/60 hover:bg-karima-brand/5'
                                                }`}
                                            >
                                                <div className="flex min-w-0 flex-1 items-start gap-3 sm:items-center">
                                                    <input
                                                        ref={
                                                            index === 0
                                                                ? firstShippingOptionRef
                                                                : undefined
                                                        }
                                                        id={inputId}
                                                        type="radio"
                                                        name="shipping_option"
                                                        value={opt.id}
                                                        checked={isSelected}
                                                        aria-checked={
                                                            isSelected
                                                        }
                                                        onChange={() => {
                                                            form.clearErrors(
                                                                'rajaongkir_destination_id',
                                                                'shipping_courier',
                                                                'shipping_service',
                                                            );
                                                            form.setData(
                                                                (prev) => ({
                                                                    ...prev,
                                                                    shipping_courier:
                                                                        opt.courier_code,
                                                                    shipping_service:
                                                                        opt.service,
                                                                    shipping_cost:
                                                                        opt.cost,
                                                                    shipping_etd:
                                                                        opt.etd,
                                                                }),
                                                            );
                                                        }}
                                                        className="sr-only"
                                                    />
                                                    <span
                                                        aria-hidden="true"
                                                        className={`mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2 transition-colors sm:mt-0 ${
                                                            isSelected
                                                                ? 'border-karima-brand bg-karima-brand text-[#edd3db]'
                                                                : 'border-karima-ink/35 bg-white'
                                                        }`}
                                                    >
                                                        {isSelected && (
                                                            <Check className="h-3 w-3 stroke-[3]" />
                                                        )}
                                                    </span>
                                                    <div className="min-w-0 flex-1">
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <span className="text-sm font-semibold text-karima-ink">
                                                                {
                                                                    opt.courier_name
                                                                }
                                                            </span>
                                                            <span className="rounded bg-karima-base px-2 py-0.5 text-xs font-semibold text-karima-brand">
                                                                {opt.service}
                                                            </span>
                                                            {isSelected && (
                                                                <span className="rounded-full bg-karima-brand px-2 py-0.5 text-[10px] font-semibold tracking-wider text-[#edd3db] uppercase">
                                                                    {locale ===
                                                                    'en'
                                                                        ? 'Selected'
                                                                        : 'Dipilih'}
                                                                </span>
                                                            )}
                                                        </div>
                                                        <div className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-karima-ink/65">
                                                            {opt.description &&
                                                                opt.description.toLowerCase() !==
                                                                    opt.service.toLowerCase() && (
                                                                    <span>
                                                                        {
                                                                            opt.description
                                                                        }
                                                                    </span>
                                                                )}
                                                            {opt.etd && (
                                                                <span className="font-medium text-karima-ink/80">
                                                                    {locale ===
                                                                    'en'
                                                                        ? `Est. ${opt.etd}`
                                                                        : `Estimasi ${opt.etd}`}
                                                                </span>
                                                            )}
                                                        </div>
                                                    </div>
                                                </div>
                                                <span className="shrink-0 text-right text-sm font-bold text-karima-brand sm:text-base">
                                                    {formatIdr(opt.cost)}
                                                </span>
                                            </label>
                                        );
                                    })}
                                </div>
                            )}
                        </section>

                        {/* Payment Method (Bank Transfer Only) */}
                        <section className="rounded-lg border border-karima-base bg-karima-base/30 p-6">
                            <h2 className="font-serif text-xl text-karima-brand">
                                {locale === 'en'
                                    ? 'Payment Method'
                                    : 'Metode Pembayaran'}
                            </h2>
                            <p className="mt-2 text-sm font-semibold">
                                Transfer Bank Manual — {siteSettings.bank_name}
                            </p>
                            <p className="mt-1 text-xs text-karima-ink/70">
                                {locale === 'en'
                                    ? `Transfer instructions & upload proof form will appear right after placing your order. Please complete payment within ${siteSettings.payment_expiry_hours} hours.`
                                    : `Instruksi nomor rekening & form unggah bukti transfer akan muncul segera setelah pesanan dibuat. Batas waktu pembayaran ${siteSettings.payment_expiry_hours} jam.`}
                            </p>
                            {siteSettings.payment_instructions && (
                                <p className="mt-2 text-xs text-karima-ink/75">
                                    {siteSettings.payment_instructions}
                                </p>
                            )}
                        </section>
                    </div>

                    {/* Order Summary */}
                    <div className="h-fit rounded-lg border border-karima-base bg-karima-base/30 p-6">
                        <h2 className="font-serif text-xl text-karima-brand">
                            {locale === 'en'
                                ? 'Order Summary'
                                : 'Ringkasan Pesanan'}
                        </h2>
                        <ul className="mt-4 space-y-2 border-b border-karima-accent/20 pb-4 text-sm">
                            {cart.items.map((item) => {
                                const hasItemDiscount =
                                    (item.item_discount ?? 0) > 0;
                                const compareLineTotal =
                                    item.compare_at_price &&
                                    item.unit_price !== undefined &&
                                    item.compare_at_price > item.unit_price
                                        ? item.compare_at_price * item.quantity
                                        : null;
                                const displayedLineTotal = hasItemDiscount
                                    ? (item.final_line_total ??
                                      Math.max(
                                          0,
                                          item.line_total -
                                              (item.item_discount ?? 0),
                                      ))
                                    : item.line_total;
                                const struckLineTotal = hasItemDiscount
                                    ? (compareLineTotal ?? item.line_total)
                                    : compareLineTotal;

                                return (
                                    <li
                                        key={item.id}
                                        className="flex items-center justify-between gap-2"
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
                                            <span>
                                                {item.product_name} (
                                                {item.variant_name}) &times;{' '}
                                                {item.quantity}
                                            </span>
                                        </div>
                                        <span className="flex flex-col items-end font-medium">
                                            <span
                                                className={
                                                    struckLineTotal
                                                        ? 'text-rose-700'
                                                        : ''
                                                }
                                            >
                                                {formatIdr(displayedLineTotal)}
                                            </span>
                                            {struckLineTotal &&
                                                struckLineTotal >
                                                    displayedLineTotal && (
                                                    <span className="text-xs font-normal text-karima-ink/45 line-through">
                                                        {formatIdr(
                                                            struckLineTotal,
                                                        )}
                                                    </span>
                                                )}
                                        </span>
                                    </li>
                                );
                            })}
                        </ul>
                        <div className="mt-4 flex gap-2">
                            <input
                                type="text"
                                value={couponInput}
                                onChange={(e) =>
                                    setCouponInput(e.target.value.toUpperCase())
                                }
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        e.preventDefault();
                                        e.stopPropagation();
                                        if (
                                            !applyingCoupon &&
                                            couponInput.trim() !== ''
                                        ) {
                                            applyCouponCode();
                                        }
                                    }
                                }}
                                placeholder={
                                    locale === 'en'
                                        ? 'Coupon code'
                                        : 'Kode kupon'
                                }
                                className="w-full rounded-none border border-karima-brand/25 bg-transparent px-3 py-2 text-xs text-karima-ink uppercase placeholder:text-karima-ink/60 focus:border-karima-brand focus:outline-none"
                            />
                            <button
                                type="button"
                                disabled={applyingCoupon}
                                onClick={applyCouponCode}
                                className="rounded border border-karima-brand px-3 py-2 text-xs font-semibold text-karima-brand uppercase hover:bg-karima-brand hover:text-[#edd3db] disabled:opacity-50"
                            >
                                {locale === 'en' ? 'Apply' : 'Pakai'}
                            </button>
                        </div>

                        {(activeCouponCodes.length > 0 ||
                            appliedList.length > 0) && (
                            <div className="mt-3 space-y-2">
                                {appliedList.map((promo, index) => (
                                    <div
                                        key={promo.id ?? index}
                                        className="flex items-center justify-between gap-2 rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-900"
                                    >
                                        <div className="flex items-center gap-1.5">
                                            <Tag className="h-3.5 w-3.5 shrink-0" />
                                            <span>
                                                <strong>
                                                    {promo.is_automatic
                                                        ? locale === 'en'
                                                            ? 'Auto Promo'
                                                            : 'Promo Otomatis'
                                                        : promo.code ||
                                                          cart.coupon_code}
                                                </strong>
                                                {` — ${promo.name} (${promo.summary})`}
                                            </span>
                                        </div>
                                        {!promo.is_automatic && promo.code && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    removeCouponCode(
                                                        promo.code ?? undefined,
                                                    )
                                                }
                                                className="inline-flex shrink-0 items-center gap-0.5 text-emerald-800 hover:underline"
                                            >
                                                <X className="h-3.5 w-3.5" />
                                                {locale === 'en'
                                                    ? 'Remove'
                                                    : 'Hapus'}
                                            </button>
                                        )}
                                    </div>
                                ))}

                                {activeCouponCodes
                                    .filter(
                                        (code) =>
                                            !appliedList.some(
                                                (p) =>
                                                    !p.is_automatic &&
                                                    p.code?.toUpperCase() ===
                                                        code.toUpperCase(),
                                            ),
                                    )
                                    .map((code) => (
                                        <div
                                            key={code}
                                            className="flex items-center justify-between gap-2 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900"
                                        >
                                            <span>
                                                {locale === 'en'
                                                    ? `Coupon ${code} is not currently eligible for this cart.`
                                                    : `Kupon ${code} belum memenuhi syarat keranjang saat ini.`}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    removeCouponCode(code)
                                                }
                                                className="inline-flex shrink-0 items-center gap-0.5 font-semibold hover:underline"
                                            >
                                                <X className="h-3.5 w-3.5" />
                                                {locale === 'en'
                                                    ? 'Remove'
                                                    : 'Hapus'}
                                            </button>
                                        </div>
                                    ))}
                            </div>
                        )}

                        <dl className="mt-4 space-y-2 text-sm">
                            <div className="flex justify-between">
                                <dt>Subtotal</dt>
                                <dd>{formatIdr(summary.subtotal)}</dd>
                            </div>
                            <div className="flex justify-between">
                                <dt>
                                    {locale === 'en' ? 'Shipping' : 'Ongkir'}
                                </dt>
                                <dd className="flex items-baseline gap-2">
                                    {!hasSelectedShipping ? (
                                        <span className="text-xs font-medium text-amber-700 dark:text-amber-400">
                                            {locale === 'en'
                                                ? 'Not selected'
                                                : 'Belum dipilih'}
                                        </span>
                                    ) : activeShippingDiscount > 0 ? (
                                        <>
                                            <span className="text-xs text-karima-ink/45 line-through">
                                                {formatIdr(
                                                    form.data.shipping_cost,
                                                )}
                                            </span>
                                            <span className="font-medium text-emerald-700">
                                                {form.data.shipping_cost -
                                                    activeShippingDiscount <=
                                                0
                                                    ? locale === 'en'
                                                        ? 'Free'
                                                        : 'Gratis'
                                                    : formatIdr(
                                                          form.data
                                                              .shipping_cost -
                                                              activeShippingDiscount,
                                                      )}
                                            </span>
                                        </>
                                    ) : (
                                        formatIdr(form.data.shipping_cost)
                                    )}
                                </dd>
                            </div>
                            {nonShippingDiscount > 0 && (
                                <div className="flex justify-between text-emerald-700">
                                    <dt>
                                        {locale === 'en'
                                            ? 'Promo Discount'
                                            : 'Diskon Promo'}
                                    </dt>
                                    <dd>-{formatIdr(nonShippingDiscount)}</dd>
                                </div>
                            )}
                            {activeShippingDiscount > 0 && (
                                <div className="flex justify-between text-emerald-700">
                                    <dt>
                                        {locale === 'en'
                                            ? 'Shipping Discount'
                                            : 'Potongan Ongkir'}
                                    </dt>
                                    <dd>
                                        -{formatIdr(activeShippingDiscount)}
                                    </dd>
                                </div>
                            )}
                            {taxEnabled &&
                                !taxInclusive &&
                                effectiveTaxTotal > 0 && (
                                    <div className="flex justify-between">
                                        <dt>
                                            {summary.tax_name ?? 'PPN'} (
                                            {formatTaxRate(taxRate)}%)
                                        </dt>
                                        <dd>{formatIdr(effectiveTaxTotal)}</dd>
                                    </div>
                                )}
                            <div className="flex items-baseline justify-between border-t border-karima-accent/20 pt-3 text-base font-bold text-karima-brand">
                                <dt>Total</dt>
                                <dd className="flex items-baseline gap-2">
                                    {effectiveDiscount > 0 && (
                                        <span className="text-xs font-normal text-karima-ink/45 line-through">
                                            {formatIdr(
                                                summary.subtotal +
                                                    form.data.shipping_cost +
                                                    (taxEnabled && !taxInclusive
                                                        ? effectiveTaxTotal
                                                        : 0),
                                            )}
                                        </span>
                                    )}
                                    <span>{formatIdr(effectiveTotal)}</span>
                                </dd>
                            </div>
                            {taxEnabled &&
                                taxInclusive &&
                                effectiveTaxTotal > 0 && (
                                    <p className="text-right text-[11px] text-karima-ink/65">
                                        {locale === 'en'
                                            ? `Includes ${summary.tax_name ?? 'PPN'} ${formatTaxRate(taxRate)}%: ${formatIdr(effectiveTaxTotal)} (DPP ${formatIdr(effectiveTaxableAmount)})`
                                            : `Termasuk ${summary.tax_name ?? 'PPN'} ${formatTaxRate(taxRate)}%: ${formatIdr(effectiveTaxTotal)} (DPP ${formatIdr(effectiveTaxableAmount)})`}
                                    </p>
                                )}
                        </dl>

                        <button
                            type="submit"
                            disabled={form.processing || loadingShipping}
                            className="mt-6 w-full rounded bg-karima-brand px-6 py-3 text-xs font-semibold tracking-widest text-[#edd3db] uppercase hover:bg-karima-accent disabled:opacity-50"
                        >
                            {locale === 'en' ? 'Place Order' : 'Buat Pesanan'}
                        </button>
                    </div>
                </form>
            </div>
        </>
    );
}
