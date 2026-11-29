<?php

namespace App\Filament\Widgets;

use App\Enums\OrderState;
use App\Enums\PermissionName;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class KarimaStatsOverview extends StatsOverviewWidget
{
    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->hasPermission(PermissionName::DashboardViewRevenue) || $user->hasPermission(PermissionName::DashboardViewOperations));
    }

    protected function getStats(): array
    {
        $user = auth()->user();
        $canViewRevenue = $user instanceof User && $user->hasPermission(PermissionName::DashboardViewRevenue);
        $canViewOperations = $user instanceof User && $user->hasPermission(PermissionName::DashboardViewOperations);

        $stats = [];

        if ($canViewRevenue) {
            $revenue = (int) Order::query()
                ->whereIn('state', OrderState::revenueStates())
                ->sum('grand_total');

            $stats[] = Stat::make('Total Omzet Terverifikasi', 'Rp '.number_format($revenue, 0, ',', '.'))
                ->color('success');
        }

        if ($canViewOperations) {
            $waitingVerification = Order::query()
                ->where('state', OrderState::PaymentSubmitted)
                ->count();

            $awaitingPayment = Order::query()
                ->where('state', OrderState::AwaitingPayment)
                ->count();

            $lowStockCount = ProductVariant::query()
                ->where('track_inventory', true)
                ->where('is_enabled', true)
                ->whereColumn('stock_on_hand', '<=', 'low_stock_threshold')
                ->count();

            $stats[] = Stat::make('Perlu Verifikasi Transfer', (string) $waitingVerification)
                ->color($waitingVerification > 0 ? 'warning' : 'gray');
            $stats[] = Stat::make('Menunggu Pembayaran', (string) $awaitingPayment)
                ->color('info');
            $stats[] = Stat::make('Varian Stok Menipis / Habis', (string) $lowStockCount)
                ->color($lowStockCount > 0 ? 'danger' : 'success');
        }

        return $stats;
    }
}
