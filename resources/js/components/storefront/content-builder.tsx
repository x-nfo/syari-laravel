import { Link } from '@inertiajs/react';
import { Info, Lightbulb, Quote, ShoppingBag } from 'lucide-react';
import { formatIdr } from '@/layouts/storefront-layout';
import { cn } from '@/lib/utils';

/**
 * Mirrors `App\Support\ContentBlocks` output. Keep both sides in sync when a
 * block is added in `App\Filament\Resources\Articles\Schemas\ArticleContentBuilder`.
 */
export type ContentBlock =
    | {
          type: 'heading';
          data: {
              text: string;
              level: 'h2' | 'h3' | 'h4';
              align: 'left' | 'center';
          };
      }
    | { type: 'paragraph'; data: { html: string } }
    | {
          type: 'image';
          data: {
              url: string;
              alt: string;
              caption: string | null;
              width: 'normal' | 'wide' | 'full';
          };
      }
    | {
          type: 'two_columns';
          data: {
              ratio: '50/50' | '60/40' | '40/60';
              left: TextColumn | ImageColumn | null;
              right: TextColumn | ImageColumn | null;
          };
      }
    | {
          type: 'callout';
          data: {
              variant: 'info' | 'tip' | 'quote';
              content: string;
              source: string | null;
          };
      }
    | { type: 'spacer'; data: { size: 'sm' | 'md' | 'lg'; divider: boolean } }
    | {
          type: 'product_card';
          data: {
              id: number;
              slug: string;
              name: string;
              image_url: string | null;
              price: number | null;
              in_stock: boolean;
              heading: string | null;
              cta_label: string;
              locale: string;
          };
      };

type TextColumn = { type: 'text'; html: string };
type ImageColumn = { type: 'image'; url: string; alt: string };

/** Rich text spacing must survive Tailwind Preflight reset. */
const PROSE =
    'prose prose-neutral max-w-none prose-headings:mt-8 prose-headings:mb-4 prose-p:leading-relaxed prose-li:my-1 text-karima-ink/85';

const IMAGE_WIDTHS: Record<'normal' | 'wide' | 'full', string> = {
    normal: 'mx-auto max-w-2xl',
    wide: 'mx-auto max-w-4xl',
    full: 'w-full',
};

const RATIO_CLASSES: Record<'50/50' | '60/40' | '40/60', string> = {
    '50/50': 'md:grid-cols-2',
    '60/40': 'md:grid-cols-[60%_40%]',
    '40/60': 'md:grid-cols-[40%_60%]',
};

const SPACER_HEIGHTS: Record<'sm' | 'md' | 'lg', string> = {
    sm: 'h-6',
    md: 'h-10',
    lg: 'h-16',
};

function HeadingBlock({
    text,
    level,
    align,
}: {
    text: string;
    level: 'h2' | 'h3' | 'h4';
    align: 'left' | 'center';
}) {
    const Tag = level;

    return (
        <Tag
            className={cn(
                'font-serif text-karima-brand',
                level === 'h2' && 'text-2xl md:text-3xl',
                level === 'h3' && 'text-xl md:text-2xl',
                level === 'h4' && 'text-lg md:text-xl',
                align === 'center' && 'text-center',
            )}
        >
            {text}
        </Tag>
    );
}

function RichText({ html }: { html: string }) {
    return <div className={PROSE} dangerouslySetInnerHTML={{ __html: html }} />;
}

function ImageBlock({
    url,
    alt,
    caption,
    width,
    className,
}: {
    url: string;
    alt: string;
    caption?: string | null;
    width?: 'normal' | 'wide' | 'full';
    className?: string;
}) {
    return (
        <figure className={cn(IMAGE_WIDTHS[width ?? 'normal'], className)}>
            <img
                src={url}
                alt={alt}
                loading="lazy"
                decoding="async"
                className="h-auto w-full rounded-lg object-cover"
            />
            {caption && (
                <figcaption className="mt-2 text-center text-xs text-karima-ink/60">
                    {caption}
                </figcaption>
            )}
        </figure>
    );
}

