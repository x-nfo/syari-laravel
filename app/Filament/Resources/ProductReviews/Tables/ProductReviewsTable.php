<?php

namespace App\Filament\Resources\ProductReviews\Tables;

use App\Enums\ReviewState;
use App\Models\ProductReview;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

class ProductReviewsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('product.slug')
                    ->label('Produk')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('author_name')
                    ->label('Reviewer')
                    ->state(static fn (ProductReview $record): string => $record->author_name ?: ($record->user !== null ? $record->user->name : 'Pelanggan'))
                    ->description(static fn (ProductReview $record): ?string => $record->user?->email)
                    ->searchable(),
                TextColumn::make('summary')
                    ->label('Ringkasan')
                    ->limit(45)
                    ->searchable(),
                TextColumn::make('rating')
                    ->label('Rating')
                    ->badge()
                    ->formatStateUsing(static fn (int $state): string => "{$state} ★")
                    ->sortable(),
                IconColumn::make('is_verified_purchase')
                    ->label('Terverifikasi')
                    ->boolean()
                    ->sortable(),
                TextColumn::make('state')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(static fn (ReviewState $state): string => $state->label())
                    ->color(static fn (ReviewState $state): string => $state->color()),
                TextColumn::make('created_at')
                    ->label('Tanggal')
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('state')
                    ->label('Status Moderasi')
                    ->options([
                        ReviewState::Pending->value => ReviewState::Pending->label(),
                        ReviewState::Approved->value => ReviewState::Approved->label(),
                        ReviewState::Rejected->value => ReviewState::Rejected->label(),
                    ]),
                SelectFilter::make('rating')
                    ->label('Rating')
                    ->options([
                        '5' => '5 Bintang',
                        '4' => '4 Bintang',
                        '3' => '3 Bintang',
                        '2' => '2 Bintang',
                        '1' => '1 Bintang',
                    ]),
                TernaryFilter::make('is_verified_purchase')
                    ->label('Pembeli Terverifikasi'),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Setujui')
                    ->color('success')
                    ->visible(static fn (ProductReview $record): bool => $record->state !== ReviewState::Approved && Gate::allows('moderate', $record))
                    ->action(static function (ProductReview $record): bool {
                        Gate::authorize('moderate', $record);

                        return $record->update(['state' => ReviewState::Approved]);
                    }),
                Action::make('reject')
                    ->label('Tolak')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(static fn (ProductReview $record): bool => $record->state !== ReviewState::Rejected && Gate::allows('moderate', $record))
                    ->action(static function (ProductReview $record): bool {
                        Gate::authorize('moderate', $record);

                        return $record->update(['state' => ReviewState::Rejected]);
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_approve')
                        ->label('Setujui Terpilih')
                        ->color('success')
                        ->visible(static fn (): bool => Gate::allows('moderate', ProductReview::class))
                        ->deselectRecordsAfterCompletion()
                        ->action(static function (Collection $records): void {
                            Gate::authorize('moderate', ProductReview::class);

                            $records->each(static function (mixed $record): void {
                                if ($record instanceof ProductReview) {
                                    $record->update(['state' => ReviewState::Approved]);
                                }
                            });
                        }),
                    BulkAction::make('bulk_reject')
                        ->label('Tolak Terpilih')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->visible(static fn (): bool => Gate::allows('moderate', ProductReview::class))
                        ->deselectRecordsAfterCompletion()
                        ->action(static function (Collection $records): void {
                            Gate::authorize('moderate', ProductReview::class);

                            $records->each(static function (mixed $record): void {
                                if ($record instanceof ProductReview) {
                                    $record->update(['state' => ReviewState::Rejected]);
                                }
                            });
                        }),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
