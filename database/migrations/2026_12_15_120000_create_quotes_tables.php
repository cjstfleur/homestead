<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contractors', function (Blueprint $table): void {
            $table->unique(['property_id', 'id']);
        });

        Schema::create('quotes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->foreignId('contractor_id');
            $table->foreign(['property_id', 'project_id'])->references(['property_id', 'id'])->on('projects')->restrictOnDelete();
            $table->foreign(['property_id', 'contractor_id'])->references(['property_id', 'id'])->on('contractors')->restrictOnDelete();
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->string('title');
            $table->string('status')->default('requested');
            $table->date('requested_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['property_id', 'status']);
            $table->index(['property_id', 'project_id']);
            $table->index(['property_id', 'contractor_id']);
        });

        Schema::create('quote_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quote_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->date('received_on');
            $table->date('expires_on')->nullable();
            $table->string('estimated_duration')->nullable();
            $table->date('estimated_start_on')->nullable();
            $table->text('deposit_terms')->nullable();
            $table->text('payment_terms')->nullable();
            $table->text('warranty')->nullable();
            $table->text('scope')->nullable();
            $table->text('exclusions')->nullable();
            $table->timestamps();
            $table->unique(['quote_id', 'version']);
            $table->unique(['quote_id', 'id']);
        });

        // The current version must belong to the same quote.
        Schema::table('quotes', function (Blueprint $table): void {
            $table->foreign(['id', 'current_version_id'])->references(['quote_id', 'id'])->on('quote_versions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table): void {
            $table->dropForeign(['id', 'current_version_id']);
        });

        Schema::dropIfExists('quote_versions');
        Schema::dropIfExists('quotes');

        Schema::table('contractors', function (Blueprint $table): void {
            $table->dropUnique(['property_id', 'id']);
        });
    }
};
