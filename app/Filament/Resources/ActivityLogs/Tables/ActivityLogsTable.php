<?php

namespace App\Filament\Resources\ActivityLogs\Tables;

use App\Support\AuditRegistry;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ActivityLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with(['causer', 'subject']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->formatStateUsing(static function (mixed $state): string {
                        $timestamp = $state instanceof \DateTimeInterface
                            ? Carbon::instance($state)
                            : ($state !== null ? Carbon::parse($state) : null);

                        if ($timestamp === null) {
                            return '-';
                        }

                        return $timestamp->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB';
                    })
                    ->sortable(),

                TextColumn::make('log_name')
                    ->label('Kategori')
                    ->badge()
                    ->formatStateUsing(static fn (?string $state): string => AuditRegistry::logLabel($state))
                    ->color(static fn (?string $state): string => AuditRegistry::logColor($state)),

                TextColumn::make('description')
                    ->label('Aktivitas')
                    ->searchable()
                    ->wrap()
                    ->weight('semibold'),

                TextColumn::make('subject_type')
                    ->label('Objek')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(static fn (?string $state): string => AuditRegistry::subjectTypeLabel($state))
                    ->toggleable(),

                TextColumn::make('event')
                    ->label('Peristiwa')
                    ->badge()
                    ->formatStateUsing(static fn (?string $state): string => AuditRegistry::eventLabel($state))
                    ->color(static fn (?string $state): string => AuditRegistry::eventColor($state)),

                TextColumn::make('causer.name')
                    ->label('Pelaku')
                    ->placeholder('Sistem')
                    ->searchable(['causer.name', 'causer.email'])
                    ->toggleable(),

                TextColumn::make('properties.ip_address')
                    ->label('IP')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('log_name')
                    ->label('Kategori')
                    ->options(AuditRegistry::logOptions()),

                SelectFilter::make('event')
                    ->label('Peristiwa')
                    ->options(AuditRegistry::eventOptions()),

                SelectFilter::make('subject_type')
                    ->label('Objek')
                    ->options(static fn (): array => AuditRegistry::subjectOptions()),

                SelectFilter::make('period')
                    ->label('Rentang Waktu')
                    ->options([
                        'today' => 'Hari ini',
                        '7d' => '7 hari terakhir',
                        '30d' => '30 hari terakhir',
                        '90d' => '90 hari terakhir',
                    ])
                    ->query(static function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (! is_string($value) || $value === '') {
                            return $query;
                        }

                        $threshold = match ($value) {
                            'today' => now()->startOfDay(),
                            '7d' => now()->subDays(7),
                            '30d' => now()->subDays(30),
                            '90d' => now()->subDays(90),
                            default => null,
                        };

                        return $threshold !== null
                            ? $query->where('created_at', '>=', $threshold)
                            : $query;
                    }),
            ])
            ->recordActions([
                ViewAction::make()->label('Detail'),
            ])
            ->emptyStateHeading('Belum ada aktivitas tercatat')
            ->emptyStateDescription('Audit log akan terisi otomatis saat ada perubahan data oleh admin atau sistem.');
    }
}
