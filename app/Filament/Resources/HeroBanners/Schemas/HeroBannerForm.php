<?php

namespace App\Filament\Resources\HeroBanners\Schemas;

use App\Filament\Forms\Components\MediaSource;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class HeroBannerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('headline')
                ->label('Headline (Opsional)')
                ->helperText('Kosongkan jika video/gambar banner sudah memuat judul sendiri.'),
            TextInput::make('subtitle')
                ->label('Subtitle (Opsional)')
                ->helperText('Kosongkan jika tidak ingin menampilkan teks tambahan di atas banner.'),
            ...MediaSource::make('image_url', 'image_asset_id', 'Gambar Banner Desktop', 'banners/hero'),
            ...MediaSource::make('mobile_image_url', 'mobile_image_asset_id', 'Gambar Banner Mobile (Opsional)', 'banners/hero-mobile'),
            ...MediaSource::video('video_url', 'video_asset_id', 'Video Banner Desktop (Opsional)', 'banners/hero-video'),
            ...MediaSource::video('mobile_video_url', 'mobile_video_asset_id', 'Video Banner Mobile (Opsional)', 'banners/hero-video-mobile', 'mobileVideoAsset'),
            TextInput::make('cta_text')
                ->label('Teks Tombol CTA (Opsional)')
                ->default('Shop Collection')
                ->helperText('Kosongkan untuk menyembunyikan tombol CTA.'),
            TextInput::make('cta_link')
                ->label('Link CTA (Opsional)')
                ->default('/collections/all'),
            TextInput::make('sort_order')->label('Urutan')->numeric()->default(0),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }
}
