<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->timestamp('payment_expires_at')->nullable()->after('placed_at');
            $table->timestamp('payment_reminder_sent_at')->nullable()->after('payment_expires_at');

            $table->index(['state', 'payment_expires_at'], 'orders_state_payment_expires_at_index');
        });

        // Backfill existing awaiting_payment orders so they get an immutable payment deadline snapshot
        $defaultHours = 24;
        if (Schema::hasTable('site_settings')) {
            $configured = DB::table('site_settings')->value('payment_expiry_hours');
            if (is_numeric($configured) && (int) $configured >= 1) {
                $defaultHours = (int) $configured;
            }
        }

        DB::table('orders')
            ->where('state', 'awaiting_payment')
            ->whereNull('payment_expires_at')
            ->orderBy('id')
            ->chunkById(200, static function ($orders) use ($defaultHours): void {
                foreach ($orders as $order) {
                    $anchor = $order->placed_at ?? $order->created_at;
                    if ($anchor === null) {
                        continue;
                    }

                    $expiresAt = CarbonImmutable::parse((string) $anchor)->addHours($defaultHours);

                    DB::table('orders')
                        ->where('id', $order->id)
                        ->update(['payment_expires_at' => $expiresAt->toDateTimeString()]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_state_payment_expires_at_index');
            $table->dropColumn([
                'payment_expires_at',
                'payment_reminder_sent_at',
            ]);
        });
    }
};
