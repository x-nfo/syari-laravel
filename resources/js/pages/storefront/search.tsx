import { Head, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { type ProductCardItem } from '@/components/storefront/price-display';
import { ProductCard } from '@/components/storefront/product-card';
import { type StorefrontSharedProps } from '@/layouts/storefront-layout';

interface SearchProps {
    query: string;
    products: ProductCardItem[];
}

export default function SearchPage({ query, products }: SearchProps) {
    const { locale } = usePage<StorefrontSharedProps>().props;
    const [term, setTerm] = useState(query);

    function handleSearch(e: FormEvent) {
        e.preventDefault();
        router.get(`/${locale}/search`, { q: term }, { preserveState: true });
    }

    return (
        <>
            <Head title={locale === 'en' ? 'Search' : 'Pencarian'} />
            <div className="mx-auto max-w-7xl px-4 py-12 lg:px-8 lg:py-16">
                <div className="text-center">
                    <span className="mb-3 block text-[11px] font-medium tracking-[0.35em] text-karima-accent uppercase">
                        {locale === 'en' ? 'Search Catalog' : 'Cari Katalog'}
                    </span>
                    <h1 className="font-serif text-3xl text-karima-brand md:text-5xl">
                        {locale === 'en' ? 'Search Products' : 'Cari Produk'}
                    </h1>
                </div>

                <form
                    onSubmit={handleSearch}
                    className="mx-auto mt-8 flex max-w-xl border-b border-karima-brand/30 pb-2 focus-within:border-karima-brand"
                >
                    <input
                        type="search"
                        value={term}
                        onChange={(e) => setTerm(e.target.value)}
                        placeholder={
                            locale === 'en'
                                ? 'Search dress, abaya, SKU...'
                                : 'Cari gamis, abaya, SKU...'
                        }
                        className="w-full border-none bg-transparent py-2 text-sm text-karima-ink placeholder:text-karima-ink/45 focus:outline-none"
                    />
                    <button
                        type="submit"
                        className="ml-4 shrink-0 bg-karima-brand px-6 py-2.5 text-[11px] font-semibold tracking-[0.2em] text-[#edd3db] uppercase transition hover:bg-karima-accent"
                    >
                        {locale === 'en' ? 'Search' : 'Cari'}
                    </button>
                </form>

                {query && products.length === 0 && (
                    <p className="py-16 text-center text-sm font-light text-karima-ink/60">
                        {locale === 'en'
                            ? `No products matching "${query}".`
                            : `Tidak ada produk yang cocok dengan "${query}".`}
                    </p>
                )}

                <div className="mt-12 grid grid-cols-2 gap-x-4 gap-y-12 md:gap-x-8 md:gap-y-16 lg:grid-cols-4">
                    {products.map((product) => (
                        <ProductCard
                            key={product.id}
                            product={product}
                            locale={locale}
                            headingLevel="h2"
                        />
                    ))}
                </div>
            </div>
        </>
    );
}
