<?php

namespace App\Filament\Resources\Collections\Schemas;

use App\Filament\Forms\Components\AssetSelect;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class CollectionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('slug')->required()->unique(ignoreRecord: true),
            Select::make('parent_id')->label('Parent Koleksi')->relationship('parent', 'slug')->searchable(),
            TextInput::make('name.id')->label('Nama Koleksi (ID)')->required(),
            TextInput::make('name.en')->label('Collection Name (EN)'),
            AssetSelect::make('featured_asset_id')
                ->label('Gambar Koleksi')
                ->columnSpanFull(),
            RichEditor::make('description.id')->label('Deskripsi (ID)')->columnSpanFull(),
            RichEditor::make('description.en')->label('Description (EN)')->columnSpanFull(),
            TextInput::make('sort_order')->label('Urutan')->numeric()->default(0),
            Toggle::make('is_active')->label('Aktif')->default(true),
            Select::make('default_size_guide_id')
                ->label('Panduan Ukuran Default')
                ->helperText('Panduan ukuran ini dipakai oleh semua produk dalam koleksi yang tidak punya override di level produk.')
                ->relationship('defaultSizeGuide', 'name')
                ->searchable()
                ->preload()
                ->placeholder('Tidak ada (tombol Size Guide disembunyikan)')
                ->columnSpanFull(),
        ]);
    }
}
