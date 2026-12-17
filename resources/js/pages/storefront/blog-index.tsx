import { Head, Link, usePage } from '@inertiajs/react';
import type { StorefrontSharedProps } from '@/layouts/storefront-layout';

interface BlogIndexProps {
    articles: Array<{
        id: number;
        slug: string;
        title: string;
        excerpt: string | null;
        featured_image: string | null;
        published_at: string | null;
    }>;
}

const COPY = {
    id: {
        head: 'Jurnal',
        eyebrow: 'Jurnal',
        title: 'Karima Journal',
        subtitle: 'Kisah, inspirasi, dan catatan dari balik koleksi Karima.',
    },
    en: {
        head: 'Journal',
        eyebrow: 'Journal',
        title: 'Karima Journal',
        subtitle:
            'Stories, inspiration, and notes from behind the Karima collections — on fabric, silhouette, and the quiet care behind understated elegance.',
    },
} as const;

export default function BlogIndex({ articles }: BlogIndexProps) {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const copy = COPY[locale === 'en' ? 'en' : 'id'];

    return (
        <>
            <Head title={copy.head} />
            <div className="mx-auto max-w-[1200px] px-6 py-12 md:px-10">
                <header className="mx-auto mb-14 max-w-2xl text-center md:mb-20">
                    <span className="mb-4 block text-xxs font-medium tracking-[0.3em] text-karima-accent uppercase">
                        {copy.eyebrow}
                    </span>
                    <h1 className="font-serif text-4xl text-karima-brand md:text-5xl">
                        {copy.title}
                    </h1>
                    <div className="mx-auto mt-6 mb-6 h-[1px] w-20 bg-karima-brand/15" />
                    <p className="mx-auto max-w-xl text-sm leading-relaxed font-light text-karima-ink/70 md:text-base">
                        {copy.subtitle}
                    </p>
                </header>

                <div className="mt-8 grid gap-8 md:grid-cols-3">
                    {articles.map((article) => (
                        <Link
                            key={article.id}
                            href={`/${locale}/blog/${article.slug}`}
                            className="group block overflow-hidden rounded-lg"
                        >
                            {article.featured_image && (
                                <img
                                    src={article.featured_image}
                                    alt={article.title}
                                    className="aspect-[16/10] w-full object-cover"
                                />
                            )}
                            <div className="p-5">
                                {article.published_at && (
                                    <p className="text-xs text-karima-ink/50">
                                        {article.published_at}
                                    </p>
                                )}
                                <h2 className="mt-1 font-serif text-xl text-karima-brand group-hover:underline">
                                    {article.title}
                                </h2>
                                {article.excerpt && (
                                    <p className="mt-2 line-clamp-3 text-sm text-karima-ink/75">
                                        {article.excerpt}
                                    </p>
                                )}
                            </div>
                        </Link>
                    ))}
                </div>
            </div>
        </>
    );
}
