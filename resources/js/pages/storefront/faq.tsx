import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';

interface FaqItem {
    question: string;
    answer: string;
}

const FAQS: Record<'id' | 'en', FaqItem[]> = {
    id: [
        {
            question: 'Metode pembayaran apa saja yang tersedia?',
            answer: 'Saat ini kami hanya menerima pembayaran manual melalui Transfer Bank ke Bank BSI. Detail nomor rekening akan ditampilkan pada saat Anda melakukan checkout.',
        },
        {
            question: 'Bagaimana cara mengonfirmasi pembayaran saya?',
            answer: 'Anda dapat mengunggah bukti transfer langsung di halaman konfirmasi pesanan (Order Confirmation) setelah Anda menyelesaikan transaksi. Untuk proses yang lebih cepat, Anda juga dapat mengirimkan screenshot bukti transfer beserta nomor pesanan langsung ke WhatsApp Admin kami.',
        },
        {
            question: 'Bagaimana cara menemukan ukuran yang tepat?',
            answer: 'Kami merekomendasikan untuk melihat Panduan Ukuran kami yang tersedia di setiap halaman produk. Abaya kami dirancang dengan potongan syar\u2019i (longgar), jadi jika Anda lebih suka tampilan yang lebih pas, Anda mungkin mempertimbangkan untuk memilih ukuran yang lebih kecil. Untuk pengukuran spesifik, silakan hubungi atelier kami.',
        },
        {
            question: 'Apakah Anda melayani pengiriman internasional?',
            answer: 'Saat ini kami hanya melayani pengiriman ke dalam wilayah Indonesia. Pengiriman internasional belum tersedia untuk sementara waktu.',
        },
        {
            question: 'Apa kebijakan pengembalian Anda?',
            answer: 'Kami mohon maaf, namun kami tidak menerima pengembalian atau penukaran produk yang telah dibeli. Semua penjualan bersifat final.',
        },
        {
            question: 'Dapatkah saya membatalkan atau mengubah pesanan saya?',
            answer: 'Kami memproses pesanan dengan cepat untuk memastikan pengiriman yang pesat. Jika Anda perlu melakukan perubahan, silakan hubungi kami dalam waktu 1 jam setelah melakukan pemesanan. Setelah jendela waktu ini, kami mungkin tidak dapat mengubah pengiriman.',
        },
        {
            question: 'Di mana produk Anda dibuat?',
            answer: 'Semua koleksi KARIMA dibuat secara etis di atelier kami di Jakarta. Kami bekerja dengan pengrajin terampil dan menggunakan bahan berkualitas tinggi terutama dari Indonesia dan Turki.',
        },
        {
            question: 'Bagaimana cara merawat abaya sutra saya?',
            answer: 'Kami merekomendasikan cuci kering (dry clean) atau cuci tangan yang lembut dengan air dingin untuk semua koleksi sutra kami. Hindari memeras atau memutar kain. Setrika dengan suhu rendah atau gunakan setrika uap untuk menghilangkan kusut.',
        },
    ],
    en: [
        {
            question: 'What payment methods do you accept?',
            answer: 'We currently only accept manual bank transfers to BSI Bank. Account details will be provided upon checkout.',
        },
        {
            question: 'How do I confirm my payment?',
            answer: 'You can upload your transfer receipt directly on the order confirmation page after you complete the transaction. For faster processing, you may also send a screenshot of the receipt along with your order number directly to our WhatsApp Admin.',
        },
        {
            question: 'How do I find the right size?',
            answer: 'We recommend referring to our Size Guide available on each product page. Our abayas are designed with a modest fit, so if you prefer a more tailored look, you might consider sizing down. For specific measurements, please contact our atelier.',
        },
        {
            question: 'Do you ship internationally?',
            answer: 'We currently only ship within Indonesia. International shipping is not available at this time.',
        },
        {
            question: 'What is your return policy?',
            answer: 'We apologize, but we do not accept returns or exchanges for purchased products. All sales are final.',
        },
        {
            question: 'Can I cancel or modify my order?',
            answer: 'We process orders quickly to ensure fast delivery. If you need to make changes, please contact us within 1 hour of placing your order. After this window, we may not be able to modify the shipment.',
        },
        {
            question: 'Where are your products made?',
            answer: 'All KARIMA pieces are ethically crafted in our Jakarta atelier. We work with skilled artisans and source high-quality fabrics primarily from Indonesia and Turkey.',
        },
        {
            question: 'How do I care for my silk abaya?',
            answer: 'We recommend dry cleaning or gentle hand wash in cold water for all our silk pieces. Avoid wringing or twisting the fabric. Iron on low heat or steam to remove creases.',
        },
    ],
};

