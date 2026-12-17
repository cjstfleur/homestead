<?php

namespace Database\Seeders;

use App\Enums\QuoteStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class QuoteSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([ContractorSeeder::class, ProjectSeeder::class]);

        $property = User::query()->where('email', 'test@example.com')->firstOrFail()
            ->properties()->where('name', 'Demo home')->sole();
        $kitchen = $property->projects()->where('title', 'Kitchen refresh')->sole();
        $electrician = $property->contractors()->where('business_name', 'Cedar Ridge Electric')->sole();
        $plumber = $property->contractors()->where('business_name', 'Maple Plumbing')->sole();

        DB::transaction(function () use ($property, $kitchen, $electrician, $plumber): void {
            $request = $kitchen->quotes()->firstOrNew(['title' => 'Under-cabinet lighting']);
            $request->forceFill([
                'property_id' => $property->id,
                'contractor_id' => $electrician->id,
                'requested_on' => today()->subDays(3)->toDateString(),
            ])->save();

            $priced = $kitchen->quotes()->firstOrNew(['title' => 'Sink and faucet replacement']);

            if ($priced->exists) {
                return;
            }

            $priced->forceFill([
                'property_id' => $property->id,
                'contractor_id' => $plumber->id,
                'status' => QuoteStatus::Received,
                'requested_on' => today()->subDays(10)->toDateString(),
            ])->save();
            $version = $priced->versions()->create([
                'version' => 1,
                'amount_minor' => 84500,
                'currency' => $property->currency,
                'received_on' => today()->subDays(7)->toDateString(),
                'expires_on' => today()->addDays(5)->toDateString(),
                'estimated_duration' => '1 day',
                'payment_terms' => 'Due on completion',
                'scope' => 'Replace sink, faucet and supply lines.',
                'exclusions' => 'Countertop repairs',
            ]);
            $priced->forceFill(['current_version_id' => $version->id])->save();
        });
    }
}
