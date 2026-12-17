<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table): void {
            $table->unique(['project_id', 'id']);
        });

        // Homeowner-named parts of a project's work. Each has at most one current commitment.
        Schema::create('work_packages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->foreign(['property_id', 'project_id'])->references(['property_id', 'id'])->on('projects')->restrictOnDelete();
            $table->string('name', 120);
            $table->unsignedBigInteger('current_acceptance_id')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'name']);
            $table->unique(['project_id', 'id']);
        });

        // Every acceptance of a specific quote version for a package, kept after replacement.
        Schema::create('quote_acceptances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id');
            $table->foreignId('work_package_id');
            $table->foreignId('quote_id');
            $table->foreignId('quote_version_id');
            $table->foreign(['project_id', 'work_package_id'])->references(['project_id', 'id'])->on('work_packages')->restrictOnDelete();
            $table->foreign(['project_id', 'quote_id'])->references(['project_id', 'id'])->on('quotes')->restrictOnDelete();
            $table->foreign(['quote_id', 'quote_version_id'])->references(['quote_id', 'id'])->on('quote_versions')->restrictOnDelete();
            $table->timestamp('accepted_at');
            $table->timestamps();
            $table->unique(['work_package_id', 'id']);
            $table->index(['quote_id', 'accepted_at']);
            $table->index(['project_id', 'accepted_at']);
        });

        // The current commitment must be an acceptance for the same package.
        Schema::table('work_packages', function (Blueprint $table): void {
            $table->foreign(['id', 'current_acceptance_id'])->references(['work_package_id', 'id'])->on('quote_acceptances')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('work_packages', function (Blueprint $table): void {
            $table->dropForeign(['id', 'current_acceptance_id']);
        });

        Schema::dropIfExists('quote_acceptances');
        Schema::dropIfExists('work_packages');

        Schema::table('quotes', function (Blueprint $table): void {
            $table->dropUnique(['project_id', 'id']);
        });
    }
};
