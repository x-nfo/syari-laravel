<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table): void {
            $table->id();
            $table->string('vendure_id')->nullable()->unique();
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('excerpt')->nullable();
            $table->longText('body');
            $table->string('featured_image')->nullable();
            $table->boolean('is_published')->default(false)->index();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pages', function (Blueprint $table): void {
            $table->id();
            $table->string('vendure_id')->nullable()->unique();
            $table->string('slug')->unique();
            $table->string('title');
            $table->longText('body');
            $table->boolean('is_published')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('hero_banners', function (Blueprint $table): void {
            $table->id();
            $table->string('vendure_id')->nullable()->unique();
            $table->string('image_url')->default('');
            $table->string('mobile_image_url')->default('');
            $table->string('headline')->default('');
            $table->string('subtitle')->default('');
            $table->string('cta_text')->default('Shop Collection');
            $table->string('cta_link')->default('/collections/all');
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('promo_banners', function (Blueprint $table): void {
            $table->id();
            $table->string('vendure_id')->nullable()->unique();
            $table->string('image_url')->default('');
            $table->string('title')->default('');
            $table->text('description')->nullable();
            $table->string('link_url')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0);
            $table->timestamp('start_date')->nullable();
            $table->timestamp('end_date')->nullable();
            $table->timestamps();
        });

        Schema::create('popup_banners', function (Blueprint $table): void {
            $table->id();
            $table->string('vendure_id')->nullable()->unique();
            $table->string('image_url')->default('');
            $table->string('title')->default('');
            $table->text('description')->nullable();
            $table->string('link_url')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('start_date')->nullable();
            $table->timestamp('end_date')->nullable();
            $table->string('frequency')->default('once_per_session');
            $table->unsignedInteger('delay')->default(3);
            $table->timestamps();
        });

        Schema::create('featured_collections', function (Blueprint $table): void {
            $table->id();
            $table->string('vendure_id')->nullable()->unique();
            $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('site_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('under_construction')->default(false);
            $table->timestamp('countdown_date')->nullable();
            $table->string('bank_name')->default('Bank Syariah Indonesia (BSI)');
            $table->string('bank_account_number')->default('7106130177');
            $table->string('bank_account_holder')->default('Karina Purbasari');
            $table->string('admin_email')->default('info@karimasyari.com');
            $table->string('contact_whatsapp')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_settings');
        Schema::dropIfExists('featured_collections');
        Schema::dropIfExists('popup_banners');
        Schema::dropIfExists('promo_banners');
        Schema::dropIfExists('hero_banners');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('articles');
    }
};
