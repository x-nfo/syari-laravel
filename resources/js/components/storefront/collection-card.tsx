import { Link } from '@inertiajs/react';

export interface CollectionCardItem {
    id: number;
    slug: string;
    name: string;
    image_url: string | null;
}

interface CollectionCardProps {
    collection: CollectionCardItem;
    locale: string;
}

export function CollectionCard({ collection, locale }: CollectionCardProps) {
    return (
        <Link
            href={`/${locale}/collections/${collection.slug}`}
            className="group relative block h-[460px] w-full overflow-hidden bg-karima-base focus-visible:ring-2 focus-visible:ring-karima-brand focus-visible:outline-none md:h-[560px] md:border-r md:border-white/15"
        >
            {collection.image_url ? (
                <img
                    src={collection.image_url}
                    alt={collection.name}
                    width={800}
                    height={1000}
                    loading="lazy"
                    decoding="async"
                    className="h-full w-full object-cover grayscale-[15%] transition-transform duration-1000 ease-out group-hover:scale-105 group-hover:grayscale-0"
                />
            ) : (
                <div className="flex h-full w-full items-center justify-center bg-gradient-to-b from-karima-base to-karima-accent/20 font-serif text-2xl text-karima-brand/50">
                    {collection.name}
                </div>
            )}

            {/* Editorial Bottom Scrim */}
            <div className="absolute inset-0 bg-gradient-to-t from-black/65 via-black/15 to-transparent opacity-75 transition-opacity duration-500 group-hover:opacity-90" />

            <div className="absolute inset-0 flex flex-col items-center justify-end px-4 pb-10 text-center">
                <span className="font-serif text-3xl tracking-wide text-[#edd3db] drop-shadow-sm transition-transform duration-500 group-hover:-translate-y-2 md:text-4xl">
                    {collection.name}
                </span>
                <span className="mt-2 border-b border-white/60 pb-1 text-[10px] font-medium tracking-[0.3em] text-[#edd3db]/90 uppercase transition-opacity duration-500 md:opacity-0 md:group-hover:opacity-100">
                    {locale === 'en' ? 'Shop Category' : 'Lihat Koleksi'}
                </span>
            </div>
        </Link>
    );
}