function CalloutBlock({
    variant,
    content,
    source,
}: {
    variant: 'info' | 'tip' | 'quote';
    content: string;
    source: string | null;
}) {
    const Icon =
        variant === 'quote' ? Quote : variant === 'tip' ? Lightbulb : Info;

    if (variant === 'quote') {
        return (
            <figure className="border-l-2 border-karima-gold pl-6">
                <blockquote className="font-serif text-lg leading-relaxed text-karima-brand md:text-xl">
                    {content}
                </blockquote>
                {source && (
                    <figcaption className="mt-2 text-xs tracking-wide text-karima-ink/60">
                        — {source}
                    </figcaption>
                )}
            </figure>
        );
    }

    return (
        <aside
            className={cn(
                'flex gap-3 rounded-lg border p-4 text-sm leading-relaxed text-karima-ink/85',
                variant === 'tip'
                    ? 'border-karima-gold/40 bg-karima-gold/10'
                    : 'border-karima-brand/20 bg-karima-base/60',
            )}
        >
            <Icon className="mt-0.5 size-4 shrink-0 text-karima-brand" />
            <div>
                <p className="whitespace-pre-line">{content}</p>
                {source && (
                    <p className="mt-2 text-xs text-karima-ink/60">{source}</p>
                )}
            </div>
        </aside>
    );
}

function ProductCardBlock({
    slug,
    name,
    image_url,
    price,
    in_stock,
    heading,
    cta_label,
    locale,
}: Extract<ContentBlock, { type: 'product_card' }>['data']) {
    return (
        <aside className="rounded-lg border border-karima-brand/15 bg-karima-base/40 p-4 md:p-6">
            {heading && (
                <p className="mb-4 font-serif text-lg text-karima-brand">
                    {heading}
                </p>
            )}
            <div className="flex flex-col gap-4 sm:flex-row sm:items-center">
                {image_url && (
                    <img
                        src={image_url}
                        alt={name}
                        loading="lazy"
                        decoding="async"
                        className="h-32 w-32 shrink-0 rounded-md bg-white object-cover"
                    />
                )}
                <div className="min-w-0">
                    <p className="font-serif text-lg text-karima-brand">
                        {name}
                    </p>
                    {price !== null && (
                        <p className="mt-1 text-sm font-medium text-karima-ink">
                            {formatIdr(price)}
                        </p>
                    )}
                    <p className="mt-1 text-xs text-karima-ink/60">
                        {in_stock
                            ? locale === 'en'
                                ? 'In stock'
                                : 'Stok tersedia'
                            : locale === 'en'
                              ? 'Sold out'
                              : 'Stok habis'}
                    </p>
                    <Link
                        href={`/${locale}/products/${slug}`}
                        className="mt-3 inline-flex items-center gap-2 text-sm font-medium text-karima-brand underline-offset-4 hover:underline"
                    >
                        <ShoppingBag className="size-4" />
                        {cta_label}
                    </Link>
                </div>
            </div>
        </aside>
    );
}

function ColumnBlock({ column }: { column: TextColumn | ImageColumn | null }) {
    if (column === null) {
        return null;
    }

    if (column.type === 'image') {
        return <ImageBlock url={column.url} alt={column.alt} width="full" />;
    }

    return <RichText html={column.html} />;
}

function Block({ block }: { block: ContentBlock }) {
    switch (block.type) {
        case 'heading':
            return <HeadingBlock {...block.data} />;

        case 'paragraph':
            return <RichText html={block.data.html} />;

        case 'image':
            return <ImageBlock {...block.data} />;

        case 'two_columns':
            return (
                <div
                    className={cn(
                        'grid grid-cols-1 gap-6',
                        RATIO_CLASSES[block.data.ratio],
                    )}
                >
                    <ColumnBlock column={block.data.left} />
                    <ColumnBlock column={block.data.right} />
                </div>
            );

        case 'callout':
            return <CalloutBlock {...block.data} />;

        case 'spacer':
            return (
                <div aria-hidden="true">
                    <div className={SPACER_HEIGHTS[block.data.size]} />
                    {block.data.divider && (
                        <hr className="border-karima-brand/15" />
                    )}
                </div>
            );

        case 'product_card':
            return <ProductCardBlock {...block.data} />;

        default:
            return null;
    }
}

interface ContentBuilderProps {
    blocks: ContentBlock[] | null | undefined;
    className?: string;
}

export function ContentBuilder({ blocks, className }: ContentBuilderProps) {
    if (!blocks || blocks.length === 0) {
        return null;
    }

    return (
        <div className={cn('space-y-6 md:space-y-8', className)}>
            {blocks.map((block, index) => (
                <Block key={`${block.type}-${index}`} block={block} />
            ))}
        </div>
    );
}

export default ContentBuilder;
