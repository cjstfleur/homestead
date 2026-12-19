<?php

use App\Enums\Coverage;
use App\Enums\Currency;
use App\Models\Contractor;
use App\Models\Project;
use App\Models\Property;
use App\Models\Quote;
use App\Models\QuoteVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * A member's USD property whose project has two priced quotes from different contractors.
 *
 * @return array{0: User, 1: Property, 2: Project, 3: Quote, 4: Quote}
 */
function comparisonSetup(): array
{
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create(['currency' => Currency::Usd]);
    $project = Project::factory()->for($property)->create(['title' => 'Bathroom remodel']);
    $tile = Quote::factory()->for($project)->priced(845000, [
        'received_on' => '2026-12-03',
        'expires_on' => '2027-01-31',
        'estimated_duration' => '3 weeks',
        'estimated_start_on' => '2027-02-15',
        'deposit_terms' => '25% on booking',
        'payment_terms' => 'Balance on completion',
        'warranty' => '2 years labour',
        'scope' => 'Remove and retile floor',
        'exclusions' => 'Permit',
        'materials' => Coverage::Included,
        'permits' => Coverage::Excluded,
        'disposal' => Coverage::Included,
    ])->create([
        'property_id' => $property->id,
        'contractor_id' => Contractor::factory()->for($property)->create(['business_name' => 'Cedar Tile'])->id,
        'title' => 'A: tile and fixtures',
        'notes' => 'Can start early.',
    ]);
    $bath = Quote::factory()->for($project)->priced(1020000, [
        'received_on' => '2026-12-04',
    ])->create([
        'property_id' => $property->id,
        'contractor_id' => Contractor::factory()->for($property)->create(['business_name' => 'Birch Baths'])->id,
        'title' => 'B: full remodel',
    ]);

    return [$user, $property, $project, $tile, $bath];
}

function compareUrl(Property $property, Project $project, mixed $versions = null): string
{
    return route('properties.projects.quotes.compare', [$property, $project, ...($versions === null ? [] : ['versions' => $versions])]);
}

it('shows two eligible versions in identifiable columns with every standard row', function () {
    [$user, $property, $project, $tile, $bath] = comparisonSetup();

    $response = $this->actingAs($user)->get(compareUrl($property, $project, [$bath->current_version_id, $tile->current_version_id]));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('quotes/Compare')
        ->where('error', null)
        ->where('selected', [$bath->current_version_id, $tile->current_version_id])
        ->where('comparison.currency', 'USD')
        ->has('comparison.columns', 2)
        ->where('comparison.columns.0', [
            'id' => $tile->current_version_id,
            'version' => 1,
            'current' => true,
            'lowest' => true,
            'amount' => '8450.00',
            'currency' => 'USD',
            'quote' => ['id' => $tile->id, 'title' => 'A: tile and fixtures', 'status_label' => 'Received', 'notes' => 'Can start early.'],
            'contractor' => 'Cedar Tile',
            'received_on' => '2026-12-03',
            'expires_on' => '2027-01-31',
            'estimated_duration' => '3 weeks',
            'estimated_start_on' => '2027-02-15',
            'deposit_terms' => '25% on booking',
            'payment_terms' => 'Balance on completion',
            'warranty' => '2 years labour',
            'scope' => 'Remove and retile floor',
            'exclusions' => 'Permit',
            'coverage' => [
                ['cost' => 'materials', 'label' => 'Materials', 'value' => 'included', 'value_label' => 'Included'],
                ['cost' => 'permits', 'label' => 'Permits', 'value' => 'excluded', 'value_label' => 'Excluded'],
                ['cost' => 'disposal', 'label' => 'Disposal', 'value' => 'included', 'value_label' => 'Included'],
            ],
            'criteria' => [],
        ])
        ->where('comparison.columns.1.contractor', 'Birch Baths')
        ->where('comparison.columns.1.amount', '10200.00')
        ->where('comparison.columns.1.lowest', false)
        ->where('comparison.columns.1.estimated_duration', null)
        ->where('comparison.columns.1.coverage', fn ($coverage) => collect($coverage)->pluck('value_label', 'cost')->all() === [
            'materials' => 'Unknown', 'permits' => 'Unknown', 'disposal' => 'Unknown',
        ]));
});

