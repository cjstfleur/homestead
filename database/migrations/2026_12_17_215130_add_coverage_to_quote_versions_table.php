<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether each recorded estimate covers materials, permits and disposal.
 * Versions recorded before this column existed did not say, so they are Unknown.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_versions', function (Blueprint $table): void {
            $table->string('materials')->default('unknown');
            $table->string('permits')->default('unknown');
            $table->string('disposal')->default('unknown');
        });
    }

    public function down(): void
    {
        Schema::table('quote_versions', function (Blueprint $table): void {
            $table->dropColumn(['materials', 'permits', 'disposal']);
        });
    }
};
