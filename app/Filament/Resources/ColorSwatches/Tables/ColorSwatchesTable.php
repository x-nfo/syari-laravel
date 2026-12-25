<?php

namespace App\Filament\Resources\ColorSwatches\Tables;

use App\Models\ColorSwatch;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
                    ->searchable()
                    ->sortable()
                    ->copyable(),
                TextColumn::make('sort_order')
                    ->label('Order')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('swatch_type')
                    ->label('Swatch Type')
                    ->options([
                        'single' => 'Single Color',
                        'multi' => 'Multi-Color',
                    ])
                    ->query(static function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'single' => $query->where(static fn (Builder $sub): Builder => $sub
                                ->whereNull('colors')
                                ->orWhereJsonLength('colors', '<=', 1)),
                            'multi' => $query->whereJsonLength('colors', '>', 1),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
