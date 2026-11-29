import { Head } from '@inertiajs/react';

interface UnderConstructionProps {
    storeName?: string;
    maintenanceTitle?: string;
    maintenanceMessage?: string;
    countdownDate: string | null;
    whatsappUrl?: string | null;
}

export default function UnderConstruction({
    storeName = 'Karima Syari',
    maintenanceTitle = 'Segera Hadir',
    maintenanceMessage = 'Kami sedang menyiapkan koleksi dan pengalaman belanja terbaru untuk Anda.',
    countdownDate,
    whatsappUrl = null,
}: UnderConstructionProps) {
    return (
        <>
            <Head title={`${maintenanceTitle} — ${storeName}`} />
            <div className="flex min-h-screen flex-col items-center justify-center bg-karima-base px-4 text-center text-karima-ink">
                <p className="font-serif text-3xl tracking-[0.25em] text-karima-brand uppercase">
                    {storeName}
                </p>
                <h1 className="mt-6 font-serif text-4xl text-karima-brand">
                    {maintenanceTitle}
                </h1>
                <p className="mt-3 max-w-md text-sm leading-relaxed text-karima-ink/75">
                    {maintenanceMessage}
                </p>
                {countdownDate && (
                    <p className="mt-4 text-xs font-semibold text-karima-accent">
                        {countdownDate}
                    </p>
                )}
                {whatsappUrl && (
                    <a
                        href={whatsappUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="mt-6 inline-flex items-center rounded bg-karima-brand px-5 py-2.5 text-xs font-semibold tracking-widest text-white uppercase hover:bg-karima-accent"
                    >
                        Hubungi via WhatsApp
                    </a>
                )}
            </div>
        </>
    );
}
