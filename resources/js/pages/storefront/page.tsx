import { Head } from '@inertiajs/react';

interface CmsPageProps {
    title: string;
    body: string;
    isPreview?: boolean;
}

export default function CmsPage({
    title,
    body,
    isPreview = false,
}: CmsPageProps) {
    return (
        <>
            <Head title={title} />
            <div className="mx-auto max-w-3xl px-4 py-12 lg:px-8">
                {isPreview && (
                    <div className="mb-6 border border-amber-300 bg-amber-50 px-4 py-3 text-xs tracking-wide text-amber-900">
                        Mode Pratinjau Draft — Halaman ini belum dipublikasikan
                        untuk pengunjung umum.
                    </div>
                )}
                <h1 className="font-serif text-3xl text-karima-brand">
                    {title}
                </h1>
                <div
                    className="prose mt-6 max-w-none text-karima-ink/85"
                    dangerouslySetInnerHTML={{ __html: body }}
                />
            </div>
        </>
    );
}
