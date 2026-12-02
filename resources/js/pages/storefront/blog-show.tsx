import { Head } from '@inertiajs/react';
import {
    ContentBuilder,
    type ContentBlock,
} from '@/components/storefront/content-builder';

interface BlogShowProps {
    article: {
        slug: string;
        title: string;
        body: string;
        blocks: ContentBlock[] | null;
        featured_image: string | null;
        published_at: string | null;
    };
}

export default function BlogShow({ article }: BlogShowProps) {
    return (
        <>
            <Head title={article.title} />
            <article className="mx-auto max-w-3xl px-4 py-12 lg:px-8">
                {article.published_at && (
                    <p className="text-xs text-karima-ink/50">
                        {article.published_at}
                    </p>
                )}
                <h1 className="mt-2 font-serif text-3xl text-karima-brand md:text-4xl">
                    {article.title}
                </h1>
                {article.featured_image && (
                    <img
                        src={article.featured_image}
                        alt={article.title}
                        loading="lazy"
                        className="mt-6 w-full rounded-lg object-cover"
                    />
                )}
                <ContentBuilder blocks={article.blocks} className="mt-8" />
            </article>
        </>
    );
}