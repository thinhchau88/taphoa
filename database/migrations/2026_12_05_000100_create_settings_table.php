<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Setting module: typed key-value configuration. See docs/data-dictionary.md#settings. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('group', 50);
            $table->string('key', 100);
            $table->text('value')->nullable();
            $table->string('type', 20)->default('STRING');
            $table->boolean('is_encrypted')->default(false);
            $table->string('description', 255)->nullable();
            // FK to admins is added by the migration that creates `admins` (authentication phase).
            $table->unsignedBigInteger('updated_by_admin_id')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['group', 'key'], 'uq_settings_group_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
