import { Head, Link, usePage } from '@inertiajs/react';
import { CheckCircle2, FileText, MapPin, Package, Wallet } from 'lucide-react';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';

interface HowToBuyStep {
    label: string;
    short: string;
    detail: string;
    whatsappConfirm?: string;
}

const STEPS: Record<'id' | 'en', HowToBuyStep[]> = {
    id: [
        {
            label: 'PRODUK',
            short: 'Pilih produk & varian',
            detail: 'Jelajahi koleksi kami dan pilih produk yang Anda sukai. Di halaman produk, pastikan Anda memilih warna dan ukuran yang diinginkan. Anda dapat mengeklik \u2018Size Guide\u2019 untuk meninjau panduan ukuran yang detail.',
        },
        {
            label: 'DATA DIRI',
            short: 'Isi detail pengiriman',
            detail: 'Lengkapi detail kontak dan alamat pengiriman Anda secara lengkap untuk memastikan pengiriman yang akurat. Jika Anda pelanggan terdaftar, silakan masuk ke akun Anda.',
        },
        {
            label: 'PENGIRIMAN',
            short: 'Pilih metode pengiriman',
            detail: 'Pilih metode pengiriman yang tersedia untuk wilayah Anda. Kami menyediakan layanan pengiriman domestik. Biaya pengiriman akan dihitung otomatis berdasarkan lokasi Anda.',
        },
        {
            label: 'PEMBAYARAN',
            short: 'Transfer Bank BSI',
            detail: 'Saat ini kami hanya menerima pembayaran manual melalui Transfer Bank BSI. Silakan lakukan transfer ke nomor rekening yang tertera pada saat checkout. Simpan bukti transfer Anda untuk proses verifikasi.',
        },
        {
            label: 'KONFIRMASI',
            short: 'Kirim bukti transfer',
            detail: 'Unggah bukti transfer Anda langsung di halaman konfirmasi pesanan setelah melakukan pembayaran. Untuk konfirmasi yang lebih cepat, Anda juga dapat mengirimkan bukti tersebut ke WhatsApp Admin kami.',
            whatsappConfirm: 'Kirim Konfirmasi ke WhatsApp Admin',
        },
    ],
    en: [
        {
            label: 'PRODUCT',
            short: 'Select product & variant',
            detail: "Browse our collections and select your desired item. On the product page, ensure you select your preferred color and size. You can click on the 'Size Guide' to view our detailed measurement chart.",
        },
        {
            label: 'DETAILS',
            short: 'Fill shipping info',
            detail: 'Completely fill in your contact details and shipping address to ensure accurate delivery. If you are a registered customer, please sign in to your account.',
        },
        {
            label: 'SHIPPING',
            short: 'Choose delivery method',
            detail: 'Select the available shipping method for your region. We provide domestic shipping services. Shipping costs will be calculated automatically based on your location.',
        },
        {
            label: 'PAYMENT',
            short: 'BSI Bank Transfer',
            detail: 'We currently only accept manual payments via BSI Bank Transfer. Please transfer to the account number provided during checkout. Keep your transfer receipt for verification.',
        },
        {
            label: 'CONFIRMATION',
            short: 'Send payment proof',
            detail: 'Upload your payment proof directly on the order confirmation page after making the payment. For faster confirmation, you can also send the receipt to our WhatsApp Admin.',
            whatsappConfirm: 'Send Confirmation to WhatsApp Admin',
        },
    ],
};

const COPY = {
    id: {
        subtitle: 'Panduan',
        title: 'Cara Membeli',
        stillHaveQuestions: 'Masih punya pertanyaan?',
        contactDescription:
            'Kami siap menjawab pertanyaan apa pun tentang koleksi kami atau untuk membantu Anda dengan pesanan Anda.',
        getInTouch: 'Hubungi Kami',
    },
    en: {
        subtitle: 'Guide',
        title: 'How to Buy',
        stillHaveQuestions: 'Still have questions?',
        contactDescription:
            'We are at your disposal to answer any questions about our creations or to assist you with your order.',
        getInTouch: 'Get in Touch',
    },
};

const ICONS = [Package, FileText, MapPin, Wallet, CheckCircle2];

