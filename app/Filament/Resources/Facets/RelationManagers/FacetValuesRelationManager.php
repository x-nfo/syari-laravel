<?php

namespace App\Filament\Resources\Facets\RelationManagers;

use App\Models\FacetValue;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class FacetValuesRelationManager extends RelationManager
{
    protected static string $relationship = 'values';

    protected static ?string $title = 'Nilai Facet';

    protected static ?string $modelLabel = 'Nilai Facet';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('code')
                    ->label('Kode')
                    ->helperText('Unik di dalam facet ini (mis. premium-sandwash-cupro, abaya).')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull()
                    ->live(onBlur: true)
                    ->afterStateUpdated(static function (?string $state, Get $get, Set $set): void {
                        if (filled($state) && blank($get('name.id'))) {
                            $set('name.id', Str::headline($state));
                        }
                    }),
                TextInput::make('name.id')
                    ->label('Nama (ID)')
                    ->required()
                    ->maxLength(255),
                TextInput::make('name.en')
                    ->label('Name (EN)')
                    ->maxLength(255),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')
                    ->label('Kode')
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),
                TextColumn::make('name_id')
                    ->label('Nama (ID)')
                    ->state(static fn (FacetValue $record): string => (string) $record->getTranslation('name', 'id', false))
                    ->wrap(),
                TextColumn::make('name_en')
                    ->label('Name (EN)')
                    ->state(static fn (FacetValue $record): string => (string) $record->getTranslation('name', 'en', false))
                    ->toggleable(),
                TextColumn::make('products_count')
                    ->label('Produk')
                    ->counts('products')
                    ->badge()
                    ->toggleable(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Tambah Nilai'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
