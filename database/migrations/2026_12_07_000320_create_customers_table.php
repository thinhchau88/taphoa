<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Customer module: customer accounts and append-only group change history. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->unsignedBigInteger('customer_group_id');
            $table->unsignedBigInteger('price_list_id')->nullable();
            $table->string('name', 150);
            $table->string('search_name', 150);
            $table->string('phone', 20)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('password', 255)->nullable();
            $table->boolean('is_walk_in')->default(false);
            // NULL unless this is the single system walk-in record.
            $table->unsignedTinyInteger('walk_in_key')->nullable()->storedAs('IF(is_walk_in = 1, 1, NULL)');
            $table->boolean('credit_enabled')->default(false);
            $table->string('status', 20)->default('ACTIVE');
            $table->string('business_name', 200)->nullable();
            $table->string('tax_code', 20)->nullable();
            $table->text('note')->nullable();
            $table->dateTime('email_verified_at')->nullable();
            $table->dateTime('last_login_at')->nullable();
            $table->dateTime('password_changed_at')->nullable();
            $table->rememberToken();
            $table->unsignedBigInteger('created_by_admin_id')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();

            $table->unique('code', 'uq_customers_code');
            $table->unique('phone', 'uq_customers_phone');
            $table->unique('email', 'uq_customers_email');
            $table->unique('walk_in_key', 'uq_customers_walk_in_key');
            $table->index(['customer_group_id', 'status'], 'idx_customers_customer_group_id_status');
            $table->index('search_name', 'idx_customers_search_name');
            $table->index('credit_enabled', 'idx_customers_credit_enabled');

            $table->foreign('customer_group_id', 'fk_customers_customer_group_id')
                ->references('id')->on('customer_groups')->restrictOnDelete();
            $table->foreign('price_list_id', 'fk_customers_price_list_id')
                ->references('id')->on('price_lists')->restrictOnDelete();
            $table->foreign('created_by_admin_id', 'fk_customers_created_by_admin_id')
                ->references('id')->on('admins')->nullOnDelete();
        });

        DB::statement('ALTER TABLE customers ADD CONSTRAINT chk_customers_1 CHECK (is_walk_in = 1 OR phone IS NOT NULL)');

        Schema::create('customer_group_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('from_group_id')->nullable();
            $table->unsignedBigInteger('to_group_id');
            $table->unsignedBigInteger('customer_group_request_id')->nullable();
            $table->unsignedBigInteger('changed_by_admin_id')->nullable();
            $table->string('reason', 500)->nullable();
            $table->dateTime('created_at');

            $table->index(['customer_id', 'created_at'], 'idx_customer_group_histories_customer_id_created_at');

            $table->foreign('customer_id', 'fk_customer_group_histories_customer_id')
                ->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('from_group_id', 'fk_customer_group_histories_from_group_id')
                ->references('id')->on('customer_groups')->restrictOnDelete();
            $table->foreign('to_group_id', 'fk_customer_group_histories_to_group_id')
                ->references('id')->on('customer_groups')->restrictOnDelete();
            $table->foreign('changed_by_admin_id', 'fk_customer_group_histories_changed_by_admin_id')
                ->references('id')->on('admins')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_group_histories');
        Schema::dropIfExists('customers');
    }
};
