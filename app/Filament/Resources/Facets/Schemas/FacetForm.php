<?php

namespace App\Filament\Resources\Facets\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class FacetForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Detail Facet')
                    ->description('Facet mengelompokkan atribut katalog (mis. Materials, Category). Nilai tiap facet dikelola di tab "Nilai Facet" saat mengubah facet.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('code')
                            ->label('Kode')
                            ->helperText('Huruf kecil, dipakai kode internal & pembanding kode facet (mis. materials, category).')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->live(onBlur: true)
                            ->afterStateUpdated(static function (?string $state, Get $get, Set $set): void {
                                if (filled($state) && blank($get('name.id'))) {
                                    $set('name.id', Str::headline($state));
                                }
                            }),
                        Toggle::make('is_private')
                            ->label('Facet Internal')
                            ->helperText('Tandai facet yang hanya untuk pemakaian internal (mis. facet promo hasil migrasi Vendure). Belum memengaruhi filter storefront.'),
                        TextInput::make('name.id')
                            ->label('Nama (ID)')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('name.en')
                            ->label('Name (EN)')
                            ->maxLength(255),
                    ]),
            ]);
    }
}
