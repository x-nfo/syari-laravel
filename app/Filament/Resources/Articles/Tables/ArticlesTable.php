<?php

namespace App\Filament\Resources\Articles\Tables;

use App\Models\Article;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ArticlesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                ImageColumn::make('preview')
                    ->label('Gambar')
                    ->state(fn (Article $record): ?string => $record->featuredImageUrl()),
                TextColumn::make('title')->label('Judul')->searchable(),
                TextColumn::make('slug')->searchable(),
                IconColumn::make('is_published')->label('Terbit')->boolean(),
                TextColumn::make('published_at')->label('Tanggal')->dateTime('d M Y'),
            ])
            ->recordActions([EditAction::make()]);
    }
}
