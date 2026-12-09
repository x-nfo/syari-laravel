<?php

use App\Models\ShippingRateCache;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('karima:cleanup-payment-receipts --days=30')
    ->dailyAt('03:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

Schedule::command('karima:sync-promotions')
    ->hourly()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

Schedule::command('karima:expire-unpaid-orders')
    ->everyFiveMinutes()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('karima:send-payment-reminders')
    ->everyFifteenMinutes()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('karima:cleanup-catalog-transfers --days=7')
    ->dailyAt('03:30')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

Schedule::command('karima:cleanup-orphan-assets --days=30')
    ->weeklyOn(1, '04:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('activitylog:clean --force')
    ->dailyAt('04:30')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('model:prune', ['--model' => [ShippingRateCache::class]])
    ->dailyAt('05:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('queue:work --queue=default,catalog-transfers --stop-when-empty --tries=3 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping(15);
