<?php

namespace App\Filament\Resources\Pages\Tables;

use App\Models\Page;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class PagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label('Judul')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->label('Slug')
                    ->searchable()
                    ->sortable()
                    ->copyable(),
                TextColumn::make('storefront_url')
                    ->label('URL Storefront')
                    ->state(static fn (Page $record): string => $record->storefrontPath())
                    ->url(
                        static fn (Page $record): ?string => $record->is_published ? $record->storefrontUrl() : null,
                        shouldOpenInNewTab: true,
                    )
                    ->color(static fn (Page $record): string => $record->is_published ? 'primary' : 'gray')
                    ->copyable()
                    ->copyableState(static fn (Page $record): string => $record->storefrontUrl()),
                IconColumn::make('is_published')
                    ->label('Terbit')
                    ->boolean()
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_published')
                    ->label('Status Terbit')
                    ->trueLabel('Terbit')
                    ->falseLabel('Draft'),
            ])
            ->recordActions([
                Action::make('openStorefront')
                    ->label('Buka')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->color('gray')
                    ->visible(static fn (Page $record): bool => $record->is_published && Gate::allows('view', $record))
                    ->url(static fn (Page $record): string => $record->storefrontUrl(), shouldOpenInNewTab: true),
                Action::make('previewStorefront')
                    ->label('Pratinjau')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('warning')
                    ->visible(static fn (Page $record): bool => ! $record->is_published && Gate::allows('view', $record))
                    ->url(static fn (Page $record): string => $record->previewUrl(), shouldOpenInNewTab: true),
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
