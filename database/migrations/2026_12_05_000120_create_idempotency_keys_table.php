<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Shared kernel: results of idempotent write requests (place order, checkout, record payment). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 50);
            $table->string('key', 64);
            $table->char('request_hash', 64);
            $table->string('status', 20)->default('PROCESSING');
            $table->string('result_type', 40)->nullable();
            $table->unsignedBigInteger('result_id')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['scope', 'key'], 'uq_idempotency_keys_scope_key');
            $table->index('expires_at', 'idx_idempotency_keys_expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
