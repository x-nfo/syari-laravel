<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $rolesTable = (string) config('permission.table_names.roles', 'roles');

        Schema::table($rolesTable, static function (Blueprint $table): void {
            $table->string('display_name', 120)->nullable()->after('name');
            $table->string('description', 255)->nullable()->after('display_name');
            $table->boolean('is_system')->default(false)->after('description');
        });
    }

    public function down(): void
    {
        $rolesTable = (string) config('permission.table_names.roles', 'roles');

        Schema::table($rolesTable, static function (Blueprint $table): void {
            $table->dropColumn(['display_name', 'description', 'is_system']);
        });
    }
};
