<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            // Encrypted at rest through the model's "encrypted" cast, hence text.
            $table->text('meta_capi_token')->nullable()->after('meta_pixel_id');
            $table->string('meta_test_event_code', 64)->nullable()->after('meta_capi_token');
        });

        Schema::table('orders', function (Blueprint $table): void {
            // Browser attribution captured at checkout so the server-side Purchase
            // event (sent later, when an admin verifies payment) can still be matched.
            $table->string('fb_fbp', 128)->nullable();
            $table->string('fb_fbc', 255)->nullable();
            $table->string('fb_client_ip', 45)->nullable();
            $table->string('fb_user_agent', 512)->nullable();
            $table->timestamp('meta_purchase_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn([
                'fb_fbp',
                'fb_fbc',
                'fb_client_ip',
                'fb_user_agent',
                'meta_purchase_sent_at',
            ]);
        });

        Schema::table('site_settings', function (Blueprint $table): void {
            $table->dropColumn(['meta_capi_token', 'meta_test_event_code']);
        });
    }
};
