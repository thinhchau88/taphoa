<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Auth module: password reset tokens for both guards and immutable login log. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_password_reset_tokens', function (Blueprint $table) {
            $table->string('email', 191)->primary();
            $table->string('token', 255);
            $table->dateTime('created_at')->nullable();
        });

        Schema::create('customer_password_reset_tokens', function (Blueprint $table) {
            $table->string('email', 191)->primary();
            $table->string('token', 255);
            $table->dateTime('created_at')->nullable();
        });

        Schema::create('auth_login_logs', function (Blueprint $table) {
            $table->id();
            $table->string('guard', 20);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('identifier', 191);
            $table->boolean('succeeded');
            $table->string('failure_reason', 50)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->dateTime('created_at');

            $table->index(['guard', 'user_id', 'created_at'], 'idx_auth_login_logs_guard_user_id_created_at');
            $table->index(['identifier', 'created_at'], 'idx_auth_login_logs_identifier_created_at');
            $table->index(['ip_address', 'created_at'], 'idx_auth_login_logs_ip_address_created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auth_login_logs');
        Schema::dropIfExists('customer_password_reset_tokens');
        Schema::dropIfExists('admin_password_reset_tokens');
    }
};
