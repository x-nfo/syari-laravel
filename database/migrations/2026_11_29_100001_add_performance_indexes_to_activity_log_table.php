<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table): void {
            $table->index(['subject_type', 'subject_id'], 'activity_log_subject_lookup_index');
            $table->index(['log_name', 'created_at'], 'activity_log_log_name_created_at_index');
            $table->index(['event', 'created_at'], 'activity_log_event_created_at_index');
            $table->index('created_at', 'activity_log_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table): void {
            $table->dropIndex('activity_log_subject_lookup_index');
            $table->dropIndex('activity_log_log_name_created_at_index');
            $table->dropIndex('activity_log_event_created_at_index');
            $table->dropIndex('activity_log_created_at_index');
        });
    }
};
