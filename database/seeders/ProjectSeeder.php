<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class ProjectSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RoomSeeder::class);

        $property = User::query()->where('email', 'test@example.com')->firstOrFail()
            ->properties()->where('name', 'Demo home')->sole();

        $property->projects()->firstOrCreate(['title' => 'Kitchen refresh'], [
            'room_id' => $property->rooms()->active()->where('name', 'Kitchen')->first()?->id,
            'scope' => 'Paint the cabinets and replace the hardware.',
            'budget_minor' => 75000,
            'currency' => $property->currency,
        ]);
    }
}