export default function HowToBuyPage() {
    const { locale, siteSettings } = usePage<StorefrontSharedProps>().props;
    const isEn = locale === 'en';
    const copy = COPY[isEn ? 'en' : 'id'];
    const steps = STEPS[isEn ? 'en' : 'id'];
    const whatsappUrl = siteSettings.whatsapp_url;

    return (
        <>
            <Head title={copy.title} />

            <div className="relative min-h-screen bg-karima-base pt-3 pb-24 font-sans md:pt-14">
                <div className="container mx-auto max-w-7xl px-6">
                    <div className="mb-16 text-center md:mb-24">
                        <span className="mb-4 block text-xxs font-medium tracking-[0.3em] text-karima-accent uppercase">
                            {copy.subtitle}
                        </span>
                        <h1 className="mb-6 font-serif text-4xl text-karima-brand md:text-5xl">
                            {copy.title}
                        </h1>
                    </div>

                    {/* Visual Timeline Section */}
                    <div className="relative mb-24 overflow-hidden border border-stone-100 bg-stone-50/50 p-8 md:p-16">
                        {/* Horizontal Line (Desktop) */}
                        <div className="absolute top-41 right-[10%] left-[10%] hidden h-0.5 bg-stone-200 md:block"></div>

                        <div className="relative z-10 grid grid-cols-1 gap-12 md:grid-cols-5 md:gap-4">
                            {steps.map((step, index) => {
                                const Icon = ICONS[index];

                                return (
                                    <div
                                        key={step.label}
                                        className="group flex flex-col items-center text-center"
                                    >
                                        {/* Icon */}
                                        <div className="mb-8 text-karima-brand/40 transition-colors duration-500 group-hover:text-karima-brand">
                                            <Icon size={40} strokeWidth={1} />
                                        </div>

                                        {/* Number & Line (Mobile handles this differently) */}
                                        <div className="relative mb-6 flex items-center justify-center">
                                            <div className="z-10 flex h-8 w-8 items-center justify-center rounded-full bg-stone-800 text-xs font-bold text-[#edd3db]">
                                                {index + 1}
                                            </div>
                                            {/* Vertical line for mobile */}
                                            {index !== steps.length - 1 && (
                                                <div className="absolute top-8 left-1/2 h-12 w-px -translate-x-1/2 bg-stone-200 md:hidden"></div>
                                            )}
                                        </div>

                                        {/* Label Box */}
                                        <div className="mb-4 min-w-30 bg-stone-900 px-4 py-1.5 text-[#edd3db]">
                                            <span className="text-xxs font-bold tracking-[0.2em] uppercase">
                                                {step.label}
                                            </span>
                                        </div>

                                        {/* Short Description */}
                                        <p className="max-w-35 px-2 text-[11px] leading-relaxed font-medium tracking-wider text-karima-ink/70 uppercase">
                                            {step.short}
                                        </p>
                                    </div>
                                );
                            })}
                        </div>
                    </div>

                    {/* Detailed Step Section */}
                    <div className="mx-auto max-w-3xl space-y-16">
                        <div className="mx-auto mb-16 h-1 w-20 bg-karima-brand/10"></div>

                        {steps.map((step, index) => (
                            <div
                                key={step.label}
                                className="group relative pl-12 md:pl-0"
                            >
                                <div className="items-start gap-12 md:flex">
                                    <div className="hidden shrink-0 pt-1 md:block">
                                        <span className="font-serif text-4xl text-karima-brand/10 transition-colors group-hover:text-karima-brand/20">
                                            0{index + 1}
                                        </span>
                                    </div>
                                    <div className="flex-1">
                                        <h3 className="mb-4 flex items-center gap-4 font-serif text-2xl text-karima-brand">
                                            <span className="flex h-8 w-8 items-center justify-center rounded-full border border-karima-brand/20 font-sans text-xs md:hidden">
                                                {index + 1}
                                            </span>
                                            {step.label}
                                        </h3>
                                        <div className="text-base leading-relaxed font-light text-karima-ink/70">
                                            <p>{step.detail}</p>
                                            {index === 4 &&
                                                step.whatsappConfirm &&
                                                whatsappUrl && (
                                                    <a
                                                        href={whatsappUrl}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="mt-4 inline-flex items-center gap-2 border-b border-karima-gold/30 pb-0.5 font-medium text-karima-gold transition-colors hover:text-karima-brand"
                                                    >
                                                        {step.whatsappConfirm}
                                                    </a>
                                                )}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>

                    {/* FAQ Button Section */}
                    <div className="mt-32 border-t border-stone-100 pt-20 text-center">
                        <h3 className="mb-4 font-serif text-2xl text-karima-brand">
                            {copy.stillHaveQuestions}
                        </h3>
                        <p className="mx-auto mb-8 max-w-md text-sm font-light text-karima-ink/60">
                            {copy.contactDescription}
                        </p>
                        <Link
                            href={`/${locale}/contact`}
                            className="inline-block bg-karima-brand px-10 py-4 text-xxs font-medium tracking-[0.2em] text-[#edd3db] uppercase transition-colors hover:bg-karima-gold"
                        >
                            {copy.getInTouch}
                        </Link>
                    </div>
                </div>
            </div>
        </>
    );
}
