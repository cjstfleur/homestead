<?php

namespace Database\Seeders;

use App\Enums\Currency;
use App\Enums\PropertyRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ContractorSeeder extends Seeder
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

            $property->contractors()->firstOrCreate(['business_name' => 'Cedar Ridge Electric'], [
                'contact_name' => 'Alex Rivera',
                'trade' => 'Electrical',
                'license_details' => 'Residential electrical license',
                'license_verified_on' => today()->toDateString(),
            ]);
            $property->contractors()->firstOrCreate(['business_name' => 'Maple Plumbing'], [
                'trade' => 'Plumbing',
            ]);
        });
    }
}
