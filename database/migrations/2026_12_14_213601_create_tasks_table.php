<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->unique(['property_id', 'id']);
        });

        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->nullable();
            $table->foreignId('room_id')->nullable();
            $table->foreignId('assignee_membership_id')->nullable()->constrained('property_user')->nullOnDelete();
            $table->foreign(['property_id', 'project_id'])->references(['property_id', 'id'])->on('projects')->restrictOnDelete();
            $table->foreign(['property_id', 'room_id'])->references(['property_id', 'id'])->on('rooms')->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status')->default('todo');
            $table->string('priority')->nullable();
            $table->date('due_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['property_id', 'status', 'due_date']);
            $table->index(['property_id', 'project_id']);
            $table->index('assignee_membership_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');

        Schema::table('projects', function (Blueprint $table): void {
            $table->dropUnique(['property_id', 'id']);
        });
    }
};
