<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->unique(['property_id', 'id']);
        });

        Schema::table('property_user', function (Blueprint $table): void {
            $table->unique(['property_id', 'id']);
        });

        Schema::create('task_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id');
            $table->foreignId('task_id')->unique();
            $table->foreignId('membership_id');
            $table->foreign(['property_id', 'task_id'])->references(['property_id', 'id'])->on('tasks')->cascadeOnDelete();
            $table->foreign(['property_id', 'membership_id'])->references(['property_id', 'id'])->on('property_user')->cascadeOnDelete();
            $table->index(['property_id', 'membership_id']);
        });

        DB::table('task_assignments')->insertUsing(
            ['property_id', 'task_id', 'membership_id'],
            DB::table('tasks')->join('property_user', function ($join): void {
                $join->on('property_user.id', '=', 'tasks.assignee_membership_id')
                    ->on('property_user.property_id', '=', 'tasks.property_id');
            })->select('tasks.property_id', 'tasks.id', 'tasks.assignee_membership_id'),
        );

        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropForeign(['assignee_membership_id']);
            $table->dropIndex(['assignee_membership_id']);
            $table->dropColumn('assignee_membership_id');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->foreignId('assignee_membership_id')->nullable()->constrained('property_user')->nullOnDelete();
            $table->index('assignee_membership_id');
        });

        DB::table('tasks')->update([
            'assignee_membership_id' => DB::table('task_assignments')
                ->select('membership_id')->whereColumn('task_id', 'tasks.id'),
        ]);

        Schema::dropIfExists('task_assignments');

        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropUnique(['property_id', 'id']);
        });
        Schema::table('property_user', function (Blueprint $table): void {
            $table->dropUnique(['property_id', 'id']);
        });
    }
};
