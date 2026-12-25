import { Head, usePage } from '@inertiajs/react';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';

interface PrivacySection {
    title: string;
    paragraphs: string[];
    list?: string[];
    closingParagraph?: string;
}

interface PrivacyCopy {
    subtitle: string;
    title: string;
    lastUpdated: string;
    intro: string;
    sections: PrivacySection[];
    contactTitle: string;
    contactBody: string;
    contactEmail: string;
}

const COPY: Record<'id' | 'en', PrivacyCopy> = {
    id: {
        subtitle: 'Legal',
        title: 'Kebijakan Privasi',
        lastUpdated: 'Terakhir diperbarui: Oktober 2025',
        intro: 'Privasi Anda penting bagi kami. Kebijakan Karima adalah menghormati privasi Anda terkait informasi apa pun yang mungkin kami kumpulkan dari Anda di situs web kami, karimasyari.com, dan situs lain yang kami miliki dan operasikan.',
        sections: [
            {
                title: '1. Informasi yang Kami Kumpulkan',
                paragraphs: [
                    'Kami mungkin meminta informasi pribadi, seperti:',
                ],
                list: [
                    'Nama',
                    'Email',
                    'Nomor telepon',
                    'Informasi pembayaran',
                ],
                closingParagraph:
                    'Informasi ini dikumpulkan hanya jika Anda memberikannya secara sukarela kepada kami, seperti saat Anda melakukan pembelian, mendaftar buletin kami, atau menghubungi layanan pelanggan kami.',
            },
            {
                title: '2. Cara Kami Menggunakan Informasi Anda',
                paragraphs: [
                    'Kami menggunakan informasi yang kami kumpulkan dengan berbagai cara, termasuk untuk:',
                ],
                list: [
                    'Memproses dan memenuhi pesanan Anda',
                    'Berkomunikasi dengan Anda mengenai pertanyaan atau pembaruan',
                    'Meningkatkan, mempersonalisasi, dan memperluas situs web kami',
                    'Memahami dan menganalisis cara Anda menggunakan situs web kami',
                    'Mengirimkan email tentang produk baru, penawaran khusus, dan informasi lainnya',
                ],
            },
            {
                title: '3. Keamanan',
                paragraphs: [
                    'Kami menghargai kepercayaan Anda dalam memberikan Informasi Pribadi Anda kepada kami, sehingga kami berupaya menggunakan cara yang dapat diterima secara komersial untuk melindunginya. Namun ingat bahwa tidak ada metode transmisi melalui internet, atau metode penyimpanan elektronik yang 100% aman dan andal, dan kami tidak dapat menjamin keamanan mutlaknya.',
                ],
            },
            {
                title: '4. Layanan Pihak Ketiga',
                paragraphs: [
                    'Kami mungkin mempekerjakan perusahaan dan individu pihak ketiga karena alasan berikut:',
                ],
                list: [
                    'Untuk memfasilitasi Layanan kami;',
                    'Untuk menyediakan Layanan atas nama kami;',
                    'Untuk melakukan layanan terkait Layanan; atau',
                    'Untuk membantu kami dalam menganalisis bagaimana Layanan kami digunakan.',
                ],
            },
            {
                title: '5. Perubahan pada Kebijakan Privasi Ini',
                paragraphs: [
                    'Kami dapat memperbarui Kebijakan Privasi kami dari waktu ke waktu. Oleh karena itu, kami menyarankan Anda untuk meninjau halaman ini secara berkala untuk setiap perubahan. Kami akan memberi tahu Anda tentang setiap perubahan dengan memposting Kebijakan Privasi baru di halaman ini. Perubahan ini segera berlaku setelah diposting di halaman ini.',
                ],
            },
        ],
        contactTitle: '6. Hubungi Kami',
        contactBody:
            'Jika Anda memiliki pertanyaan atau saran tentang Kebijakan Privasi kami, jangan ragu untuk menghubungi kami di',
        contactEmail: 'info@karimasyari.com',
    },
    en: {
        subtitle: 'Legal',
        title: 'Privacy Policy',
        lastUpdated: 'Last updated: October 2025',
        intro: "Your privacy is important to us. It is Karima's policy to respect your privacy regarding any information we may collect from you across our website, karimasyari.com, and other sites we own and operate.",
        sections: [
            {
                title: '1. Information We Collect',
                paragraphs: [
                    'We may ask for personal information, such as your:',
                ],
                list: ['Name', 'Email', 'Phone number', 'Payment information'],
                closingParagraph:
                    'This information is collected only when you voluntarily provide it to us, such as when you make a purchase, sign up for our newsletter, or contact our customer support.',
            },
            {
                title: '2. How We Use Your Information',
                paragraphs: [
                    'We use the information we collect in various ways, including to:',
                ],
                list: [
                    'Process and fulfill your orders',
                    'Communicate with you regarding inquiries or updates',
                    'Improve, personalize, and expand our website',
                    'Understand and analyze how you use our website',
                    'Send you emails about new products, special offers, and other information',
                ],
            },
            {
                title: '3. Security',
                paragraphs: [
                    'We value your trust in providing us your Personal Information, thus we are striving to use commercially acceptable means of protecting it. But remember that no method of transmission over the internet, or method of electronic storage is 100% secure and reliable, and we cannot guarantee its absolute security.',
                ],
            },
            {
                title: '4. Third-Party Services',
                paragraphs: [
                    'We may employ third-party companies and individuals due to the following reasons:',
                ],
                list: [
                    'To facilitate our Service;',
                    'To provide the Service on our behalf;',
                    'To perform Service-related services; or',
                    'To assist us in analyzing how our Service is used.',
                ],
            },
            {
                title: '5. Changes to This Privacy Policy',
                paragraphs: [
                    'We may update our Privacy Policy from time to time. Thus, we advise you to review this page periodically for any changes. We will notify you of any changes by posting the new Privacy Policy on this page. These changes are effective immediately, after they are posted on this page.',
                ],
            },
        ],
        contactTitle: '6. Contact Us',
        contactBody:
            'If you have any questions or suggestions about our Privacy Policy, do not hesitate to contact us at',
        contactEmail: 'info@karimasyari.com',
    },
};

export default function PrivacyPage() {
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
                                    {section.closingParagraph !== undefined && (
                                        <p>{section.closingParagraph}</p>
                                    )}
                                </section>
                            ))}

                            <section className="space-y-4">
                                <h2 className="font-serif text-xl text-karima-brand">
                                    {copy.contactTitle}
                                </h2>
                                <p>
                                    {copy.contactBody}{' '}
                                    <a
                                        href={`mailto:${copy.contactEmail}`}
                                        className="text-karima-brand underline underline-offset-4"
                                    >
                                        {copy.contactEmail}
                                    </a>
                                    .
                                </p>
                            </section>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
