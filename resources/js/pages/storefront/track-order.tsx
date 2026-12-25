import { Head, useForm, usePage } from '@inertiajs/react';
import { ArrowRight, Mail, PackageSearch } from 'lucide-react';
import { type FormEvent } from 'react';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';

interface TrackOrderProps {
    prefilledCode?: string;
}

export default function TrackOrder({ prefilledCode = '' }: TrackOrderProps) {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const isEn = locale === 'en';

    const form = useForm({
        order_code: prefilledCode,
        email: '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(`/${locale}/track-order`);
    }

    return (
        <>
            <Head title={isEn ? 'Track Order' : 'Lacak Pesanan'} />
            <div className="bg-karima-base pt-10 pb-24 md:pt-16">
                <div className="mx-auto max-w-3xl px-4 lg:px-8">
                    <span className="mb-4 block text-xxs font-medium tracking-[0.3em] text-karima-accent uppercase">
                        {isEn ? 'Order Tracking' : 'Pelacakan Pesanan'}
                    </span>
                    <h1 className="mb-6 font-serif text-4xl text-karima-brand md:text-5xl">
                        {isEn ? 'Track Your Order' : 'Lacak Pesanan Anda'}
                    </h1>
                    <p className="mb-8 max-w-xl leading-relaxed font-light text-karima-ink/60">
                        {isEn
                            ? 'Ordered as a guest and lost your session? Enter your order code and the email used at checkout to open the order status again.'
                            : 'Memesan sebagai tamu dan kehilangan sesi? Masukkan kode pesanan dan email yang dipakai saat checkout untuk membuka kembali status pesanan Anda.'}
                    </p>

                    <form
                        onSubmit={submit}
                        className="rounded-lg border border-karima-base p-6 md:p-8"
                    >
                        <div className="flex items-center gap-2 text-xs font-semibold tracking-widest text-karima-accent uppercase">
                            <PackageSearch size={14} />
                            {isEn ? 'Guest Lookup' : 'Pencarian Tamu'}
                        </div>

                        <div className="mt-6 space-y-4">
                            <div>
                                <label
                                    htmlFor="order_code"
                                    className="block text-xs font-semibold tracking-wider text-karima-ink/70 uppercase"
                                >
                                    {isEn ? 'Order Code' : 'Kode Pesanan'}
                                </label>
                                <input
                                    id="order_code"
                                    name="order_code"
                                    type="text"
                                    autoComplete="off"
                                    placeholder="KRM-XXXXXX"
                                    value={form.data.order_code}
                                    onChange={(e) =>
                                        form.setData(
                                            'order_code',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    className="mt-2 w-full rounded border border-karima-base bg-white px-4 py-2.5 font-mono text-sm text-karima-ink uppercase outline-none focus:border-karima-brand"
                                />
                                {form.errors.order_code && (
                                    <p className="mt-2 text-xs text-red-600">
                                        {form.errors.order_code}
                                    </p>
                                )}
                            </div>

                            <div>
                                <label
                                    htmlFor="email"
                                    className="flex items-center gap-1.5 text-xs font-semibold tracking-wider text-karima-ink/70 uppercase"
                                >
                                    <Mail size={12} />
                                    {isEn
                                        ? 'Email on the order'
                                        : 'Email pada pesanan'}
                                </label>
                                <input
                                    id="email"
                                    name="email"
                                    type="email"
                                    autoComplete="email"
                                    value={form.data.email}
                                    onChange={(e) =>
                                        form.setData('email', e.target.value)
                                    }
                                    className="mt-2 w-full rounded border border-karima-base bg-white px-4 py-2.5 text-sm text-karima-ink outline-none focus:border-karima-brand"
                                />
                                {form.errors.email && (
                                    <p className="mt-2 text-xs text-red-600">
                                        {form.errors.email}
                                    </p>
                                )}
                            </div>
                        </div>

                        <button
                            type="submit"
                            disabled={form.processing}
                            className="mt-6 inline-flex items-center gap-2 rounded bg-karima-brand px-6 py-2.5 text-xs font-semibold tracking-widest text-[#edd3db] uppercase hover:bg-karima-accent disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {form.processing
                                ? isEn
                                    ? 'Looking up…'
                                    : 'Mencari…'
                                : isEn
                                  ? 'Open Order'
                                  : 'Buka Pesanan'}
                            <ArrowRight size={14} />
                        </button>

                        <p className="mt-6 text-xs leading-relaxed text-karima-ink/45">
                            {isEn
                                ? 'Orders placed with a registered account are available in your account order history after signing in.'
                                : 'Pesanan yang dibuat dengan akun terdaftar dapat dilihat di riwayat pesanan akun setelah masuk.'}
                        </p>
                    </form>
                </div>
            </div>
        </>
    );
}
