<?php

use App\Enums\Currency;
use App\Enums\QuoteStatus;
use App\Models\Contractor;
use App\Models\Project;
use App\Models\Property;
use App\Models\Quote;
use App\Models\QuoteAcceptance;
use App\Models\QuoteVersion;
use App\Models\User;
use App\Models\WorkPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * A member's USD property with a bathroom project.
 *
 * @return array{0: User, 1: Property, 2: Project}
 */
function acceptanceSetup(): array
{
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create(['currency' => Currency::Usd, 'timezone' => 'UTC']);
    $project = Project::factory()->for($property)->create(['title' => 'Bathroom remodel']);

    return [$user, $property, $project];
}

/**
 * A priced quote for the project from a new contractor, with version 1 current.
 *
 * @param  array<string, mixed>  $version
 */
function quoteFrom(Project $project, string $contractor, int $amountMinor, array $version = [], string $title = 'Estimate'): Quote
{
    return Quote::factory()->for($project)->priced($amountMinor, $version)->create([
        'property_id' => $project->property_id,
        'contractor_id' => Contractor::factory()->for($project->property)->create(['business_name' => $contractor])->id,
        'title' => $title,
    ]);
}

function acceptRoute(Quote $quote, ?QuoteVersion $version = null): string
{
    return route('properties.projects.quotes.versions.acceptances.store', [
        $quote->property_id, $quote->project_id, $quote, $version ?? $quote->fresh()->currentVersion,
    ]);
}

function reviseQuote(Quote $quote, int $amountMinor): QuoteVersion
{
    return DB::transaction(fn () => $quote->recordVersion([
        'amount_minor' => $amountMinor,
        'currency' => $quote->currentVersion->currency,
        'received_on' => $quote->currentVersion->received_on,
    ]));
}

it('accepts a specific version with its timestamp and reports the commitment without recording a payment', function () {
    $this->travelTo('2026-12-17 15:30:00 UTC');
    [$user, $property, $project] = acceptanceSetup();
    $quote = quoteFrom($project, 'Cedar Tile', 845000, title: 'Tile and fixtures');
    $version = $quote->currentVersion;
    $detail = route('properties.projects.quotes.show', [$property, $project, $quote]);

    $this->actingAs($user)
        ->post(acceptRoute($quote), ['work_package_name' => 'Tiling'])
        ->assertRedirect($detail)
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Version 1 accepted for Tiling.');

    $package = WorkPackage::query()->sole();
    $acceptance = QuoteAcceptance::query()->sole();
    expect($package->name)->toBe('Tiling')
        ->and($package->property_id)->toBe($property->id)
        ->and($package->current_acceptance_id)->toBe($acceptance->id)
        ->and($acceptance->quote_version_id)->toBe($version->id)
        ->and($acceptance->accepted_at->toIso8601String())->toBe('2026-12-17T15:30:00+00:00')
        ->and($quote->fresh()->status)->toBe(QuoteStatus::Accepted)
        ->and($version->fresh()->toArray())->toBe($version->toArray());

    $this->get($detail)->assertInertia(fn (Assert $page) => $page
        ->component('quotes/Show')
        ->where('quote.status', 'accepted')
        ->has('acceptance.acceptances', 1)
        ->where('acceptance.acceptances.0.current', true)
        ->where('acceptance.acceptances.0.accepted_at', '2026-12-17T15:30:00+00:00')
        ->where('acceptance.acceptances.0.version.version', 1)
        ->where('acceptance.acceptances.0.work_package.name', 'Tiling'));

    $this->get(route('properties.projects.show', [$property, $project]))->assertInertia(fn (Assert $page) => $page
        ->where('commitments.totals', [['currency' => 'USD', 'amount' => '8450.00', 'packages' => 1]])
        ->where('commitments.packages.0.name', 'Tiling')
        ->where('commitments.packages.0.commitment.quote.contractor', 'Cedar Tile')
        ->where('commitments.packages.0.commitment.version.amount', '8450.00'));
});