it('offers every version of priced quotes in the project and no unpriced requests', function () {
    [$user, $property, $project, $tile, $bath] = comparisonSetup();
    Quote::factory()->for($project)->create(['property_id' => $property->id, 'title' => 'C: still waiting']);
    $tile->recordVersion(['amount_minor' => 830000, 'currency' => Currency::Usd, 'received_on' => '2026-12-10']);

    $response = $this->actingAs($user)->get(compareUrl($property, $project));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('quotes/Compare')
        ->where('comparison', null)
        ->where('error', null)
        ->where('selected', [])
        ->where('options', fn ($options) => collect($options)->map(fn (array $option): array => [
            $option['quote']['title'], array_column($option['versions'], 'version'), array_column($option['versions'], 'current'),
        ])->all() === [
            ['A: tile and fixtures', [2, 1], [true, false]],
            ['B: full remodel', [1], [true]],
        ]));
});

it('compares a historical version with its revision and keeps the original standard values', function () {
    [$user, $property, $project, $tile] = comparisonSetup();
    $original = $tile->currentVersion;

    $this->actingAs($user)->post(route('properties.projects.quotes.versions.store', [$property, $project, $tile]), [
        'base_version' => 1,
        'amount' => '8300',
        'currency' => 'USD',
        'received_on' => '2026-12-10',
        'estimated_duration' => '2 weeks',
        'warranty' => '5 years labour',
        'exclusions' => 'Permit, disposal',
        'materials' => 'included',
        'permits' => 'excluded',
        'disposal' => 'excluded',
    ])->assertSessionHasNoErrors();
    $revision = $tile->refresh()->currentVersion;

    $response = $this->get(compareUrl($property, $project, [$original->id, $revision->id]));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('error', null)
        ->where('comparison.columns.0.id', $revision->id)
        ->where('comparison.columns.0.version', 2)
        ->where('comparison.columns.0.current', true)
        ->where('comparison.columns.0.lowest', true)
        ->where('comparison.columns.0.warranty', '5 years labour')
        ->where('comparison.columns.0.coverage.2.value', 'excluded')
        ->where('comparison.columns.1.id', $original->id)
        ->where('comparison.columns.1.version', 1)
        ->where('comparison.columns.1.current', false)
        ->where('comparison.columns.1.lowest', false)
        ->where('comparison.columns.1.amount', '8450.00')
        ->where('comparison.columns.1.estimated_duration', '3 weeks')
        ->where('comparison.columns.1.warranty', '2 years labour')
        ->where('comparison.columns.1.exclusions', 'Permit')
        ->where('comparison.columns.1.coverage.2.value', 'included'));
});

it('marks every version that shares the lowest quoted price', function () {
    [$user, $property, $project, $tile, $bath] = comparisonSetup();
    $tied = Quote::factory()->for($project)->priced(845000)->create(['property_id' => $property->id, 'title' => 'C: tiled again']);

    $response = $this->actingAs($user)->get(compareUrl($property, $project, [$tile->current_version_id, $bath->current_version_id, $tied->current_version_id]));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('comparison.columns', fn ($columns) => collect($columns)->pluck('lowest', 'contractor')->all() === [
            'Cedar Tile' => true, 'Birch Baths' => false, $tied->contractor->business_name => true,
        ]));
});

it('compares any number of eligible versions', function () {
    [$user, $property, $project, $tile, $bath] = comparisonSetup();
    $revisions = collect(range(1, 9))->map(fn (int $step) => $tile->recordVersion([
        'amount_minor' => 845000 - $step * 1000, 'currency' => Currency::Usd, 'received_on' => '2026-12-1'.($step - 1),
    ])->id);
    $versions = [$bath->current_version_id, $tile->versions()->where('version', 1)->value('id'), ...$revisions];

    $response = $this->actingAs($user)->get(compareUrl($property, $project, $versions));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('error', null)
        ->has('comparison.columns', 11)
        ->where('comparison.columns.0.version', 10)
        ->where('comparison.columns.0.lowest', true)
        ->where('comparison.columns.0.amount', '8360.00')
        ->where('comparison.columns.10.contractor', 'Birch Baths'));
});

