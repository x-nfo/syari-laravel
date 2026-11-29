<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role')->default('customer')->after('name')->index();
            $table->string('first_name')->nullable()->after('role');
            $table->string('last_name')->nullable()->after('first_name');
            $table->string('phone')->nullable()->after('email');
            $table->string('rajaongkir_destination_id')->nullable()->after('phone');
            $table->string('locale', 5)->default('id')->after('rajaongkir_destination_id');
            $table->boolean('has_password')->default(true)->after('password');
            $table->string('vendure_user_id')->nullable()->unique()->after('remember_token');
            $table->string('vendure_customer_id')->nullable()->unique()->after('vendure_user_id');
        });

        Schema::create('addresses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('full_name');
            $table->string('phone')->nullable();
            $table->string('street_line1');
            $table->string('street_line2')->nullable();
            $table->string('city');
            $table->string('province')->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('country_code', 2)->default('ID');
            $table->string('rajaongkir_destination_id')->nullable();
            $table->boolean('is_default_shipping')->default(false);
            $table->boolean('is_default_billing')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addresses');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['role']);
            $table->dropUnique(['vendure_user_id']);
            $table->dropUnique(['vendure_customer_id']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'role',
                'first_name',
                'last_name',
                'phone',
                'rajaongkir_destination_id',
                'locale',
                'has_password',
                'vendure_user_id',
                'vendure_customer_id',
            ]);
        });
    }
};
