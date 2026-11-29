import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';

export default function ContactPage() {
    const { locale, siteSettings } = usePage<StorefrontSharedProps>().props;
    const form = useForm({ name: '', email: '', subject: '', message: '' });

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(`/${locale}/contact`, { onSuccess: () => form.reset() });
    }

    return (
        <>
            <Head title={locale === 'en' ? 'Contact Us' : 'Hubungi Kami'} />
            <div className="mx-auto max-w-2xl px-4 py-12 lg:px-8">
                <h1 className="font-serif text-3xl text-karima-brand">
                    {locale === 'en'
                        ? `Contact ${siteSettings.store_name}`
                        : `Hubungi ${siteSettings.store_name}`}
                </h1>
                {(siteSettings.whatsapp_url ||
                    siteSettings.cs_hours ||
                    siteSettings.store_address) && (
                    <div className="mt-4 rounded-lg border border-karima-base bg-karima-base/30 p-4 text-sm text-karima-ink/80">
                        {siteSettings.cs_hours && (
                            <p>
                                <span className="font-semibold">
                                    {locale === 'en'
                                        ? 'Customer Care Hours:'
                                        : 'Jam Layanan CS:'}
                                </span>{' '}
                                {siteSettings.cs_hours}
                            </p>
                        )}
                        {siteSettings.store_address && (
                            <p className="mt-1">{siteSettings.store_address}</p>
                        )}
                        {siteSettings.whatsapp_url && (
                            <a
                                href={siteSettings.whatsapp_url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="mt-3 inline-flex items-center rounded bg-karima-brand px-4 py-2 text-xs font-semibold tracking-wider text-white uppercase hover:bg-karima-accent"
                            >
                                {locale === 'en'
                                    ? 'Chat via WhatsApp'
                                    : 'Hubungi via WhatsApp'}
                            </a>
                        )}
                    </div>
                )}
                <form onSubmit={submit} className="mt-6 space-y-4">
                    <input
                        required
                        placeholder={
                            locale === 'en' ? 'Your Name' : 'Nama Anda'
                        }
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        className="w-full rounded border border-karima-accent/30 px-3 py-2.5 text-sm"
                    />
                    <input
                        required
                        type="email"
                        placeholder="Email"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                        className="w-full rounded border border-karima-accent/30 px-3 py-2.5 text-sm"
                    />
                    <input
                        placeholder={locale === 'en' ? 'Subject' : 'Subjek'}
                        value={form.data.subject}
                        onChange={(e) =>
                            form.setData('subject', e.target.value)
                        }
                        className="w-full rounded border border-karima-accent/30 px-3 py-2.5 text-sm"
                    />
                    <textarea
                        required
                        rows={5}
                        placeholder={locale === 'en' ? 'Message' : 'Pesan Anda'}
                        value={form.data.message}
                        onChange={(e) =>
                            form.setData('message', e.target.value)
                        }
                        className="w-full rounded border border-karima-accent/30 px-3 py-2.5 text-sm"
                    />
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="rounded bg-karima-brand px-6 py-3 text-xs font-semibold tracking-widest text-white uppercase hover:bg-karima-accent"
                    >
                        {locale === 'en' ? 'Send Message' : 'Kirim Pesan'}
                    </button>
                </form>
            </div>
        </>
    );
}