it('returns no comparison data for an ineligible selection', function (Closure $versions, string $error) {
    [$user, $property, $project, $tile, $bath] = comparisonSetup();

    $response = $this->actingAs($user)->get(compareUrl($property, $project, $versions($property, $project, $tile, $bath)));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('quotes/Compare')
        ->where('error', $error)
        ->where('comparison', null));
})->with([
    'one version' => [fn (Property $property, Project $project, Quote $tile) => [$tile->current_version_id], 'Select at least two versions to compare.'],
    'not a list' => [fn (Property $property, Project $project, Quote $tile) => (string) $tile->current_version_id, 'Select at least two versions to compare.'],
    'the same version twice' => [fn (Property $property, Project $project, Quote $tile) => [$tile->current_version_id, $tile->current_version_id], 'Select at least two different versions to compare.'],
    'a non-numeric id' => [fn (Property $property, Project $project, Quote $tile) => [$tile->current_version_id, 'latest'], 'Select versions of this project’s priced quotes.'],
    'an unknown id' => [fn (Property $property, Project $project, Quote $tile) => [$tile->current_version_id, 999999], 'Select versions of this project’s priced quotes. Quote requests without a price cannot be compared.'],
    'another project of the property' => [
        fn (Property $property, Project $project, Quote $tile) => [$tile->current_version_id, Quote::factory()->for(Project::factory()->for($property))->priced()->create()->current_version_id],
        'Select versions of this project’s priced quotes. Quote requests without a price cannot be compared.',
    ],
    'another property' => [
        fn (Property $property, Project $project, Quote $tile) => [$tile->current_version_id, Quote::factory()->priced()->create()->current_version_id],
        'Select versions of this project’s priced quotes. Quote requests without a price cannot be compared.',
    ],
    'mixed currencies' => [
        fn (Property $property, Project $project, Quote $tile) => [$tile->current_version_id, $tile->recordVersion(['amount_minor' => 700000, 'currency' => Currency::Cad, 'received_on' => '2026-12-10'])->id],
        'Select versions in one currency. Versions in CAD, USD cannot be compared without conversion.',
    ],
]);

it('keeps archived projects comparable', function () {
    [$user, $property, $project, $tile, $bath] = comparisonSetup();
    $project->forceFill(['archived_at' => now()])->save();

    $response = $this->actingAs($user)->get(compareUrl($property, $project, [$tile->current_version_id, $bath->current_version_id]));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('project.archived', true)
        ->has('comparison.columns', 2));
});

it('does not reveal projects of other properties', function () {
    [$user, $property, $project, $tile, $bath] = comparisonSetup();
    $foreignProperty = Property::factory()->withMember($user)->create();

    $response = $this->actingAs($user)->get(compareUrl($foreignProperty, $project, [$tile->current_version_id, $bath->current_version_id]));

    $response->assertNotFound();
});

it('denies a copied comparison URL after membership is revoked', function () {
    [$user, $property, $project, $tile, $bath] = comparisonSetup();
    $url = compareUrl($property, $project, [$tile->current_version_id, $bath->current_version_id]);
    $this->actingAs($user)->get($url)->assertOk();
    $property->users()->detach($user);

    $response = $this->get($url);

    $response->assertNotFound();
});

it('sends guests to log in', function () {
    [, $property, $project, $tile, $bath] = comparisonSetup();

    $response = $this->get(compareUrl($property, $project, [$tile->current_version_id, $bath->current_version_id]));

    $response->assertRedirect(route('login'));
});

it('records versions from before coverage existed as Unknown and rolls the migration back', function () {
    $version = QuoteVersion::factory()->create();

    expect($version->fresh()->coverage())->toBe(['materials' => Coverage::Unknown, 'permits' => Coverage::Unknown, 'disposal' => Coverage::Unknown]);

    // The comparison criteria migration runs after it.
    $this->artisan('migrate:rollback', ['--step' => 2])->assertSuccessful();
    expect(DB::getSchemaBuilder()->hasColumn('quote_versions', 'materials'))->toBeFalse()
        ->and(QuoteVersion::query()->count())->toBe(1);

    $this->artisan('migrate')->assertSuccessful();
    expect(DB::table('quote_versions')->sole(['materials', 'permits', 'disposal']))->toEqual((object) ['materials' => 'unknown', 'permits' => 'unknown', 'disposal' => 'unknown']);
});
