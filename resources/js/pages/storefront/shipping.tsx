import { Head, Link, usePage } from '@inertiajs/react';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';

interface ShippingCopy {
    subtitle: string;
    title: string;
    domestic: {
        title: string;
        p1: string;
        list: string[];
    };
    tracking: {
        title: string;
        p1: string;
        guestTitle: string;
        guestP1: string;
        guestSteps: string[];
        cta: string;
    };
}

const COPY: Record<'id' | 'en', ShippingCopy> = {
    id: {
        subtitle: 'Informasi',
        title: 'Pengiriman & Penyerahan',
        domestic: {
            title: 'Pengiriman Domestik',
            p1: 'Sebagian besar pesanan diproses dan dikirim dalam 1-2 hari kerja. Waktu pengiriman bervariasi sesuai dengan metode pengiriman yang Anda pilih:',
            list: [
                'Metode Pengiriman Standar (JNE Reguler): 2-5 hari kerja.',
                'Metode Pengiriman Ekspres (JNE YES): 1-2 hari kerja.',
            ],
        },
        tracking: {
            title: 'Pelacakan Pesanan',
            p1: "Anda dapat memantau status pengiriman pesanan secara mandiri melalui menu 'Riwayat Pesanan' di akun Anda. Detail pelacakan dan nomor resi akan tersedia secara otomatis segera setelah pesanan Anda diserahkan ke kurir dan status berubah menjadi 'Dikirim'.",
            guestTitle: 'Pelacakan Pesanan Tamu (Tanpa Akun)',
            guestP1:
                'Checkout sebagai tamu tidak memerlukan akun. Jika sesi browser Anda sudah berakhir, pesanan tetap dapat dibuka kembali menggunakan dua data berikut:',
            guestSteps: [
                'Kode pesanan (format KRM-XXXXXX) yang muncul di halaman konfirmasi dan email konfirmasi pesanan.',
                'Email yang Anda isi saat checkout.',
            ],
            cta: 'Lacak Pesanan Anda',
        },
    },
    en: {
        subtitle: 'Information',
        title: 'Shipping & Delivery',
        domestic: {
            title: 'Domestic Shipping',
            p1: 'Most orders are processed and shipped within 1-2 business days. Delivery times vary according to your selected shipping method:',
            list: [
                'Standard Shipping (JNE Regular): 2-5 business days.',
                'Express Shipping (JNE YES): 1-2 business days.',
            ],
        },
        tracking: {
            title: 'Order Tracking',
            p1: "You can independently monitor your order's delivery status through the 'Purchase History' menu in your account. Tracking details and receipt numbers will be automatically available once your order has been handed over to the courier and the status is updated to 'Shipped'.",
            guestTitle: 'Guest Order Tracking (No Account Needed)',
            guestP1:
                'Guest checkout does not require an account. If your browser session has ended, you can still reopen the order with these two details:',
            guestSteps: [
                'The order code (format KRM-XXXXXX) shown on the confirmation page and in the order confirmation email.',
                'The email address you entered at checkout.',
            ],
            cta: 'Track Your Order',
        },
    },
};

export default function ShippingPage() {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const copy = COPY[locale === 'en' ? 'en' : 'id'];

    return (
        <>
            <Head title={copy.title} />

            <div className="relative min-h-screen bg-karima-base pt-10 pb-24 md:pt-16">
                <div className="mx-auto max-w-7xl px-4 lg:px-8">
                    <div className="mx-auto max-w-3xl">
                        <div className="mb-16 text-center">
                            <span className="mb-4 block text-xxs font-medium tracking-[0.3em] text-karima-accent uppercase">
                                {copy.subtitle}
                            </span>
                            <h1 className="mb-6 font-serif text-4xl text-karima-brand md:text-5xl">
                                {copy.title}
                            </h1>
                        </div>

                        <div className="space-y-12 leading-relaxed font-light text-karima-ink/70">
                            <section className="space-y-4">
                                <h2 className="font-serif text-xl text-karima-brand md:text-2xl">
                                    {copy.domestic.title}
                                </h2>
                                <p>{copy.domestic.p1}</p>
                                <ul className="list-disc space-y-2 pl-6 marker:text-karima-gold">
                                    {copy.domestic.list.map((item) => (
                                        <li key={item}>{item}</li>
                                    ))}
                                </ul>
                            </section>

                            <div className="h-[1px] w-full bg-karima-brand/10" />

                            <section className="space-y-4">
                                <h2 className="font-serif text-xl text-karima-brand md:text-2xl">
                                    {copy.tracking.title}
                                </h2>
                                <p>{copy.tracking.p1}</p>
                            </section>

                            <div className="h-[1px] w-full bg-karima-brand/10" />

                            <section className="space-y-4">
                                <h2 className="font-serif text-xl text-karima-brand md:text-2xl">
                                    {copy.tracking.guestTitle}
                                </h2>
                                <p>{copy.tracking.guestP1}</p>
                                <ul className="list-disc space-y-2 pl-6 marker:text-karima-gold">
                                    {copy.tracking.guestSteps.map((item) => (
                                        <li key={item}>{item}</li>
                                    ))}
                                </ul>
                                <p>
                                    <Link
                                        href={`/${locale}/track-order`}
                                        className="border-b border-karima-brand/20 pb-1 font-serif text-lg text-karima-brand transition-all hover:border-karima-brand hover:text-karima-gold"
                                    >
                                        {copy.tracking.cta}
                                    </Link>
                                </p>
                            </section>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
