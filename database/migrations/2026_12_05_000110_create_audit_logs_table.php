<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Shared kernel: append-only record of important administrative changes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('actor_type', 20);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 150)->nullable();
            $table->string('module', 50);
            $table->string('action', 100);
            $table->string('auditable_type', 60)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('request_id', 64)->nullable();
            $table->dateTime('created_at');

            $table->index(['auditable_type', 'auditable_id', 'created_at'], 'idx_audit_logs_auditable_type_auditable_id_created_at');
            $table->index(['actor_type', 'actor_id', 'created_at'], 'idx_audit_logs_actor_type_actor_id_created_at');
            $table->index(['module', 'action', 'created_at'], 'idx_audit_logs_module_action_created_at');
            $table->index('created_at', 'idx_audit_logs_created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
