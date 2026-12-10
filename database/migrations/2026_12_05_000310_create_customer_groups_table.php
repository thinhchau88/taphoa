<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Customer module: customer groups, each with a default price list. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_groups', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);
            $table->string('name', 100);
            $table->string('description', 255)->nullable();
            $table->unsignedBigInteger('default_price_list_id');
            $table->boolean('is_registration_default')->default(false);
            // NULL unless this is the registration default; unique => at most one such group.
            $table->unsignedTinyInteger('registration_default_key')->nullable()->storedAs('IF(is_registration_default = 1, 1, NULL)');
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('code', 'uq_customer_groups_code');
            $table->unique('registration_default_key', 'uq_customer_groups_registration_default_key');
            $table->foreign('default_price_list_id', 'fk_customer_groups_default_price_list_id')
                ->references('id')->on('price_lists')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_groups');
    }
};
