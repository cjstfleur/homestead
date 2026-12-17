<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Itemized lines of one quote version, in the version's currency.
        Schema::create('quote_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quote_version_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('quantity_thousandths')->nullable();
            $table->unsignedBigInteger('unit_cost_minor')->nullable();
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->boolean('amount_calculated')->default(false);
            $table->timestamps();
            $table->unique(['quote_version_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_items');
    }
};
