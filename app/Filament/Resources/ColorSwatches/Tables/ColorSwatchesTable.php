<?php

namespace App\Filament\Resources\ColorSwatches\Tables;

use App\Models\ColorSwatch;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ColorSwatchesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('swatch_preview')
                    ->label('Swatch')
                    ->html()
                    ->state(static function (ColorSwatch $record): string {
                        $colors = $record->resolvedColors();
                        $dot = ColorSwatch::swatchDotHtml($colors, null, 24);
                        $hexes = e(implode(' · ', $colors));
                        $badge = count($colors) > 1
                            ? '<span style="font-size:11px;padding:1px 6px;border-radius:9999px;background:rgba(120,113,108,0.14);font-weight:500;">'.count($colors).' colors</span>'
                            : '';

                        return "<div style=\"display:inline-flex;align-items:center;gap:8px;\">{$dot}<span style=\"font-family:monospace;font-size:12px;\">{$hexes}</span>{$badge}</div>";
                    }),
                ImageColumn::make('pattern')
                    ->label('Pattern')
                    ->state(fn (ColorSwatch $record): ?string => $record->imageUrl())
                    ->circular(),
                TextColumn::make('name')
                    ->label('Color Name')
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),
                TextColumn::make('code')
                    ->searchable(),
                TextColumn::make('sort_order')
                    ->label('Order')
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
