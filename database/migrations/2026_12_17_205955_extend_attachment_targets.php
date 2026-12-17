<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table): void {
            $table->unique(['property_id', 'id']);
        });

        // A document now belongs to a project, a contractor or a quote. A quote document
        // without a version is a request document; one with a version is that version's original.
        Schema::table('attachments', function (Blueprint $table): void {
            $table->unsignedBigInteger('project_id')->nullable()->change();
            $table->foreignId('contractor_id')->nullable()->after('project_id');
            $table->foreignId('quote_id')->nullable()->after('contractor_id');
            $table->foreignId('quote_version_id')->nullable()->after('quote_id');
            $table->foreign(['property_id', 'contractor_id'])->references(['property_id', 'id'])->on('contractors')->restrictOnDelete();
            $table->foreign(['property_id', 'quote_id'])->references(['property_id', 'id'])->on('quotes')->restrictOnDelete();
            $table->foreign(['quote_id', 'quote_version_id'])->references(['quote_id', 'id'])->on('quote_versions')->restrictOnDelete();
            $table->index(['property_id', 'contractor_id', 'created_at']);
            $table->index(['property_id', 'quote_id', 'quote_version_id']);
            $table->index(['property_id', 'created_at']);
        });
    }

    /**
     * Restoring the project-only schema would discard every contractor and quote
     * document's owner, and SQLite runs these steps without a transaction, so refuse
     * before changing anything while such documents exist.
     */
    public function down(): void
    {
        if (DB::table('attachments')->whereNull('project_id')->exists()) {
            throw new RuntimeException('Contractor and quote documents exist. Remove them before rolling back, or their owners would be lost.');
        }

        Schema::table('attachments', function (Blueprint $table): void {
            $table->dropForeign(['quote_id', 'quote_version_id']);
            $table->dropForeign(['property_id', 'quote_id']);
            $table->dropForeign(['property_id', 'contractor_id']);
            $table->dropIndex(['property_id', 'created_at']);
            $table->dropIndex(['property_id', 'quote_id', 'quote_version_id']);
            $table->dropIndex(['property_id', 'contractor_id', 'created_at']);
            $table->dropColumn(['contractor_id', 'quote_id', 'quote_version_id']);
            $table->unsignedBigInteger('project_id')->nullable(false)->change();
        });

        Schema::table('quotes', function (Blueprint $table): void {
            $table->dropUnique(['property_id', 'id']);
        });
    }
};
