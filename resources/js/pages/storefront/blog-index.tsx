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

export default function BlogIndex({ articles }: BlogIndexProps) {
    const { locale } = usePage<StorefrontSharedProps>().props;

    return (
        <>
            <Head title="Journal" />
            <div className="mx-auto max-w-7xl px-4 py-12 lg:px-8">
                <h1 className="font-serif text-3xl text-karima-brand">
                    Karima Journal
                </h1>
                <div className="mt-8 grid gap-8 md:grid-cols-3">
                    {articles.map((article) => (
                        <Link
                            key={article.id}
                            href={`/${locale}/blog/${article.slug}`}
                            className="group block overflow-hidden rounded-lg border border-karima-base"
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
