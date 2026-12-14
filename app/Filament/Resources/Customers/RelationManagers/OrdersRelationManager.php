<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Enums\OrderState;
use App\Enums\PermissionName;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class OrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'orders';

    protected static ?string $title = 'Riwayat Pesanan';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $actor = auth()->user();

        return $actor instanceof User
            && $actor->hasPermission(PermissionName::CustomersView)
            && $actor->hasPermission(PermissionName::OrdersView);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('code')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')
                    ->label('Kode')
                    ->weight('bold')
                    ->copyable()
                    ->searchable(),
                TextColumn::make('state')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(static fn (OrderState $state): string => $state->label())
                    ->color(static fn (OrderState $state): string => $state->color()),
                TextColumn::make('grand_total')
                    ->label('Total')
                    ->formatStateUsing(static fn (int $state): string => 'Rp '.number_format($state, 0, ',', '.'))
                    ->sortable(),
                TextColumn::make('placed_at')
                    ->label('Tanggal')
                    ->dateTime('d M Y H:i', 'Asia/Jakarta')
                    ->placeholder('-')
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('viewOrder')
                    ->label('Lihat Pesanan')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(static fn (Order $record): string => OrderResource::getUrl('edit', ['record' => $record])),
            ])
            ->paginated([10, 25]);
    }
}
