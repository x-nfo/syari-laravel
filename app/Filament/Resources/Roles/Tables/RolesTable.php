<?php

namespace App\Filament\Resources\Roles\Tables;

use App\Models\Role;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RolesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->withCount(['permissions', 'users']))
            ->defaultSort('is_system', 'desc')
            ->columns([
                TextColumn::make('display_name')
                    ->label('Role')
                    ->state(static fn (Role $record): string => $record->displayLabel())
                    ->description(static fn (Role $record): string => $record->name)
                    ->badge()
                    ->color(static fn (Role $record): string => $record->badgeColor())
                    ->searchable(['name', 'display_name']),
                IconColumn::make('is_system')
                    ->label('Bawaan Sistem')
                    ->boolean()
                    ->sortable(),
                TextColumn::make('permissions_count')
                    ->label('Hak Akses')
                    ->badge()
                    ->color('info')
                    ->suffix(' izin')
                    ->sortable(),
                TextColumn::make('users_count')
                    ->label('Pengguna')
                    ->badge()
                    ->color('gray')
                    ->suffix(' user')
                    ->sortable(),
                TextColumn::make('description')
                    ->label('Deskripsi')
                    ->limit(60)
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime('d M Y H:i', 'Asia/Jakarta')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
