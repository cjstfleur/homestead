<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->unique(['property_id', 'id']);
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('room_id')->nullable();
            $table->foreign(['property_id', 'room_id'])->references(['property_id', 'id'])->on('rooms')->restrictOnDelete();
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

        Schema::table('rooms', function (Blueprint $table) {
            $table->dropUnique(['property_id', 'id']);
        });
    }
};
