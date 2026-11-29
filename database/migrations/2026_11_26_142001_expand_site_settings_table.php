<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            // Branding & Announcement Bar
            $table->string('store_name')->default('Karima Syari')->after('id');
            $table->string('store_tagline_id')->nullable()->after('store_name');
            $table->string('store_tagline_en')->nullable()->after('store_tagline_id');
            $table->string('logo_path')->nullable()->after('store_tagline_en');
            $table->string('favicon_path')->nullable()->after('logo_path');
            $table->boolean('announcement_enabled')->default(true)->after('favicon_path');
            $table->string('announcement_text_id')->nullable()->after('announcement_enabled');
            $table->string('announcement_text_en')->nullable()->after('announcement_text_id');
            $table->string('announcement_url')->nullable()->after('announcement_text_en');

            // Payment transfer rules
            $table->unsignedSmallInteger('payment_expiry_hours')->default(24)->after('bank_account_holder');
            $table->text('payment_instructions_id')->nullable()->after('payment_expiry_hours');
            $table->text('payment_instructions_en')->nullable()->after('payment_instructions_id');

            // Contact, CS hours & Social Media
            $table->string('cs_hours')->nullable()->after('contact_whatsapp');
            $table->text('store_address')->nullable()->after('cs_hours');
            $table->string('instagram_url')->nullable()->after('store_address');
            $table->string('tiktok_url')->nullable()->after('instagram_url');
            $table->string('shopee_url')->nullable()->after('tiktok_url');
            $table->string('tokopedia_url')->nullable()->after('shopee_url');

            // Maintenance custom copy
            $table->string('maintenance_title')->nullable()->after('countdown_date');
            $table->text('maintenance_message')->nullable()->after('maintenance_title');

            // SEO & Tracking
            $table->string('seo_meta_title')->nullable()->after('rajaongkir_couriers');
            $table->text('seo_meta_description')->nullable()->after('seo_meta_title');
            $table->string('seo_og_image_path')->nullable()->after('seo_meta_description');
            $table->string('google_analytics_id', 64)->nullable()->after('seo_og_image_path');
            $table->string('meta_pixel_id', 64)->nullable()->after('google_analytics_id');
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'store_name',
                'store_tagline_id',
                'store_tagline_en',
                'logo_path',
                'favicon_path',
                'announcement_enabled',
                'announcement_text_id',
                'announcement_text_en',
                'announcement_url',
                'payment_expiry_hours',
                'payment_instructions_id',
                'payment_instructions_en',
                'cs_hours',
                'store_address',
                'instagram_url',
                'tiktok_url',
                'shopee_url',
                'tokopedia_url',
                'maintenance_title',
                'maintenance_message',
                'seo_meta_title',
                'seo_meta_description',
                'seo_og_image_path',
                'google_analytics_id',
                'meta_pixel_id',
            ]);
        });
    }
};
