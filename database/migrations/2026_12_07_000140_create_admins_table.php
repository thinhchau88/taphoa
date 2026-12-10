<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Admin module: back-office accounts (super admin, managers, staff). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('email', 191);
            $table->string('phone', 20)->nullable();
            $table->string('password', 255);
            $table->string('avatar_path', 255)->nullable();
            $table->boolean('is_super_admin')->default(false);
            $table->string('status', 20)->default('ACTIVE');
            $table->dateTime('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->dateTime('password_changed_at')->nullable();
            $table->rememberToken();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();

            $table->unique('email', 'uq_admins_email');
            $table->unique('phone', 'uq_admins_phone');
            $table->index('status', 'idx_admins_status');
        });

        // Connect Phase 3 foundation tables now that `admins` exists.
        Schema::table('settings', function (Blueprint $table) {
            $table->foreign('updated_by_admin_id', 'fk_settings_updated_by_admin_id')
                ->references('id')->on('admins')->nullOnDelete();
        });

        Schema::table('price_lists', function (Blueprint $table) {
            $table->foreign('created_by_admin_id', 'fk_price_lists_created_by_admin_id')
                ->references('id')->on('admins')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('price_lists', function (Blueprint $table) {
            $table->dropForeign('fk_price_lists_created_by_admin_id');
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->dropForeign('fk_settings_updated_by_admin_id');
        });

        Schema::dropIfExists('admins');
    }
};
