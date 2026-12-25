import { Head, useForm, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Clock,
    Instagram,
    Mail,
    MessageCircle,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';

interface ContactPageProps {
    contactEmail: string;
}

export default function ContactPage({ contactEmail }: ContactPageProps) {
    const { locale, siteSettings } = usePage<StorefrontSharedProps>().props;
    const isEn = locale === 'en';
    const [sent, setSent] = useState(false);

    const form = useForm({
        name: '',
        email: '',
        subject: 'General Inquiry',
        message: '',
    });

    const whatsappNumber = siteSettings.contact_whatsapp;
    const whatsappUrl = siteSettings.whatsapp_url;
    const instagramUrl =
        siteSettings.instagram_url || 'https://instagram.com/karima.syari';
    const instagramHandle = `@${instagramUrl.replace(/\/+$/, '').split('/').pop()}`;

    function submit(e: FormEvent) {
        e.preventDefault();

        if (whatsappUrl) {
            const waText = isEn
                ? `Halo Karima,\n\nI would like to ask about:\n*Name:* ${form.data.name}\n*Email:* ${form.data.email}\n*Subject:* ${form.data.subject}\n\n*Message:*\n${form.data.message}`
                : `Halo Karima,\n\nSaya ingin bertanya mengenai:\n*Nama:* ${form.data.name}\n*Email:* ${form.data.email}\n*Subjek:* ${form.data.subject}\n\n*Pesan:*\n${form.data.message}`;

            window.open(
                `${whatsappUrl}?text=${encodeURIComponent(waText)}`,
                '_blank',
                'noopener,noreferrer',
            );
        }

        form.post(`/${locale}/contact`, {
            preserveScroll: true,
            onSuccess: () => {
                setSent(true);
                form.reset();
            },
        });
    }

    return (
        <>
            <Head title={isEn ? 'Contact Us' : 'Hubungi Kami'} />
            <div className="relative bg-karima-base pt-10 pb-24 md:pt-16">
                <div className="mx-auto max-w-7xl px-4 lg:px-8">
                    <div className="grid gap-10 lg:grid-cols-2 lg:gap-20">
                        {/* Contact Info */}
                        <div>
                            <span className="mb-4 block text-xxs font-medium tracking-[0.3em] text-karima-accent uppercase">
                                {isEn ? 'Contact Us' : 'Kontak Kami'}
                            </span>
                            <h1 className="mb-6 font-serif text-5xl text-karima-brand md:text-7xl">
                                {isEn ? 'Get in Touch' : 'Hubungi Kami'}
                            </h1>

                            <p className="mb-8 max-w-md leading-relaxed font-light text-karima-ink/60">
                                {isEn
                                    ? 'We are at your disposal to answer any questions about our creations or to assist you with your order.'
                                    : 'Kami siap menjawab pertanyaan apa pun tentang koleksi kami atau untuk membantu Anda dengan pesanan Anda.'}
                            </p>

                            <div className="space-y-6">
                                <div>
                                    <h2 className="mb-4 flex items-center gap-2 text-xs tracking-widest text-karima-brand uppercase">
                                        <Mail size={14} /> Email
                                    </h2>
                                    <a
                                        href={`mailto:${contactEmail}`}
                                        className="font-serif text-xl text-karima-ink transition-colors hover:text-karima-gold"
                                    >
                                        {contactEmail}
                                    </a>
                                    <div className="mt-1 text-sm font-light text-karima-ink/40">
                                        {isEn
                                            ? 'Response within 24 hours'
                                            : 'Respons dalam 24 jam'}
                                    </div>
                                </div>

                                <div>
                                    <h2 className="mb-4 flex items-center gap-2 text-xs tracking-widest text-karima-brand uppercase">
                                        <Instagram size={14} />
                                        {isEn ? 'Social' : 'Media Sosial'}
                                    </h2>
                                    <a
                                        href={instagramUrl}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="font-serif text-xl text-karima-ink transition-colors hover:text-karima-gold"
                                    >
                                        {instagramHandle}
                                    </a>
                                </div>

                                {whatsappNumber && (
                                    <div>
                                        <h2 className="mb-4 flex items-center gap-2 text-xs tracking-widest text-karima-brand uppercase">
                                            <MessageCircle size={14} />
                                            WhatsApp
                                        </h2>
                                        <a
                                            href={
                                                whatsappUrl ??
                                                `https://wa.me/${whatsappNumber}`
                                            }
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="font-serif text-xl text-karima-ink transition-colors hover:text-karima-gold"
                                        >
                                            +{whatsappNumber}
                                        </a>
                                    </div>
                                )}

                                <div>
                                    <h2 className="mb-4 flex items-center gap-2 text-xs tracking-widest text-karima-brand uppercase">
                                        <Clock size={14} />
                                        {isEn ? 'Hours' : 'Jam Operasional'}
                                    </h2>
                                    <div className="text-lg leading-relaxed font-light whitespace-pre-line text-karima-ink/80">
                                        {siteSettings.cs_hours ||
                                            (isEn
                                                ? 'Monday - Saturday\n09:00 AM - 09:00 PM WIB'
                                                : 'Senin - Sabtu\n09:00 - 21:00 WIB')}
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Contact Form */}
                        <div className="mt-8 self-start border border-karima-brand/5 bg-white p-8 shadow-sm md:p-12 lg:mt-24">
                            {sent ? (
                                <div className="flex min-h-[25rem] animate-fade-in flex-col items-center justify-center text-center">
                                    <div className="mb-6 flex h-16 w-16 items-center justify-center rounded-full bg-karima-gold/10 text-karima-gold">
                                        <Mail size={24} />
                                    </div>
                                    <h2 className="mb-4 font-serif text-3xl text-karima-brand">
                                        {isEn
                                            ? 'Message Sent'
                                            : 'Pesan Terkirim'}
                                    </h2>
                                    <p className="max-w-xs font-light text-karima-ink/60">
                                        {isEn
                                            ? 'Thank you for reaching out. Our team will get back to you shortly along with a confirmation email.'
                                            : 'Terima kasih telah menghubungi kami. Tim kami akan segera membalas Anda bersama dengan email konfirmasi.'}
                                    </p>
                                    <button
                                        type="button"
                                        onClick={() => setSent(false)}
                                        className="mt-8 border-b border-karima-brand pb-1 text-xs tracking-widest text-karima-brand uppercase transition-colors hover:border-karima-gold hover:text-karima-gold"
                                    >
                                        {isEn
                                            ? 'Send another message'
                                            : 'Kirim pesan lain'}
                                    </button>
                                </div>
                            ) : (
                                <form
                                    onSubmit={submit}
                                    className="animate-fade-in space-y-8"
                                >
                                    <div>
                                        <label
                                            htmlFor="name"
                                            className="mb-3 block text-xs tracking-widest text-karima-ink/40 uppercase"
                                        >
                                            {isEn ? 'Your Name' : 'Nama Anda'}
                                        </label>
                                        <input
                                            type="text"
                                            id="name"
                                            name="name"
                                            required
                                            placeholder={
                                                isEn
                                                    ? 'Full Name'
                                                    : 'Nama Lengkap'
                                            }
                                            value={form.data.name}
                                            onChange={(e) =>
                                                form.setData(
                                                    'name',
                                                    e.target.value,
                                                )
                                            }
                                            className="w-full border-b border-karima-brand/20 bg-transparent py-3 font-serif text-xl text-karima-brand transition-colors placeholder:text-karima-brand/10 focus:border-karima-brand focus:outline-hidden"
                                        />
                                        {form.errors.name && (
                                            <p className="mt-2 text-xs text-karima-sale">
                                                {form.errors.name}
                                            </p>
                                        )}
                                    </div>

                                    <div>
                                        <label
                                            htmlFor="email"
                                            className="mb-3 block text-xs tracking-widest text-karima-ink/40 uppercase"
                                        >
                                            {isEn
                                                ? 'Email Address'
                                                : 'Alamat Email'}
                                        </label>
                                        <input
                                            type="email"
                                            id="email"
                                            name="email"
                                            required
                                            placeholder="email@example.com"
                                            value={form.data.email}
                                            onChange={(e) =>
                                                form.setData(
                                                    'email',
                                                    e.target.value,
                                                )
                                            }
                                            className="w-full border-b border-karima-brand/20 bg-transparent py-3 font-serif text-xl text-karima-brand transition-colors placeholder:text-karima-brand/10 focus:border-karima-brand focus:outline-hidden"
                                        />
                                        {form.errors.email && (
                                            <p className="mt-2 text-xs text-karima-sale">
                                                {form.errors.email}
                                            </p>
                                        )}
                                    </div>

                                    <div>
                                        <label
                                            htmlFor="subject"
                                            className="mb-3 block text-xs tracking-widest text-karima-ink/40 uppercase"
                                        >
                                            {isEn ? 'Subject' : 'Subjek'}
                                        </label>
                                        <select
                                            id="subject"
                                            name="subject"
                                            value={form.data.subject}
                                            onChange={(e) =>
                                                form.setData(
                                                    'subject',
                                                    e.target.value,
                                                )
                                            }
                                            className="w-full border-b border-karima-brand/20 bg-transparent py-3 font-serif text-lg text-karima-brand transition-colors focus:border-karima-brand focus:outline-hidden"
                                        >
                                            <option value="General Inquiry">
                                                {isEn
                                                    ? 'General Inquiry'
                                                    : 'Pertanyaan Umum'}
                                            </option>
                                            <option value="Order Assistance">
                                                {isEn
                                                    ? 'Order Assistance'
                                                    : 'Bantuan Pesanan'}
                                            </option>
                                            <option value="Wholesale">
                                                {isEn ? 'Wholesale' : 'Grosir'}
                                            </option>
                                            <option value="Press & Media">
                                                {isEn
                                                    ? 'Press & Media'
                                                    : 'Pers & Media'}
                                            </option>
                                        </select>
                                        {form.errors.subject && (
                                            <p className="mt-2 text-xs text-karima-sale">
                                                {form.errors.subject}
                                            </p>
                                        )}
                                    </div>

                                    <div>
                                        <label
                                            htmlFor="message"
                                            className="mb-3 block text-xs tracking-widest text-karima-ink/40 uppercase"
                                        >
                                            {isEn ? 'Message' : 'Pesan'}
                                        </label>
                                        <textarea
                                            id="message"
                                            name="message"
                                            required
                                            rows={4}
                                            placeholder={
                                                isEn
                                                    ? 'How can we help you?'
                                                    : 'Bagaimana kami bisa membantu Anda?'
                                            }
                                            value={form.data.message}
                                            onChange={(e) =>
                                                form.setData(
                                                    'message',
                                                    e.target.value,
                                                )
                                            }
                                            className="w-full resize-none border-b border-karima-brand/20 bg-transparent py-3 font-light text-karima-brand transition-colors placeholder:text-karima-brand/10 focus:border-karima-brand focus:outline-hidden"
                                        />
                                        {form.errors.message && (
                                            <p className="mt-2 text-xs text-karima-sale">
                                                {form.errors.message}
                                            </p>
                                        )}
                                    </div>

                                    <button
                                        type="submit"
                                        disabled={form.processing}
                                        className="group flex w-full items-center justify-center gap-3 bg-karima-brand px-8 py-4 text-xs tracking-[0.2em] text-[#edd3db] uppercase transition-all hover:bg-karima-brand/90 disabled:cursor-not-allowed disabled:opacity-70"
                                    >
                                        {form.processing
                                            ? isEn
                                                ? 'Sending...'
                                                : 'Mengirim...'
                                            : isEn
                                              ? 'Send Message'
                                              : 'Kirim Pesan'}
                                        {!form.processing && (
                                            <ArrowRight
                                                size={16}
                                                className="transition-transform group-hover:translate-x-1"
                                            />
                                        )}
                                    </button>
                                </form>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
