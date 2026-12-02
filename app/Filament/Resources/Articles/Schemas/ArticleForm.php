<?php

namespace App\Filament\Resources\Articles\Schemas;

use App\Filament\Forms\Components\MediaSource;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ArticleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('slug')->required()->unique(ignoreRecord: true),
            TextInput::make('title')->label('Judul')->required(),
            ...MediaSource::make('featured_image', 'featured_image_asset_id', 'Gambar Utama Artikel', 'articles', relation: 'featuredImageAsset'),
            Textarea::make('excerpt')->label('Ringkasan')->columnSpanFull(),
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
