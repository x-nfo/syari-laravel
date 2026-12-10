<?php

namespace App\Filament\Resources\Articles\Schemas;

use App\Filament\Forms\Components\MediaSource;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class ArticleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('slug')
                ->required()
                ->maxLength(255)
                ->alphaDash()
                ->unique(ignoreRecord: true)
                ->helperText('Hanya huruf, angka, tanda hubung (-), atau garis bawah (_).'),
            TextInput::make('title')
                ->label('Judul')
                ->required()
                ->maxLength(255)
                ->live(onBlur: true)
                ->afterStateUpdated(static function (?string $state, Get $get, Set $set): void {
                    if (filled($state) && blank($get('slug'))) {
                        $set('slug', Str::slug($state));
                    }
                }),
            ...MediaSource::make('featured_image', 'featured_image_asset_id', 'Gambar Utama Artikel', 'articles', relation: 'featuredImageAsset'),
            Textarea::make('excerpt')
                ->label('Ringkasan')
                ->maxLength(5000)
                ->columnSpanFull(),
            Section::make('Konten Artikel')
                ->description('Susun artikel dari blok konten. Blok kosong akan diabaikan saat render.')
                ->schema([
                    ArticleContentBuilder::make(),
                ])
                ->columnSpanFull(),
            DateTimePicker::make('published_at')->label('Tanggal Publikasi'),
            Toggle::make('is_published')->label('Terbitkan')->default(false),
        ]);
    }
}
