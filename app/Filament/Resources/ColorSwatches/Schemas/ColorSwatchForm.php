<?php

namespace App\Filament\Resources\ColorSwatches\Schemas;

use App\Models\ColorSwatch;
use App\Support\MediaHelper;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class ColorSwatchForm
{
    public static function configure(Schema $schema): Schema
    {
        $disk = MediaHelper::catalogDisk();

        return $schema
            ->columns(1)
            ->components([
                Section::make('Color Swatch Details')
                    ->description('Supports single colors (e.g. Mocha) and multi-color garments with 2 or more colors (e.g. Mauve & Moss, Wood & Beige).')
                    ->columns(2)
                    ->schema([
                        self::quickCombineSelect(includeCodeSync: true)
                            ->columnSpanFull(),
                        TextInput::make('name')
                            ->label('Color Name')
                            ->placeholder('e.g. Mocha, Mauve & Moss, Wood & Beige')
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set, ?ColorSwatch $record): void {
                                if (filled($state) && blank($get('code'))) {
                                    $set('code', self::uniqueCode($state, $record?->id));
                                }
                            }),
                        TextInput::make('code')
                            ->label('Code')
                            ->required()
                            ->unique(ignoreRecord: true),
                        self::colorsRepeater()
                            ->columnSpanFull(),
                        self::livePreviewHtml()
                            ->columnSpanFull(),
                        TextInput::make('sort_order')
                            ->label('Sort Order')
                            ->numeric()
                            ->default(0),
                        FileUpload::make('image_path')
                            ->label('Pattern / Fabric Swatch Image (Optional)')
                            ->helperText('Optional: upload a fabric pattern thumbnail for printed/floral fabrics.')
                            ->image()
                            ->disk($disk)
                            ->directory('swatches')
                            ->visibility('public')
                            ->maxSize(2048)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * Reusable options list (id => HTML swatch dot + label) for Filament multi-select dropdowns.
     *
     * @return array<int, string>
     */
    public static function swatchSelectOptions(): array
    {
        return ColorSwatch::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('code')
            ->get()
            ->mapWithKeys(static function (ColorSwatch $swatch): array {
                $colors = $swatch->resolvedColors();
                $dot = ColorSwatch::swatchDotHtml($colors, $swatch->imageUrl(), 16);
                $safeName = e($swatch->name);
                $safeCode = e($swatch->code);
                $safeHex = e($colors[0] ?? '');

                return [
                    $swatch->id => '<span style="display:inline-flex;align-items:center;gap:8px;">'
                        .$dot
                        ."<span>{$safeName}</span>"
                        ."<span style=\"font-size:11px;opacity:0.7;font-family:monospace;\">({$safeCode} · {$safeHex})</span>"
                        .'</span>',
                ];
            })
            ->all();
    }

    /**
     * Reusable quick-create modal fields for ProductForm's inline `+` color swatch creator.
     *
     * @return array<int, Component>
     */
    public static function quickCreateFields(string $disk): array
    {
        return [
            self::quickCombineSelect(includeCodeSync: true),
            TextInput::make('name')
                ->label('Color Name')
                ->placeholder('e.g. Mauve & Moss, Wood & Beige, Terracotta')
                ->required()
                ->live(onBlur: true)
                ->afterStateUpdated(static function (?string $state, Get $get, Set $set): void {
                    if (filled($state) && blank($get('code'))) {
                        $set('code', self::uniqueCode($state));
                    }
                }),
            TextInput::make('code')
                ->label('Code')
                ->helperText('Auto-generated uniquely from Color Name. Edit to distinguish shades with the same name.')
                ->required()
                ->unique(ColorSwatch::class, 'code'),
            self::colorsRepeater(),
            self::livePreviewHtml(),
            FileUpload::make('image_path')
                ->label('Fabric Pattern Swatch (Optional)')
                ->image()
                ->disk($disk)
                ->directory('swatches')
                ->visibility('public')
                ->maxSize(2048),
        ];
    }

    public static function uniqueCode(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'swatch';
        }

        $candidate = $base;
        $suffix = 2;

        while (
            ColorSwatch::query()
                ->where('code', $candidate)
                ->when($ignoreId !== null, static fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $candidate = "{$base}-{$suffix}";
            $suffix++;
        }

        return $candidate;
    }

    private static function quickCombineSelect(bool $includeCodeSync): Select
    {
        return Select::make('combine_swatch_ids')
            ->label('Quick Combine Existing Colors (Optional)')
            ->helperText('Pick 2 or more existing colors to auto-fill a multi-color swatch (e.g. Mauve + Moss → Mauve & Moss).')
            ->multiple()
            ->searchable()
            ->allowHtml()
            ->dehydrated(false)
            ->live()
            ->options(static fn (): array => self::swatchSelectOptions())
            ->afterStateUpdated(static function (mixed $state, Set $set) use ($includeCodeSync): void {
                if (! is_array($state) || $state === []) {
                    return;
                }

                $ids = array_values(array_filter(array_map('intval', $state)));
                if ($ids === []) {
                    return;
                }

                $swatches = ColorSwatch::query()->whereIn('id', $ids)->get()->keyBy('id');
                $names = [];
                $hexes = [];

                foreach ($ids as $id) {
                    $swatch = $swatches->get($id);
                    if ($swatch === null) {
                        continue;
                    }

                    $names[] = $swatch->name;
                    foreach ($swatch->resolvedColors() as $hex) {
                        if (! in_array($hex, $hexes, true) && count($hexes) < 6) {
                            $hexes[] = $hex;
                        }
                    }
                }

                if ($names !== []) {
                    $combinedName = implode(' ', $names);
                    $set('name', $combinedName);
                    if ($includeCodeSync) {
                        $set('code', Str::slug($combinedName));
                    }
                }

                if ($hexes !== []) {
                    $repeaterItems = [];
                    foreach ($hexes as $hex) {
                        $repeaterItems[(string) Str::uuid()] = ['hex' => $hex];
                    }
                    $set('colors', $repeaterItems);
                }
            });
    }

    private static function colorsRepeater(): Repeater
    {
        return Repeater::make('colors')
            ->label('Swatch Colors (Add 2+ colors for two-tone / multi-color garments)')
            ->simple(
                ColorPicker::make('hex')
                    ->required()
                    ->live()
            )
            ->default(['#4A201E'])
            ->minItems(1)
            ->maxItems(6)
            ->reorderable()
            ->grid(3)
            ->live()
            ->addActionLabel('Add Another Color');
    }

    private static function livePreviewHtml(): Html
    {
        return Html::make(static function (Get $get): HtmlString {
            $colors = ColorSwatch::normalizeColors($get('colors'), '#4A201E');
            $count = count($colors);
            $dot = ColorSwatch::swatchDotHtml($colors, null, 38);
            $toneLabel = match (true) {
                $count === 1 => 'Single solid color',
                $count === 2 => '2-tone split swatch (diagonal 50/50)',
                default => "{$count}-tone multi-color swatch",
            };
            $hexSummary = e(implode(' · ', $colors));

            return new HtmlString(
                '<div style="display:flex;align-items:center;gap:12px;padding:10px 14px;border-radius:10px;border:1px solid rgba(120,113,108,0.22);background:rgba(120,113,108,0.05);">'
                .$dot
                .'<div style="display:flex;flex-direction:column;gap:2px;">'
                .'<span style="font-size:13px;font-weight:600;">Swatch Preview &mdash; '.e($toneLabel).'</span>'
                .'<span style="font-size:12px;opacity:0.75;font-family:monospace;">'.$hexSummary.'</span>'
                .'</div></div>'
            );
        });
    }
}
