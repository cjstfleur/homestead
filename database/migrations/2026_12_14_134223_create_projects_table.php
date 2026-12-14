<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('room_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('title');
            $table->text('scope')->nullable();
            $table->string('priority')->default('medium');
            $table->string('status')->default('planning');
            $table->unsignedBigInteger('budget_minor')->nullable();
            $table->char('currency', 3);
            $table->date('target_start_date')->nullable();
            $table->date('target_end_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->index(['property_id', 'archived_at', 'status']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
