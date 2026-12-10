<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Role module: roles, permissions, and assignments for admins. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50);
            $table->string('name', 100);
            $table->string('description', 255)->nullable();
            $table->boolean('is_system')->default(false);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('code', 'uq_roles_code');
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100);
            $table->string('module', 50);
            $table->string('name', 150);
            $table->string('description', 255)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('code', 'uq_permissions_code');
            $table->index('module', 'idx_permissions_module');
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->dateTime('created_at');

            $table->primary(['role_id', 'permission_id']);
            $table->index('permission_id', 'idx_role_permissions_permission_id');
            $table->foreign('role_id', 'fk_role_permissions_role_id')
                ->references('id')->on('roles')->cascadeOnDelete();
            $table->foreign('permission_id', 'fk_role_permissions_permission_id')
                ->references('id')->on('permissions')->cascadeOnDelete();
        });

        Schema::create('admin_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('admin_id');
            $table->unsignedBigInteger('role_id');
            $table->dateTime('created_at');

            $table->primary(['admin_id', 'role_id']);
            $table->index('role_id', 'idx_admin_roles_role_id');
            $table->foreign('admin_id', 'fk_admin_roles_admin_id')
                ->references('id')->on('admins')->cascadeOnDelete();
            $table->foreign('role_id', 'fk_admin_roles_role_id')
                ->references('id')->on('roles')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