it('accepts quotes for two distinct work packages and totals both per currency', function () {
    [$user, $property, $project] = acceptanceSetup();
    $tile = quoteFrom($project, 'Cedar Tile', 845000);
    $plumbing = quoteFrom($project, 'Pipe Pros', 320050);
    $vanity = quoteFrom($project, 'Maple Joinery', 150000, ['currency' => Currency::Cad]);
    $unaccepted = quoteFrom($project, 'Other Tile', 990000);

    $this->actingAs($user);
    $this->post(acceptRoute($tile), ['work_package_name' => 'Tiling'])->assertSessionHasNoErrors();
    $this->post(acceptRoute($plumbing), ['work_package_name' => 'Plumbing'])->assertSessionHasNoErrors();
    $this->post(acceptRoute($vanity), ['work_package_name' => 'Vanity'])->assertSessionHasNoErrors();

    expect(WorkPackage::query()->whereNotNull('current_acceptance_id')->count())->toBe(3)
        ->and($unaccepted->fresh()->status)->toBe(QuoteStatus::Received);
    $this->get(route('properties.projects.show', [$property, $project]))->assertInertia(fn (Assert $page) => $page
        ->where('commitments.totals', [
            ['currency' => 'CAD', 'amount' => '1500.00', 'packages' => 1],
            ['currency' => 'USD', 'amount' => '11650.50', 'packages' => 2],
        ])
        ->where('commitments.packages', fn ($packages) => collect($packages)->pluck('name')->all() === ['Plumbing', 'Tiling', 'Vanity']));
});

it('warns about an overlapping commitment and replaces it only when confirmed', function () {
    [$user, $property, $project] = acceptanceSetup();
    $first = quoteFrom($project, 'Cedar Tile', 845000);
    $competing = quoteFrom($project, 'Stone Works', 790000);
    $this->actingAs($user)->post(acceptRoute($first), ['work_package_name' => 'Tiling']);
    $package = WorkPackage::query()->sole();
    $original = $package->current_acceptance_id;

    $this->post(acceptRoute($competing), ['work_package_id' => $package->id])
        ->assertSessionHasErrors(['replaces_acceptance_id' => 'Tiling already has a commitment: Cedar Tile, version 1, USD 8450.00. Confirm replacing it to accept this version.']);
    $this->post(acceptRoute($competing), ['work_package_id' => $package->id, 'replaces_acceptance_id' => $original + 100])
        ->assertSessionHasErrors('replaces_acceptance_id');

    expect(QuoteAcceptance::query()->count())->toBe(1)
        ->and($package->fresh()->current_acceptance_id)->toBe($original)
        ->and($competing->fresh()->status)->toBe(QuoteStatus::Received);

    $this->post(acceptRoute($competing), ['work_package_id' => $package->id, 'replaces_acceptance_id' => $original])
        ->assertSessionHasNoErrors();

    $replacement = $package->fresh()->current_acceptance_id;
    expect($replacement)->not->toBe($original)
        ->and(QuoteAcceptance::query()->pluck('quote_id')->all())->toBe([$first->id, $competing->id]);
    $this->get(route('properties.projects.show', [$property, $project]))->assertInertia(fn (Assert $page) => $page
        ->where('commitments.totals', [['currency' => 'USD', 'amount' => '7900.00', 'packages' => 1]])
        ->where('commitments.acceptances.0.id', $replacement)
        ->where('commitments.acceptances.0.current', true)
        ->where('commitments.acceptances.1.id', $original)
        ->where('commitments.acceptances.1.current', false)
        ->where('commitments.acceptances.1.replaced_at', fn (?string $at) => $at !== null));
    $this->get(route('properties.projects.quotes.show', [$property, $project, $first]))->assertInertia(fn (Assert $page) => $page
        ->has('acceptance.acceptances', 1)
        ->where('acceptance.acceptances.0.current', false)
        ->where('acceptance.packages.0.commitment.quote.id', $competing->id));
});

