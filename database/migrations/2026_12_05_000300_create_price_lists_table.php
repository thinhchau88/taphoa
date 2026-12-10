<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pricing module: price lists. Created in the foundation because every
 * customer group must point at a default price list. Price rows
 * (price_list_items) come with the Pricing phase.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_lists', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 100);
            $table->string('description', 255)->nullable();
            $table->boolean('is_base')->default(false);
            // NULL unless this is the base list; unique => at most one base list.
            $table->unsignedTinyInteger('base_key')->nullable()->storedAs('IF(is_base = 1, 1, NULL)');
            $table->char('currency', 3)->default('VND');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            // FK to admins is added by the migration that creates `admins` (authentication phase).
            $table->unsignedBigInteger('created_by_admin_id')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->softDeletesDatetime();

            $table->unique('code', 'uq_price_lists_code');
            $table->unique('base_key', 'uq_price_lists_base_key');
        });

        DB::statement('ALTER TABLE price_lists ADD CONSTRAINT chk_price_lists_1 CHECK (ends_at IS NULL OR starts_at IS NULL OR ends_at > starts_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('price_lists');
    }
};
