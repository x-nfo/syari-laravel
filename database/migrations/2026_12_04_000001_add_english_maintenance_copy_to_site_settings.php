<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->string('maintenance_title_en')->nullable()->after('maintenance_title');
            $table->text('maintenance_message_en')->nullable()->after('maintenance_message');
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->dropColumn(['maintenance_title_en', 'maintenance_message_en']);
        });
    }
};
