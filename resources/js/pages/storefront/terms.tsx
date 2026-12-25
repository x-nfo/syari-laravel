import { Head, usePage } from '@inertiajs/react';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';

interface TermsSection {
    title: string;
    paragraphs: string[];
    list?: string[];
}

interface TermsCopy {
    subtitle: string;
    title: string;
    lastUpdated: string;
    intro: string;
    sections: TermsSection[];
}

const COPY: Record<'id' | 'en', TermsCopy> = {
    id: {
        subtitle: 'Legal',
        title: 'Syarat dan Ketentuan',
        lastUpdated: 'Terakhir diperbarui: Maret 2026',
        intro: 'Selamat datang di Karima. Dengan mengakses dan menggunakan situs web ini, Anda dianggap telah membaca, memahami, dan menyetujui untuk terikat oleh syarat dan ketentuan ini. Jika Anda tidak menyetujui bagian mana pun dari ketentuan ini, mohon untuk tidak melanjutkan penggunaan situs web kami.',
        sections: [
            {
                title: '1. Hak Kekayaan Intelektual',
                paragraphs: [
                    'Seluruh konten yang tersedia di situs web ini, termasuk namun tidak terbatas pada desain pakaian, nama merek, logo, teks, grafik, foto produk, dan gambar adalah milik eksklusif Karima atau pemberi lisensinya dan dilindungi oleh undang-undang hak cipta dan kekayaan intelektual Indonesia. Penggunaan materi tanpa izin tertulis dari kami sangat dilarang.',
                ],
            },
            {
                title: '2. Ketentuan Penggunaan',
                paragraphs: [
                    'Anda setuju untuk menggunakan situs web ini hanya untuk tujuan yang sah dan tidak melanggar hak orang lain. Anda dilarang untuk:',
                ],
                list: [
                    'Mereproduksi, menduplikasi, atau menyalin materi dari situs web ini untuk tujuan komersial;',
                    'Menggunakan situs web dengan cara yang dapat merusak, melumpuhkan, atau mengganggu akses pengguna lain;',
                    'Melakukan pengambilan data (data mining) atau aktivitas serupa terhadap situs web ini;',
                    'Memberikan informasi palsu saat melakukan pemesanan atau pendaftaran akun.',
                ],
            },
            {
                title: '3. Produk dan Pesanan',
                paragraphs: [
                    'Kami berupaya menampilkan warna dan detail produk seakurat mungkin. Namun, karena perbedaan pada tampilan layar perangkat Anda, kami tidak dapat menjamin bahwa tampilan warna akan sepenuhnya akurat. Kami berhak untuk membatasi kuantitas produk yang kami tawarkan atau menolak pesanan apa pun berdasarkan kebijakan kami.',
                ],
            },
            {
                title: '4. Harga dan Pembayaran',
                paragraphs: [
                    'Seluruh harga yang tercantum di situs web ini adalah dalam Rupiah (IDR). Harga dapat berubah sewaktu-waktu tanpa pemberitahuan terlebih dahulu. Pembayaran harus dilakukan secara penuh melalui metode pembayaran yang tersedia sebelum pesanan diproses dan dikirim.',
                ],
            },
            {
                title: '5. Pengiriman dan Pengembalian',
                paragraphs: [
                    'Pesanan akan dikirim sesuai dengan Kebijakan Pengiriman kami. Harap diperhatikan bahwa Karima tidak menerima pengembalian atau penukaran produk yang telah dibeli (Semua penjualan bersifat final), kecuali jika produk yang diterima dalam keadaan rusak atau tidak sesuai dengan pesanan akibat kesalahan kami.',
                ],
            },
            {
                title: '6. Hukum yang Mengatur & Yurisdiksi',
                paragraphs: [
                    'Syarat dan ketentuan ini diatur oleh dan ditafsirkan sesuai dengan hukum Republik Indonesia. Setiap perselisihan yang timbul terkait dengan ketentuan ini atau penggunaan situs web ini akan diselesaikan secara eksklusif melalui yurisdiksi Pengadilan Negeri di wilayah Indonesia.',
                ],
            },
        ],
    },
    en: {
        subtitle: 'Legal',
        title: 'Terms of Service',
        lastUpdated: 'Last updated: March 2026',
        intro: 'Welcome to Karima. By accessing and using this website, you are deemed to have read, understood, and agreed to be bound by these terms and conditions. If you do not agree with any part of these terms, please do not continue using our website.',
        sections: [
            {
                title: '1. Intellectual Property Rights',
                paragraphs: [
                    'All content available on this website, including but not limited to clothing designs, brand names, logos, text, graphics, product photos, and images, is the exclusive property of Karima or its licensors and is protected by Indonesian copyright and intellectual property laws. Unauthorized use of these materials is strictly prohibited.',
                ],
            },
            {
                title: '2. Terms of Use',
                paragraphs: [
                    'You agree to use this website only for lawful purposes and in a way that does not infringe on the rights of others. You are prohibited from:',
                ],
                list: [
                    'Reproducing, duplicating, or copying material from this website for commercial purposes;',
                    "Using the website in any way that may damage, disable, or interfere with other users' access;",
                    'Engaging in data mining or similar activities on this website;',
                    'Providing false information when placing an order or registering an account.',
                ],
            },
            {
                title: '3. Products and Orders',
                paragraphs: [
                    "We strive to display product colors and details as accurately as possible. However, due to differences in your device's screen display, we cannot guarantee that the color display will be completely accurate. We reserve the right to limit product quantities or refuse any order at our discretion.",
                ],
            },
            {
                title: '4. Pricing and Payment',
                paragraphs: [
                    'All prices listed on this website are in Indonesian Rupiah (IDR). Prices are subject to change at any time without prior notice. Payment must be made in full through the available payment methods before the order is processed and shipped.',
                ],
            },
            {
                title: '5. Shipping and Returns',
                paragraphs: [
                    'Orders will be shipped in accordance with our Shipping Policy. Please note that Karima does not accept returns or exchanges for purchased products (All sales are final), unless the product received is damaged or incorrect due to our error.',
                ],
            },
            {
                title: '6. Governing Law & Jurisdiction',
                paragraphs: [
                    'These terms and conditions are governed by and construed in accordance with the laws of the Republic of Indonesia. Any disputes arising in connection with these terms or the use of this website shall be resolved exclusively through the jurisdiction of the District Courts within Indonesia.',
                ],
            },
        ],
    },
};

export default function TermsPage() {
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
                            <p className="text-sm font-light tracking-widest text-karima-ink/60 uppercase">
                                {copy.lastUpdated}
                            </p>
                        </div>

                        <div className="space-y-10 leading-relaxed font-light text-karima-ink/70">
                            <p>{copy.intro}</p>

                            {copy.sections.map((section) => (
                                <section
                                    key={section.title}
                                    className="space-y-4"
                                >
                                    <h2 className="font-serif text-xl text-karima-brand">
                                        {section.title}
                                    </h2>
                                    {section.paragraphs.map((paragraph) => (
                                        <p key={paragraph}>{paragraph}</p>
                                    ))}
                                    {section.list !== undefined && (
                                        <ul className="list-disc space-y-2 pl-6">
                                            {section.list.map((item) => (
                                                <li key={item}>{item}</li>
                                            ))}
                                        </ul>
                                    )}
                                </section>
                            ))}
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
