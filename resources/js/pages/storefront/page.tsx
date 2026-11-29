import { Head } from '@inertiajs/react';

interface CmsPageProps {
    title: string;
    body: string;
}

export default function CmsPage({ title, body }: CmsPageProps) {
    return (
        <>
            <Head title={title} />
            <div className="mx-auto max-w-3xl px-4 py-12 lg:px-8">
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
