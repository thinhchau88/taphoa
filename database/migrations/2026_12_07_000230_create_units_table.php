<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Product module: master list of packaging and measurement units. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name', 50);
            $table->string('symbol', 20);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('code', 'uq_units_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
