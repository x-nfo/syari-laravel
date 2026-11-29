<?php

namespace App\Filament\Resources\NewsletterSubscriptions\Tables;

use Filament\Actions\DeleteAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class NewsletterSubscriptionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('email')->searchable()->copyable(),
                IconColumn::make('is_verified')->label('Terverifikasi')->boolean(),
                TextColumn::make('created_at')->label('Terdaftar')->dateTime('d M Y H:i', 'Asia/Jakarta'),
            ])
            ->recordActions([DeleteAction::make()]);
    }
}
