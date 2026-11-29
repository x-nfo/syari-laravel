<?php

namespace App\Filament\Resources\ProductReviews\Schemas;

use App\Enums\ReviewState;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ProductReviewForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('product_id')
                ->label('Produk')
                ->relationship('product', 'slug')
                ->searchable()
                ->preload()
                ->required(),
            Select::make('user_id')
                ->label('Akun Pelanggan')
                ->relationship('user', 'email')
                ->searchable()
                ->preload(),
            Select::make('order_id')
                ->label('Pesanan Terkait')
                ->relationship('order', 'code')
                ->searchable()
                ->preload(),
            TextInput::make('author_name')
                ->label('Nama Reviewer')
                ->maxLength(100),
            TextInput::make('rating')
                ->numeric()
                ->minValue(1)
                ->maxValue(5)
                ->required(),
            Select::make('state')
                ->label('Status Moderasi')
                ->options([
                    ReviewState::Pending->value => ReviewState::Pending->label(),
                    ReviewState::Approved->value => ReviewState::Approved->label(),
                    ReviewState::Rejected->value => ReviewState::Rejected->label(),
                ])
                ->required(),
            Toggle::make('is_verified_purchase')
                ->label('Pembeli Terverifikasi')
                ->default(false),
            TextInput::make('summary')
                ->label('Ringkasan')
                ->required()
                ->maxLength(150)
                ->columnSpanFull(),
            Textarea::make('body')
                ->label('Ulasan')
                ->required()
                ->maxLength(1500)
                ->rows(4)
                ->columnSpanFull(),
        ]);
    }
}
