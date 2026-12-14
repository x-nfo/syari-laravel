<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Enums\PermissionName;
use App\Models\Address;
use App\Models\User;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class AddressesRelationManager extends RelationManager
{
    protected static string $relationship = 'addresses';

    protected static ?string $title = 'Alamat Tersimpan';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $actor = auth()->user();

        return $actor instanceof User && $actor->hasPermission(PermissionName::CustomersView);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('full_name')
            ->defaultSort('is_default_shipping', 'desc')
            ->columns([
                TextColumn::make('full_name')
                    ->label('Penerima')
                    ->weight('bold')
                    ->searchable(),
                TextColumn::make('phone')
                    ->label('Telepon')
                    ->placeholder('-'),
                TextColumn::make('street_line1')
                    ->label('Alamat')
                    ->formatStateUsing(static function (string $state, Address $record): string {
                        return filled($record->street_line2)
                            ? $state.', '.$record->street_line2
                            : $state;
                    })
                    ->wrap(),
                TextColumn::make('city')
                    ->label('Kota/Wilayah')
                    ->formatStateUsing(static function (string $state, Address $record): string {
                        return implode(', ', array_filter([
                            $state,
                            $record->province,
                            $record->postal_code,
                        ], static fn (?string $value): bool => filled($value)));
                    }),
                IconColumn::make('is_default_shipping')
                    ->label('Utama (Kirim)')
                    ->boolean(),
                IconColumn::make('is_default_billing')
                    ->label('Utama (Tagih)')
                    ->boolean(),
            ])
            ->paginated([10, 25]);
    }
}
