import { Globe, ShieldCheck, Sparkles, Truck } from 'lucide-react';

interface FeaturesBarProps {
    locale: string;
}

export function FeaturesBar({ locale }: FeaturesBarProps) {
    const items = [
        {
            icon: Sparkles,
            title:
                locale === 'en'
                    ? 'Best-in-Class Materials'
                    : 'Material Premium Pilihan',
            subtitle:
                locale === 'en'
                    ? 'Breathable & refined textiles'
                    : 'Lembut, adem, dan jatuh anggun',
        },
        {
            icon: ShieldCheck,
            title:
                locale === 'en'
                    ? 'Tailored Syari Craft'
                    : 'Jahitan Butik Syari',
            subtitle:
                locale === 'en'
                    ? 'Crafted with precision'
                    : 'Detail rapi & kualitas teruji',
        },
        {
            icon: Globe,
            title:
                locale === 'en'
                    ? 'Personalized Support'
                    : 'Layanan CS Personal',
            subtitle:
                locale === 'en'
                    ? 'Dedicated admin assistance'
                    : 'Siap bantu ukuran & pesanan',
        },
        {
            icon: Truck,
            title:
                locale === 'en'
                    ? 'Nationwide Shipping'
                    : 'Pengiriman Seluruh Indonesia',
            subtitle:
                locale === 'en'
                    ? 'Reliable domestic delivery'
                    : 'JNE, J&T, SiCepat & lainnya',
        },
    ];

    return (
        <section
            aria-label={
                locale === 'en' ? 'Store Highlights' : 'Keunggulan Karima'
            }
            className="w-full border-t border-karima-brand/20 bg-karima-base py-6 text-karima-ink"
        >
            <div className="mx-auto max-w-7xl px-4 lg:px-8">
                <div className="no-scrollbar flex snap-x snap-mandatory items-center gap-8 overflow-x-auto px-1 lg:grid lg:grid-cols-4 lg:overflow-visible">
                    {items.map((item) => {
                        const Icon = item.icon;

                        return (
                            <div
                                key={item.title}
                                className="group flex shrink-0 snap-start items-center gap-3.5 pr-4 lg:pr-0"
                            >
                                <div className="shrink-0 text-karima-gold transition-transform duration-300 group-hover:scale-110">
                                    <Icon
                                        className="h-5 w-5"
                                        strokeWidth={1.25}
                                    />
                                </div>
                                <div className="flex flex-col gap-0.5">
                                    <span className="text-[11px] leading-tight font-medium tracking-[0.18em] whitespace-nowrap text-karima-brand uppercase transition-colors group-hover:text-karima-gold">
                                        {item.title}
                                    </span>
                                    <span className="font-serif text-xs text-karima-ink/65">
                                        {item.subtitle}
                                    </span>
                                </div>
                            </div>
                        );
                    })}
                </div>
            </div>
        </section>
    );
}
