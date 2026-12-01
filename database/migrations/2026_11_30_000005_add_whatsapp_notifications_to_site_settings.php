<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->string('admin_whatsapp', 32)->nullable()->after('admin_email');
            $table->boolean('whatsapp_notifications_enabled')->default(false)->after('admin_whatsapp');
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'admin_whatsapp',
                'whatsapp_notifications_enabled',
            ]);
        });
    }
};