it('keeps an acceptance after a revision, which needs its own confirmed acceptance', function () {
    [$user, $property, $project] = acceptanceSetup();
    $quote = quoteFrom($project, 'Cedar Tile', 845000);
    $original = $quote->currentVersion;
    $this->actingAs($user)->post(acceptRoute($quote), ['work_package_name' => 'Tiling']);
    $package = WorkPackage::query()->sole();
    $firstAcceptance = $package->current_acceptance_id;

    $this->post(route('properties.projects.quotes.versions.store', [$property, $project, $quote]), [
        'base_version' => 1, 'amount' => '9000', 'currency' => 'USD', 'received_on' => $original->received_on,
    ])->assertSessionHasNoErrors();

    $revision = $quote->fresh()->currentVersion;
    expect($revision->version)->toBe(2)
        ->and($quote->fresh()->status)->toBe(QuoteStatus::Accepted)
        ->and($package->fresh()->currentAcceptance->quote_version_id)->toBe($original->id);
    $this->get(route('properties.projects.quotes.versions.show', [$property, $project, $quote, $original]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('quote.estimate.amount', '8450.00')
            ->where('acceptance.acceptances.0.version.id', $original->id)
            ->where('acceptance.acceptances.0.current', true));
    $this->get(route('properties.projects.show', [$property, $project]))
        ->assertInertia(fn (Assert $page) => $page->where('commitments.totals.0.amount', '8450.00'));

    $this->post(acceptRoute($quote), ['work_package_id' => $package->id])
        ->assertSessionHasErrors(['replaces_acceptance_id' => 'Tiling already has a commitment: Cedar Tile, version 1, USD 8450.00. Confirm replacing it to accept this version.']);
    $this->post(acceptRoute($quote), ['work_package_id' => $package->id, 'replaces_acceptance_id' => $firstAcceptance])
        ->assertSessionHasNoErrors();

    expect($package->fresh()->currentAcceptance->quote_version_id)->toBe($revision->id)
        ->and(QuoteAcceptance::query()->pluck('quote_version_id')->all())->toBe([$original->id, $revision->id]);
    $this->get(route('properties.projects.show', [$property, $project]))
        ->assertInertia(fn (Assert $page) => $page->where('commitments.totals', [['currency' => 'USD', 'amount' => '9000.00', 'packages' => 1]]));
});

it('treats a repeated acceptance as already recorded', function (bool $existingPackage) {
    [$user, $property, $project] = acceptanceSetup();
    $quote = quoteFrom($project, 'Cedar Tile', 845000);
    $this->actingAs($user)->post(acceptRoute($quote), ['work_package_name' => 'Tiling'])->assertSessionHasNoErrors();
    $package = WorkPackage::query()->sole();
    $repeat = $existingPackage
        ? ['work_package_id' => $package->id, 'replaces_acceptance_id' => $package->current_acceptance_id]
        : ['work_package_name' => 'tiling'];

    $this->post(acceptRoute($quote), $repeat)
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Version 1 is already accepted for Tiling.');

    expect(QuoteAcceptance::query()->count())->toBe(1)
        ->and(WorkPackage::query()->count())->toBe(1);
})->with(['existing package' => true, 'retried new package name' => false]);

it('records a fresh acceptance when a replaced quote is accepted again', function () {
    [$user, $property, $project] = acceptanceSetup();
    $first = quoteFrom($project, 'Cedar Tile', 845000);
    $second = quoteFrom($project, 'Stone Works', 790000);
    $this->actingAs($user)->post(acceptRoute($first), ['work_package_name' => 'Tiling']);
    $package = WorkPackage::query()->sole();
    $this->post(acceptRoute($second), ['work_package_id' => $package->id, 'replaces_acceptance_id' => $package->current_acceptance_id]);

    $this->post(acceptRoute($first), ['work_package_id' => $package->id, 'replaces_acceptance_id' => $package->fresh()->current_acceptance_id])
        ->assertSessionHasNoErrors();

    expect(QuoteAcceptance::query()->orderBy('id')->pluck('quote_id')->all())->toBe([$first->id, $second->id, $first->id])
        ->and($package->fresh()->currentAcceptance->quote_id)->toBe($first->id);
});

it('accepts an expired estimate and keeps the acceptance after the validity date', function () {
    $this->travelTo('2026-12-17 12:00:00 UTC');
    [$user, $property, $project] = acceptanceSetup();
    $quote = quoteFrom($project, 'Cedar Tile', 845000, ['received_on' => '2026-11-01', 'expires_on' => '2026-12-01']);
    $detail = route('properties.projects.quotes.show', [$property, $project, $quote]);

    $this->actingAs($user)->get($detail)->assertInertia(fn (Assert $page) => $page
        ->where('quote.expiry', 'expired')
        ->where('acceptance.expired', true));
    $this->post(acceptRoute($quote), ['work_package_name' => 'Tiling'])->assertSessionHasNoErrors();

    $this->get($detail)->assertInertia(fn (Assert $page) => $page
        ->where('quote.status', 'accepted')
        ->where('quote.expiry', null)
        ->where('acceptance.acceptances.0.current', true));
    $this->get(route('properties.projects.show', [$property, $project]))
        ->assertInertia(fn (Assert $page) => $page->where('commitments.totals.0.amount', '8450.00'));
});

it('accepts only the current version of a quote that is still in play', function () {
    [$user, $property, $project] = acceptanceSetup();
    $quote = quoteFrom($project, 'Cedar Tile', 845000);
    $original = $quote->currentVersion;
    reviseQuote($quote, 900000);
    $declined = quoteFrom($project, 'Stone Works', 790000);
    $declined->update(['status' => QuoteStatus::Declined]);
    $withdrawn = quoteFrom($project, 'Clay Co', 700000);
    $withdrawn->update(['status' => QuoteStatus::Withdrawn]);

    $this->actingAs($user);
    $this->post(acceptRoute($quote, $original), ['work_package_name' => 'Tiling'])
        ->assertSessionHasErrors(['version' => 'Version 1 is not the current estimate. Review version 2, then accept it.']);
    $this->post(acceptRoute($declined), ['work_package_name' => 'Tiling'])
        ->assertSessionHasErrors(['version' => 'This quote is declined. Change its status before accepting it.']);
    $this->post(acceptRoute($withdrawn), ['work_package_name' => 'Tiling'])
        ->assertSessionHasErrors(['version' => 'This quote is withdrawn. Change its status before accepting it.']);

    expect(QuoteAcceptance::query()->count())->toBe(0)
        ->and(WorkPackage::query()->count())->toBe(0);
});

it('validates the work package choice', function () {
    [$user, $property, $project] = acceptanceSetup();
    $quote = quoteFrom($project, 'Cedar Tile', 845000);
    $other = quoteFrom($project, 'Stone Works', 790000);
    $foreignPackage = WorkPackage::factory()->create();
    $this->actingAs($user)->post(acceptRoute($quote), ['work_package_name' => 'Tiling']);
    $tiling = WorkPackage::query()->where('name', 'Tiling')->sole();

    $this->post(acceptRoute($other), [])
        ->assertSessionHasErrors(['work_package_name' => 'Choose a work package or name a new one.']);
    $this->post(acceptRoute($other), ['work_package_name' => str_repeat('a', 121)])
        ->assertSessionHasErrors('work_package_name');
    $this->post(acceptRoute($other), ['work_package_name' => 'TILING'])
        ->assertSessionHasErrors(['work_package_name' => 'A work package named Tiling already exists. Choose it from the list.']);
    $this->post(acceptRoute($other), ['work_package_id' => $foreignPackage->id])
        ->assertSessionHasErrors(['work_package_id' => 'Choose a work package in this project.']);
    reviseQuote($quote, 800000);
    $this->post(acceptRoute($quote), ['work_package_name' => 'Grout'])
        ->assertSessionHasErrors(['work_package_id' => 'This quote is already the commitment for Tiling. Accept its versions for that work package.']);

    expect(QuoteAcceptance::query()->count())->toBe(1)
        ->and($project->workPackages()->pluck('name')->all())->toBe(['Tiling'])
        ->and($tiling->fresh()->currentAcceptance->quote_id)->toBe($quote->id);
});

it('keeps Accepted for the acceptance workflow and for quotes with a current commitment', function () {
    [$user, $property, $project] = acceptanceSetup();
    $quote = quoteFrom($project, 'Cedar Tile', 845000, title: 'Tile');
    $other = quoteFrom($project, 'Stone Works', 790000, title: 'Stone');
    $fields = fn (Quote $quote, string $status) => [
        'title' => $quote->title, 'contractor_id' => $quote->contractor_id, 'status' => $status,
    ];

    $this->actingAs($user);
    $this->get(route('properties.projects.quotes.edit', [$property, $project, $other]))->assertInertia(fn (Assert $page) => $page
        ->where('statuses', fn ($statuses) => ! collect($statuses)->contains('value', 'accepted')));
    $this->patch(route('properties.projects.quotes.update', [$property, $project, $other]), $fields($other, 'accepted'))
        ->assertSessionHasErrors(['status' => 'Accept a priced version from the quote page to mark the quote accepted.']);
    $this->post(route('properties.projects.quotes.store', [$property, $project]), [...$fields($other, 'accepted'), 'title' => 'New'])
        ->assertSessionHasErrors(['status' => 'Accept a priced version from the quote page to mark the quote accepted.']);
    $this->post(acceptRoute($quote), ['work_package_name' => 'Tiling']);
    $this->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), $fields($quote, 'declined'))
        ->assertSessionHasErrors(['status' => 'This quote is the current commitment for Tiling, so it stays accepted.']);
    $this->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), [...$fields($quote, 'accepted'), 'title' => 'Tile work'])
        ->assertSessionHasNoErrors();

    expect($quote->fresh()->only('title', 'status'))->toBe(['title' => 'Tile work', 'status' => QuoteStatus::Accepted])
        ->and($other->fresh()->status)->toBe(QuoteStatus::Received)
        ->and(Quote::query()->count())->toBe(2);
});

