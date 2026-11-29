<?php

namespace App\Filament\Resources\PromoBanners\Schemas;

use App\Filament\Forms\Components\MediaSource;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class PromoBannerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Judul')->required(),
            ...MediaSource::make('image_url', 'image_asset_id', 'Gambar Banner Promo', 'banners/promo'),
            Textarea::make('description')->label('Deskripsi')->columnSpanFull(),
            TextInput::make('link_url')->label('Link Tujuan'),
            DateTimePicker::make('start_date')->label('Mulai'),
            DateTimePicker::make('end_date')->label('Berakhir'),
            TextInput::make('sort_order')->label('Urutan')->numeric()->default(0),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }
}
