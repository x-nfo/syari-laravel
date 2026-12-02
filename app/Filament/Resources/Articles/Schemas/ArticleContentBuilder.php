<?php

namespace App\Filament\Resources\Articles\Schemas;

use App\Models\Product;
use App\Support\MediaHelper;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;

/**
 * Gutenberg-style block builder for article content.
 *
 * Each block stores `['type' => string, 'data' => array]`; the frontend
 * renderer `resources/js/components/storefront/content-builder.tsx` mirrors
 * these keys. Keep both in sync when adding a block.
 */
final class ArticleContentBuilder
{
    private const IMAGE_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/avif',
    ];

    public static function make(): Builder
    {
        return Builder::make('content')
            ->label('Konten Artikel')
            ->helperText('Susun artikel dari blok. Setiap blok dapat dipindah, digandakan, atau dilipat.')
            ->columnSpanFull()
            ->collapsible()
            ->cloneable()
            ->blockNumbers()
            ->reorderableWithButtons()
            ->reorderableWithDragAndDrop()
            ->blocks([
                self::heading(),
                self::paragraph(),
                self::image(),
                self::twoColumns(),
                self::callout(),
                self::spacer(),
                self::productCard(),
            ]);
    }

    private static function heading(): Block
    {
        return Block::make('heading')
            ->label('Judul / Heading')
            ->icon('heroicon-o-h1')
            ->schema([
                TextInput::make('text')
                    ->label('Teks Judul')
                    ->required()
                    ->maxLength(180),
                Grid::make(2)->schema([
                    Select::make('level')
                        ->label('Level')
                        ->options([
                            'h2' => 'H2 — Bagian',
                            'h3' => 'H3 — Sub-bagian',
                            'h4' => 'H4 — Sub-sub-bagian',
                        ])
                        ->default('h2')
                        ->required()
                        ->selectablePlaceholder(false),
                    Select::make('align')
                        ->label('Perataan')
                        ->options([
                            'left' => 'Kiri',
                            'center' => 'Tengah',
                        ])
                        ->default('left')
                        ->required()
                        ->selectablePlaceholder(false),
                ]),
            ]);
    }

    private static function paragraph(): Block
    {
        return Block::make('paragraph')
            ->label('Paragraf / Rich Text')
            ->icon('heroicon-o-document-text')
            ->schema([
                RichEditor::make('content')
                    ->label('Isi')
                    ->required()
                    ->columnSpanFull()
                    ->toolbarButtons([
                        ['bold', 'italic', 'underline', 'strike', 'link'],
                        ['h2', 'h3'],
                        ['alignStart', 'alignCenter', 'alignEnd'],
                        ['blockquote', 'bulletList', 'orderedList'],
                        ['undo', 'redo'],
                    ]),
            ]);
    }

    private static function image(): Block
    {
        return Block::make('image')
            ->label('Gambar Tunggal')
            ->icon('heroicon-o-photo')
            ->schema([
                FileUpload::make('path')
                    ->label('Berkas Gambar')
                    ->disk(MediaHelper::catalogDisk())
                    ->directory('articles/content')
                    ->visibility('public')
                    ->image()
                    ->imageEditor()
                    ->maxSize(5120)
                    ->acceptedFileTypes(self::IMAGE_TYPES)
                    ->required()
                    ->columnSpanFull(),
                Grid::make(2)->schema([
                    TextInput::make('alt')
                        ->label('Alt Text (SEO)')
                        ->required()
                        ->maxLength(180)
                        ->helperText('Wajib. Jelaskan isi gambar untuk pembaca layar dan mesin pencari.'),
                    Select::make('width')
                        ->label('Lebar')
                        ->options([
                            'normal' => 'Normal',
                            'wide' => 'Lebar',
                            'full' => 'Penuh',
                        ])
                        ->default('normal')
                        ->required()
                        ->selectablePlaceholder(false),
                ]),
                TextInput::make('caption')
                    ->label('Caption')
                    ->maxLength(200)
                    ->columnSpanFull(),
            ]);
    }

    private static function twoColumns(): Block
    {
        return Block::make('two_columns')
            ->label('Layout 2 Kolom')
            ->icon('heroicon-o-view-columns')
            ->schema([
                Select::make('ratio')
                    ->label('Proporsi Kolom')
                    ->options([
                        '50/50' => '50 / 50',
                        '60/40' => '60 / 40',
                        '40/60' => '40 / 60',
                    ])
                    ->default('50/50')
                    ->required()
                    ->selectablePlaceholder(false),
                Grid::make(2)->schema([
                    self::columnSchema('left', 'Kolom Kiri'),
                    self::columnSchema('right', 'Kolom Kanan'),
                ]),
            ]);
    }

    /**
     * One column holds either rich text or an image, chosen by a toggle so the
     * irrelevant field is never submitted.
     */
    private static function columnSchema(string $key, string $label): \Filament\Schemas\Components\Section
    {
        return \Filament\Schemas\Components\Section::make($label)
            ->compact()
            ->schema([
                Select::make("{$key}_type")
                    ->label('Isi Kolom')
                    ->options([
                        'text' => 'Teks',
                        'image' => 'Gambar',
                    ])
                    ->default('text')
                    ->required()
                    ->live()
                    ->selectablePlaceholder(false),
                RichEditor::make("{$key}_content")
                    ->label('Teks')
                    ->visible(static fn (callable $get): bool => ($get("{$key}_type") ?? 'text') === 'text')
                    ->toolbarButtons([
                        ['bold', 'italic', 'link'],
                        ['bulletList', 'orderedList'],
                        ['undo', 'redo'],
                    ]),
                FileUpload::make("{$key}_image")
                    ->label('Gambar')
                    ->disk(MediaHelper::catalogDisk())
                    ->directory('articles/content')
                    ->visibility('public')
                    ->image()
                    ->maxSize(5120)
                    ->acceptedFileTypes(self::IMAGE_TYPES)
                    ->visible(static fn (callable $get): bool => $get("{$key}_type") === 'image'),
                TextInput::make("{$key}_alt")
                    ->label('Alt Text Gambar')
                    ->maxLength(180)
                    ->visible(static fn (callable $get): bool => $get("{$key}_type") === 'image'),
            ]);
    }

    private static function callout(): Block
    {
        return Block::make('callout')
            ->label('Callout / Kutipan')
            ->icon('heroicon-o-chat-bubble-left-right')
            ->schema([
                Select::make('variant')
                    ->label('Tipe')
                    ->options([
                        'info' => 'Info',
                        'tip' => 'Tips',
                        'quote' => 'Kutipan',
                    ])
                    ->default('info')
                    ->required()
                    ->selectablePlaceholder(false),
                Textarea::make('content')
                    ->label('Isi')
                    ->required()
                    ->rows(4)
                    ->maxLength(1000)
                    ->columnSpanFull(),
                TextInput::make('source')
                    ->label('Sumber / Penulis (opsional)')
                    ->maxLength(120)
                    ->columnSpanFull(),
            ]);
    }

    private static function spacer(): Block
    {
        return Block::make('spacer')
            ->label('Spacer / Divider')
            ->icon('heroicon-o-bars-3-bottom-left')
            ->schema([
                Grid::make(2)->schema([
                    Select::make('size')
                        ->label('Tinggi Jarak')
                        ->options([
                            'sm' => 'Kecil',
                            'md' => 'Sedang',
                            'lg' => 'Besar',
                        ])
                        ->default('md')
                        ->required()
                        ->selectablePlaceholder(false),
                    Toggle::make('divider')
                        ->label('Tampilkan Garis Pemisah')
                        ->default(false),
                ]),
            ]);
    }

    private static function productCard(): Block
    {
        return Block::make('product_card')
            ->label('Product Spotlight')
            ->icon('heroicon-o-shopping-bag')
            ->schema([
                Select::make('product_id')
                    ->label('Produk')
                    ->required()
                    ->searchable()
                    ->columnSpanFull()
                    ->getSearchResultsUsing(static fn (string $search): array => self::productOptions($search))
                    ->getOptionLabelUsing(static fn (mixed $value): ?string => self::productLabel((int) $value))
                    ->exists(Product::class, 'id'),
                TextInput::make('heading')
                    ->label('Judul Kartu (opsional)')
                    ->maxLength(120)
                    ->columnSpanFull(),
                TextInput::make('cta_label')
                    ->label('Label Tombol')
                    ->default('Lihat Produk')
                    ->maxLength(60)
                    ->columnSpanFull(),
            ]);
    }

    /**
     * @return array<int, string>
     */
    private static function productOptions(string $search): array
    {
        return Product::query()
            ->where('is_enabled', true)
            ->where(static function ($query) use ($search): void {
                $query->where('slug', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            })
            ->orderBy('slug')
            ->limit(50)
            ->get(['id', 'slug', 'name'])
            ->mapWithKeys(static fn (Product $product): array => [
                $product->id => (string) ($product->getTranslation('name', 'id') ?: $product->slug),
            ])
            ->all();
    }

    private static function productLabel(int $id): ?string
    {
        $product = Product::query()->find($id);

        if ($product === null) {
            return null;
        }

        return (string) ($product->getTranslation('name', 'id') ?: $product->slug);
    }
}
