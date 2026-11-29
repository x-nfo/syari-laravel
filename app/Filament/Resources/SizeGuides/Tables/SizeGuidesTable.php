<?php

namespace App\Filament\Resources\SizeGuides\Tables;

use App\Filament\Resources\SizeGuides\Schemas\SizeGuideForm;
use App\Models\SizeGuide;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SizeGuidesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nama Template')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('unit_default')
                    ->label('Satuan')
                    ->badge()
                    ->formatStateUsing(static fn (string $state): string => $state === 'in' ? 'Inci' : 'cm'),
                TextColumn::make('columns')
                    ->label('Kolom')
                    ->state(static fn (SizeGuide $record): string => implode(', ', array_slice($record->columns, 1)))
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('rows')
                    ->label('Baris Ukuran')
                    ->state(static fn (SizeGuide $record): string => collect($record->rows)
                        ->map(static fn (array $row): string => (string) ($row['Size'] ?? ''))
                        ->filter()
                        ->implode(' · ')),
                TextColumn::make('tolerance_note')
                    ->label('Catatan')
                    ->limit(40)
                    ->toggleable(),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('duplicate')
                    ->label('Duplikasi')
                    ->icon('heroicon-o-document-duplicate')
                    ->requiresConfirmation()
                    ->modalDescription('Template baru akan dibuat sebagai salinan dengan nama "(Copy)".')
                    ->action(static function (SizeGuide $record): void {
                        $copy = SizeGuideForm::replicate($record);

                        Notification::make()
                            ->title('Template berhasil diduplikasi')
                            ->body("\"{$copy->name}\" siap diedit.")
                            ->success()
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
