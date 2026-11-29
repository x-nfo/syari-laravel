<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->boolean('tax_enabled')->default(false)->after('payment_instructions_en');
            $table->string('tax_name', 60)->default('PPN')->after('tax_enabled');
            $table->decimal('tax_rate', 5, 2)->default(11.00)->after('tax_name');
            $table->boolean('tax_inclusive')->default(true)->after('tax_rate');
            $table->boolean('tax_on_shipping')->default(false)->after('tax_inclusive');
            $table->string('tax_id_number', 64)->nullable()->after('tax_on_shipping');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->boolean('tax_enabled')->default(false)->after('shipping_total');
            $table->string('tax_name', 60)->nullable()->after('tax_enabled');
            $table->decimal('tax_rate', 5, 2)->default(0)->after('tax_name');
            $table->boolean('tax_inclusive')->default(true)->after('tax_rate');
            $table->boolean('tax_on_shipping')->default(false)->after('tax_inclusive');
            $table->unsignedBigInteger('taxable_amount')->default(0)->after('tax_on_shipping');
            $table->unsignedBigInteger('tax_total')->default(0)->after('taxable_amount');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->decimal('tax_rate', 5, 2)->default(0)->after('line_total');
            $table->unsignedBigInteger('tax_amount')->default(0)->after('tax_rate');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn(['tax_rate', 'tax_amount']);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn([
                'tax_enabled',
                'tax_name',
                'tax_rate',
                'tax_inclusive',
                'tax_on_shipping',
                'taxable_amount',
                'tax_total',
            ]);
        });

        Schema::table('site_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'tax_enabled',
                'tax_name',
                'tax_rate',
                'tax_inclusive',
                'tax_on_shipping',
                'tax_id_number',
            ]);
        });
    }
};
