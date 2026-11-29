<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('roles')->withCount('orders'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('roles.name')
                    ->label('Role RBAC')
                    ->badge()
                    ->placeholder('Pelanggan')
                    ->formatStateUsing(static fn (string $state): string => SystemRole::tryFrom($state)?->label() ?? str($state)->replace(['_', '-'], ' ')->title()->toString())
                    ->color(static fn (string $state): string => SystemRole::tryFrom($state)?->badgeColor() ?? 'info'),
                TextColumn::make('role')
                    ->label('Tipe Akun')
                    ->badge()
                    ->formatStateUsing(static fn (UserRole $state): string => $state === UserRole::Admin ? 'Akses Panel' : 'Customer')
                    ->color(static fn (UserRole $state): string => $state === UserRole::Admin ? 'warning' : 'gray'),
                IconColumn::make('email_verified_at')
                    ->label('Verifikasi')
                    ->boolean()
                    ->state(static fn (User $record): bool => $record->email_verified_at !== null),
                TextColumn::make('orders_count')
                    ->label('Pesanan')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Terdaftar')
                    ->dateTime('d M Y H:i', 'Asia/Jakarta')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('roles')
                    ->label('Filter Role RBAC')
                    ->relationship('roles', 'name')
                    ->preload(),
                SelectFilter::make('role')
                    ->label('Tipe Akun')
                    ->options([
                        UserRole::Admin->value => 'Akses Panel (Staf/Admin)',
                        UserRole::Customer->value => 'Pelanggan (Customer)',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