const COPY = {
    id: {
        subtitle: 'Bantuan',
        title: 'Pertanyaan yang Sering Diajukan',
        description:
            'Jawaban atas pertanyaan umum tentang produk kami, pengiriman, dan instruksi perawatan.',
        searchPlaceholder: 'Cari jawaban...',
        noResults: 'Hasil tidak ditemukan.',
        stillHaveQuestions: 'Masih punya pertanyaan?',
        getInTouch: 'Hubungi Kami',
    },
    en: {
        subtitle: 'Support',
        title: 'Frequently Asked Questions',
        description:
            'Answers to common questions about our products, shipping, and care instructions.',
        searchPlaceholder: 'Search for answers...',
        noResults: 'No results found.',
        stillHaveQuestions: 'Still have questions?',
        getInTouch: 'Get in Touch',
    },
};

export default function FaqPage() {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const isEn = locale === 'en';
    const copy = COPY[isEn ? 'en' : 'id'];
    const faqs = FAQS[isEn ? 'en' : 'id'];

    const [openIndex, setOpenIndex] = useState<number | null>(0);
    const [searchTerm, setSearchTerm] = useState('');

    const filteredFaqs = faqs.filter(
        (faq) =>
            faq.question.toLowerCase().includes(searchTerm.toLowerCase()) ||
            faq.answer.toLowerCase().includes(searchTerm.toLowerCase()),
    );

    return (
        <>
            <Head title={copy.title} />
            <div className="relative bg-karima-base pt-10 pb-24 md:pt-16">
                <div className="mx-auto max-w-7xl px-4 lg:px-8">
                    <div className="mx-auto max-w-3xl">
                        <div className="mb-16 text-center">
                            <span className="mb-4 block text-xxs font-medium tracking-[0.3em] text-karima-accent uppercase">
                                {copy.subtitle}
                            </span>
                            <h1 className="mb-6 font-serif text-4xl text-karima-brand md:text-5xl">
                                {copy.title}
                            </h1>
                            <p className="mx-auto max-w-lg leading-relaxed font-light text-karima-ink/60">
                                {copy.description}
                            </p>
                        </div>

                        <div>
                            <div className="relative mx-auto mb-12 max-w-lg">
                                <input
                                    type="text"
                                    value={searchTerm}
                                    onChange={(e) =>
                                        setSearchTerm(e.target.value)
                                    }
                                    placeholder={copy.searchPlaceholder}
                                    aria-label={copy.searchPlaceholder}
                                    className="w-full border-b border-karima-brand/20 bg-transparent py-3 text-center font-serif text-xl text-karima-brand transition-colors placeholder:text-karima-brand/30 focus:border-karima-brand focus:outline-hidden"
                                />
                            </div>

                            <div className="space-y-4">
                                {filteredFaqs.map((faq, idx) => {
                                    const isOpen = openIndex === idx;
                                    const panelId = `faq-panel-${idx}`;

                                    return (
                                        <div
                                            key={faq.question}
                                            className="border-b border-karima-brand/10 transition-colors hover:border-karima-brand/30"
                                        >
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setOpenIndex(
                                                        isOpen ? null : idx,
                                                    )
                                                }
                                                aria-expanded={isOpen}
                                                aria-controls={panelId}
                                                className="group flex w-full items-center justify-between py-6 text-left"
                                            >
                                                <span
                                                    className={`font-serif text-lg text-karima-brand transition-colors ${
                                                        isOpen
                                                            ? 'opacity-100'
                                                            : 'opacity-70 group-hover:opacity-100'
                                                    }`}
                                                >
                                                    {faq.question}
                                                </span>
                                                <div
                                                    className={`ml-4 text-karima-ink/40 transition-transform duration-500 ${
                                                        isOpen
                                                            ? 'rotate-180'
                                                            : 'rotate-0'
                                                    }`}
                                                >
                                                    <ChevronDown
                                                        size={20}
                                                        strokeWidth={1}
                                                    />
                                                </div>
                                            </button>

                                            <div
                                                id={panelId}
                                                className={`overflow-hidden transition-all duration-500 ease-in-out ${
                                                    isOpen
                                                        ? 'mb-8 max-h-96 opacity-100'
                                                        : 'max-h-0 opacity-0'
                                                }`}
                                            >
                                                <p className="pr-8 text-sm leading-loose font-light text-karima-ink/70">
                                                    {faq.answer}
                                                </p>
                                            </div>
                                        </div>
                                    );
                                })}

                                {filteredFaqs.length === 0 && (
                                    <div className="py-12 text-center opacity-50">
                                        <p className="font-serif text-lg text-karima-brand">
                                            {copy.noResults}
                                        </p>
                                    </div>
                                )}
                            </div>

                            <div className="mt-24 text-center">
                                <p className="mb-4 text-xs tracking-widest text-karima-ink/50 uppercase">
                                    {copy.stillHaveQuestions}
                                </p>
                                <Link
                                    href={`/${locale}/contact`}
                                    className="border-b border-karima-brand/20 pb-1 font-serif text-xl text-karima-brand transition-all hover:border-karima-brand hover:text-karima-gold"
                                >
                                    {copy.getInTouch}
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
