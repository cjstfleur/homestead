<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Homeowner-defined questions asked of every contractor on one project, in display order.
        Schema::create('comparison_criteria', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->foreign(['property_id', 'project_id'])->references(['property_id', 'id'])->on('projects')->restrictOnDelete();
            $table->string('label', 120);
            $table->string('type');
            $table->unsignedSmallInteger('position');
            $table->timestamps();
            $table->unique(['project_id', 'label']);
            $table->unique(['project_id', 'id']);
            $table->index(['project_id', 'position']);
        });

        // The answer for one criterion and one quote version. The criterion and
        // the version's quote must belong to the same project.
        Schema::create('comparison_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id');
            $table->foreignId('comparison_criterion_id');
            $table->foreignId('quote_id');
            $table->foreignId('quote_version_id');
            $table->foreign(['project_id', 'comparison_criterion_id'])->references(['project_id', 'id'])->on('comparison_criteria')->cascadeOnDelete();
            $table->foreign(['project_id', 'quote_id'])->references(['project_id', 'id'])->on('quotes')->restrictOnDelete();
            $table->foreign(['quote_id', 'quote_version_id'])->references(['quote_id', 'id'])->on('quote_versions')->restrictOnDelete();
            $table->text('value');
            $table->timestamps();
            $table->unique(['comparison_criterion_id', 'quote_version_id']);
            $table->index('quote_version_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comparison_values');
        Schema::dropIfExists('comparison_criteria');
    }
};
