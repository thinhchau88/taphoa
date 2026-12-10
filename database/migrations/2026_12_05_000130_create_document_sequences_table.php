<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Shared kernel: counters for human-readable document codes, per type and business day. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('doc_type', 30);
            $table->string('period', 10);
            $table->unsignedInteger('last_number')->default(0);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['doc_type', 'period'], 'uq_document_sequences_doc_type_period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
    }
};
