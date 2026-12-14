<?php

namespace Database\Seeders;

use App\Enums\Currency;
use App\Enums\PropertyRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RoomSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::query()->where('email', 'test@example.com')->firstOrFail();

        DB::transaction(function () use ($user): void {
            $property = $user->properties()
                ->wherePivot('role', PropertyRole::Owner)
                ->firstOrCreate(['name' => 'Demo home'], [
                    'timezone' => 'UTC',
                    'currency' => Currency::Usd,
                ], ['role' => PropertyRole::Owner]);

            foreach (['Kitchen', 'Garage', 'Back patio'] as $name) {
                $property->rooms()->firstOrCreate(['name' => $name]);
            }
        });
    }
}