it('lets a replaced quote leave Accepted', function () {
    [$user, $property, $project] = acceptanceSetup();
    $first = quoteFrom($project, 'Cedar Tile', 845000);
    $second = quoteFrom($project, 'Stone Works', 790000);
    $this->actingAs($user)->post(acceptRoute($first), ['work_package_name' => 'Tiling']);
    $package = WorkPackage::query()->sole();
    $this->post(acceptRoute($second), ['work_package_id' => $package->id, 'replaces_acceptance_id' => $package->current_acceptance_id]);

    $this->patch(route('properties.projects.quotes.update', [$property, $project, $first]), [
        'title' => $first->title, 'contractor_id' => $first->contractor_id, 'status' => 'declined',
    ])->assertSessionHasNoErrors();

    expect($first->fresh()->status)->toBe(QuoteStatus::Declined)
        ->and($first->acceptances()->count())->toBe(1);
});

it('refuses acceptances in archived projects', function () {
    [$user, $property, $project] = acceptanceSetup();
    $quote = quoteFrom($project, 'Cedar Tile', 845000);
    $project->forceFill(['archived_at' => now()])->save();

    $this->actingAs($user)->post(acceptRoute($quote), ['work_package_name' => 'Tiling'])
        ->assertSessionHasErrors(['version' => 'This project has been archived. Its quotes are read-only.']);

    expect(QuoteAcceptance::query()->count())->toBe(0)
        ->and(WorkPackage::query()->count())->toBe(0);
});

