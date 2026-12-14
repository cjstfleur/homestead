<?php

namespace Database\Seeders;

use App\Enums\TaskPriority;
use App\Models\User;
use Illuminate\Database\Seeder;

class TaskSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ProjectSeeder::class);

        $owner = User::query()->where('email', 'test@example.com')->firstOrFail();
        $property = $owner->properties()->where('name', 'Demo home')->sole();
        $project = $property->projects()->where('title', 'Kitchen refresh')->sole();

        $property->tasks()->firstOrCreate(['title' => 'Replace the furnace filter']);
        $property->tasks()->firstOrCreate(['title' => 'Measure the cabinet doors'], [
            'project_id' => $project->id,
            'room_id' => $project->room_id,
            'priority' => TaskPriority::High,
            'due_date' => now($property->timezone)->toDateString(),
        ]);
    }
}