it('does not accept versions of other quotes, projects or properties', function () {
    [$user, $property, $project] = acceptanceSetup();
    $quote = quoteFrom($project, 'Cedar Tile', 845000);
    $unpriced = Quote::factory()->for($project)->create(['property_id' => $property->id]);
    $otherProject = Project::factory()->for($property)->create();
    $foreign = Quote::factory()->priced()->create();
    $store = fn (array $parameters) => route('properties.projects.quotes.versions.acceptances.store', $parameters);

    $this->actingAs($user);
    $this->post($store([$property, $project, $unpriced, $quote->current_version_id]), ['work_package_name' => 'Tiling'])->assertNotFound();
    $this->post($store([$property, $otherProject, $quote, $quote->current_version_id]), ['work_package_name' => 'Tiling'])->assertNotFound();
    $this->post($store([$property, $project, $quote, $foreign->current_version_id]), ['work_package_name' => 'Tiling'])->assertNotFound();
    $this->post($store([$foreign->property_id, $foreign->project_id, $foreign, $foreign->current_version_id]), ['work_package_name' => 'Tiling'])->assertNotFound();

    expect(QuoteAcceptance::query()->count())->toBe(0);
});

it('denies non-members', function () {
    [, $property, $project] = acceptanceSetup();
    $quote = quoteFrom($project, 'Cedar Tile', 845000);

    $this->actingAs(User::factory()->create())
        ->post(acceptRoute($quote), ['work_package_name' => 'Tiling'])
        ->assertNotFound();

    expect(QuoteAcceptance::query()->count())->toBe(0)
        ->and($quote->fresh()->status)->toBe(QuoteStatus::Received);
});

it('keeps recorded acceptances unchanged', function () {
    $acceptance = QuoteAcceptance::factory()->create();

    expect(fn () => $acceptance->update(['accepted_at' => now()->subDay()]))->toThrow(LogicException::class)
        ->and(fn () => $acceptance->delete())->toThrow(LogicException::class);
});

it('rolls back and re-applies the work packages migration', function () {
    // The attachment targets, quote coverage and comparison criteria migrations run after it.
    $this->artisan('migrate:rollback', ['--step' => 4])->assertSuccessful();
    expect(DB::getSchemaBuilder()->hasTable('work_packages'))->toBeFalse()
        ->and(DB::getSchemaBuilder()->hasTable('quote_acceptances'))->toBeFalse();

    $this->artisan('migrate')->assertSuccessful();
    expect(DB::getSchemaBuilder()->hasTable('quote_acceptances'))->toBeTrue();
});
