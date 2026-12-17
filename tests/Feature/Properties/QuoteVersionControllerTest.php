<?php

use App\Enums\Coverage;
use App\Enums\Currency;
use App\Models\Contractor;
use App\Models\Project;
use App\Models\Property;
use App\Models\Quote;
use App\Models\QuoteVersion;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * A member's property with a quote whose first estimate is version 1.
 *
 * @return array{0: User, 1: Property, 2: Project, 3: Quote}
 */
function revisionSetup(): array
{
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create(['currency' => Currency::Usd]);
    $project = Project::factory()->for($property)->create(['title' => 'Bathroom remodel']);
    $quote = Quote::factory()->for($project)->priced(845000, [
        'received_on' => '2026-12-03',
        'expires_on' => '2027-01-31',
        'estimated_duration' => '3 weeks',
        'estimated_start_on' => '2027-02-15',
        'deposit_terms' => '25% on booking',
        'payment_terms' => 'Balance on completion',
        'warranty' => '2 years labour',
        'scope' => 'Remove and retile floor',
        'exclusions' => 'Permit, disposal',
        'materials' => Coverage::Included,
        'permits' => Coverage::Excluded,
    ])->create([
        'property_id' => $property->id,
        'contractor_id' => Contractor::factory()->for($property)->create(['business_name' => 'Cedar Tile'])->id,
        'title' => 'Tile and fixtures',
        'requested_on' => '2026-12-01',
    ]);

    return [$user, $property, $project, $quote];
}

/** @return array<string, mixed> */
function revisedEstimate(array $overrides = []): array
{
    return [
        'base_version' => 1,
        'amount' => '7900.25',
        'currency' => 'CAD',
        'received_on' => '2026-12-10',
        'expires_on' => '2027-02-28',
        'estimated_duration' => '2 weeks',
        'estimated_start_on' => '2027-03-01',
        'deposit_terms' => '10% on booking',
        'payment_terms' => 'Net 30',
        'warranty' => '5 years labour',
        'scope' => 'Retile floor only',
        'exclusions' => 'Permit',
        'materials' => 'excluded',
        'permits' => 'not_applicable',
        'disposal' => 'included',
        ...$overrides,
    ];
}

it('makes a revision the latest view while the original keeps its exact terms and price', function () {
    [$user, $property, $project, $quote] = revisionSetup();
    $original = $quote->currentVersion;
    $detail = route('properties.projects.quotes.show', [$property, $project, $quote]);

    $this->actingAs($user)
        ->post(route('properties.projects.quotes.versions.store', [$property, $project, $quote]), revisedEstimate())
        ->assertRedirect($detail)
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Revision recorded as version 2.');

    $quote->refresh();
    $revision = $quote->currentVersion;
    expect($revision->version)->toBe(2)
        ->and($revision->amount_minor)->toBe(790025)
        ->and($revision->currency)->toBe(Currency::Cad)
        ->and($revision->coverage())->toBe(['materials' => Coverage::Excluded, 'permits' => Coverage::NotApplicable, 'disposal' => Coverage::Included])
        ->and($quote->versions()->orderBy('version')->pluck('version')->all())->toBe([1, 2])
        ->and($original->fresh()->toArray())->toBe($original->toArray());

    $this->get($detail)->assertInertia(fn (Assert $page) => $page
        ->component('quotes/Show')
        ->where('quote.amount', '7900.25')
        ->where('quote.currency', 'CAD')
        ->where('quote.version', 2)
        ->where('quote.estimate.id', $revision->id)
        ->where('quote.estimate.current', true)
        ->where('quote.estimate.scope', 'Retile floor only')
        ->where('quote.estimate.exclusions', 'Permit')
        ->where('quote.versions', fn ($versions) => collect($versions)->map(fn (array $version) => Arr::only($version, ['version', 'current', 'amount', 'currency']))->all() === [
            ['version' => 2, 'current' => true, 'amount' => '7900.25', 'currency' => 'CAD'],
            ['version' => 1, 'current' => false, 'amount' => '8450.00', 'currency' => 'USD'],
        ]));

    $this->get(route('properties.projects.quotes.versions.show', [$property, $project, $quote, $original]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('quotes/Show')
            ->where('quote.version', 2)
            ->where('quote.estimate.id', $original->id)
            ->where('quote.estimate.version', 1)
            ->where('quote.estimate.current', false)
            ->where('quote.estimate.amount', '8450.00')
            ->where('quote.estimate.currency', 'USD')
            ->where('quote.estimate.received_on', '2026-12-03')
            ->where('quote.estimate.expires_on', '2027-01-31')
            ->where('quote.estimate.estimated_duration', '3 weeks')
            ->where('quote.estimate.estimated_start_on', '2027-02-15')
            ->where('quote.estimate.deposit_terms', '25% on booking')
            ->where('quote.estimate.payment_terms', 'Balance on completion')
            ->where('quote.estimate.warranty', '2 years labour')
            ->where('quote.estimate.scope', 'Remove and retile floor')
            ->where('quote.estimate.exclusions', 'Permit, disposal')
            ->where('quote.estimate.coverage', fn ($coverage) => collect($coverage)->pluck('value_label', 'cost')->all() === [
                'materials' => 'Included', 'permits' => 'Excluded', 'disposal' => 'Unknown',
            ]));

    $this->get(route('properties.projects.show', [$property, $project, 'tab' => 'quotes']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('quoteList.quotes.data.0.amount', '7900.25')
            ->where('quoteList.quotes.data.0.version', 2));
});

it('numbers each revision after the latest and keeps the current pointer on it', function () {
    [$user, $property, $project, $quote] = revisionSetup();
    $store = route('properties.projects.quotes.versions.store', [$property, $project, $quote]);

    $this->actingAs($user);
    $this->post($store, revisedEstimate(['amount' => '8000']))->assertSessionHasNoErrors();
    $this->post($store, revisedEstimate(['base_version' => 2, 'amount' => '7500', 'received_on' => '2026-12-12']))->assertSessionHasNoErrors();

    $quote->refresh();
    $latest = $quote->versions()->orderByDesc('version')->first();
    expect($quote->versions()->orderBy('version')->pluck('amount_minor', 'version')->all())->toBe([1 => 845000, 2 => 800000, 3 => 750000])
        ->and($quote->current_version_id)->toBe($latest->id)
        ->and($latest->version)->toBe(3);
});

it('refuses a revision based on a version that is no longer current', function () {
    [$user, $property, $project, $quote] = revisionSetup();
    $store = route('properties.projects.quotes.versions.store', [$property, $project, $quote]);

    // Two people open the revise form on version 1; the first one saves.
    $this->actingAs($user);
    $this->post($store, revisedEstimate(['amount' => '8000']))->assertSessionHasNoErrors();
    $this->post($store, revisedEstimate(['amount' => '1']))
        ->assertSessionHasErrors(['base_version' => 'Version 2 was recorded while you were editing. Review it, then revise again.']);

    $quote->refresh();
    expect($quote->versions()->orderBy('version')->pluck('amount_minor', 'version')->all())->toBe([1 => 845000, 2 => 800000])
        ->and($quote->currentVersion->version)->toBe(2);
});

it('rolls back a revision whose current pointer cannot be saved', function () {
    [$user, $property, $project, $quote] = revisionSetup();
    $original = $quote->currentVersion;
    Quote::updating(fn () => throw new RuntimeException('Pointer write failed.'));

    $this->withoutExceptionHandling()->actingAs($user);
    expect(fn () => $this->post(route('properties.projects.quotes.versions.store', [$property, $project, $quote]), revisedEstimate()))
        ->toThrow(RuntimeException::class, 'Pointer write failed.');

    expect($quote->versions()->count())->toBe(1)
        ->and($quote->fresh()->current_version_id)->toBe($original->id);
});

it('rejects a duplicate version number at the database', function () {
    [, , , $quote] = revisionSetup();

    expect(fn () => QuoteVersion::factory()->for($quote)->create(['version' => 1]))->toThrow(QueryException::class);
    expect($quote->versions()->count())->toBe(1);
});

it('validates the revised estimate and keeps revisions in received order', function () {
    [$user, $property, $project, $quote] = revisionSetup();
    $store = route('properties.projects.quotes.versions.store', [$property, $project, $quote]);

    $this->actingAs($user);
    $this->post($store, [])->assertSessionHasErrors(['base_version', 'amount', 'currency', 'received_on']);
    $this->post($store, revisedEstimate(['amount' => '-1']))->assertSessionHasErrors('amount');
    $this->post($store, revisedEstimate(['currency' => 'JPY', 'amount' => '10.5']))->assertSessionHasErrors('amount');
    $this->post($store, revisedEstimate(['permits' => 'maybe']))->assertSessionHasErrors(['permits' => 'The selected permits is invalid.']);
    $this->post($store, revisedEstimate(['expires_on' => '2026-12-09']))
        ->assertSessionHasErrors(['expires_on' => 'The expiration date field must be a date after or equal to received date.']);
    $this->post($store, revisedEstimate(['received_on' => '2026-12-02']))
        ->assertSessionHasErrors(['received_on' => 'The received date must be on or after version 1’s received date, 2026-12-03.']);
    expect($quote->versions()->count())->toBe(1);

    $this->post($store, revisedEstimate(['received_on' => '2026-12-03', 'amount' => '0', 'currency' => 'USD']))->assertSessionHasNoErrors();
    expect($quote->refresh()->currentVersion->amount_minor)->toBe(0);
});

it('checks the request date against the first received date after revisions', function () {
    [$user, $property, $project, $quote] = revisionSetup();
    $this->actingAs($user)
        ->post(route('properties.projects.quotes.versions.store', [$property, $project, $quote]), revisedEstimate())
        ->assertSessionHasNoErrors();
    $update = route('properties.projects.quotes.update', [$property, $project, $quote]);
    $fields = ['title' => 'Tile and fixtures', 'contractor_id' => $quote->contractor_id, 'status' => 'received'];

    $this->patch($update, [...$fields, 'requested_on' => '2026-12-05'])
        ->assertSessionHasErrors(['requested_on' => 'The request date must be on or before the received date, 2026-12-03.']);
    $this->patch($update, [...$fields, 'requested_on' => '2026-12-03'])->assertSessionHasNoErrors();
    expect($quote->refresh()->versions()->count())->toBe(2);
});

it('starts the revise form from the current version', function () {
    $this->travelTo('2026-12-15 12:00:00 UTC');
    [$user, $property, $project, $quote] = revisionSetup();
    $property->forceFill(['timezone' => 'America/Chicago'])->save();

    $this->actingAs($user)
        ->get(route('properties.projects.quotes.versions.create', [$property, $project, $quote]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('quotes/Revise')
            ->where('quote.estimate.version', 1)
            ->where('quote.estimate.amount', '8450.00')
            ->where('quote.estimate.scope', 'Remove and retile floor')
            ->where('quote.estimate.coverage.0.value', 'included')
            ->where('coverages.0', ['value' => 'unknown', 'label' => 'Unknown'])
            ->where('today', '2026-12-15')
            ->has('currencies'));
});

it('sends unpriced quotes to the first-estimate form and refuses to revise them', function () {
    [$user, $property, $project] = revisionSetup();
    $request = Quote::factory()->for($project)->create(['property_id' => $property->id]);

    $this->actingAs($user);
    $this->get(route('properties.projects.quotes.versions.create', [$property, $project, $request]))
        ->assertRedirect(route('properties.projects.quotes.edit', [$property, $project, $request]));
    $this->post(route('properties.projects.quotes.versions.store', [$property, $project, $request]), revisedEstimate())
        ->assertSessionHasErrors(['base_version' => 'Record the first estimate from the quote form before revising it.']);
    expect($request->versions()->count())->toBe(0);
});

it('keeps the versions of archived projects readable and closed to revisions', function () {
    [$user, $property, $project, $quote] = revisionSetup();
    $original = $quote->currentVersion;
    $project->forceFill(['archived_at' => now()])->save();

    $this->actingAs($user);
    $this->get(route('properties.projects.quotes.versions.show', [$property, $project, $quote, $original]))
        ->assertInertia(fn (Assert $page) => $page->where('project.archived', true)->where('quote.estimate.version', 1));
    $this->get(route('properties.projects.quotes.versions.create', [$property, $project, $quote]))->assertNotFound();
    $this->post(route('properties.projects.quotes.versions.store', [$property, $project, $quote]), revisedEstimate())
        ->assertSessionHasErrors(['base_version' => 'This project has been archived. Its quotes are read-only.']);
    expect($quote->versions()->count())->toBe(1);
});

it('does not reveal versions of other quotes or properties', function () {
    [$user, $property, $project, $quote] = revisionSetup();
    $sibling = Quote::factory()->for($project)->priced()->create(['property_id' => $property->id]);
    $otherProject = Project::factory()->for($property)->create();
    $foreignProperty = Property::factory()->withMember($user)->create();
    $foreign = Quote::factory()->for(Project::factory()->for($foreignProperty))->priced()->create();

    $this->actingAs($user);
    $this->get(route('properties.projects.quotes.versions.show', [$property, $project, $quote, $sibling->current_version_id]))->assertNotFound();
    $this->get(route('properties.projects.quotes.versions.show', [$property, $project, $quote, $foreign->current_version_id]))->assertNotFound();
    $this->get(route('properties.projects.quotes.versions.show', [$property, $otherProject, $quote, $quote->current_version_id]))->assertNotFound();
    $this->get(route('properties.projects.quotes.versions.show', [$foreignProperty, $project, $quote, $quote->current_version_id]))->assertNotFound();
    $this->post(route('properties.projects.quotes.versions.store', [$property, $otherProject, $quote]), revisedEstimate())->assertNotFound();
    $this->post(route('properties.projects.quotes.versions.store', [$property, $project, $foreign]), revisedEstimate())->assertNotFound();
    expect($quote->versions()->count())->toBe(1)
        ->and($foreign->versions()->count())->toBe(1);
});

it('denies non-members', function () {
    [, $property, $project, $quote] = revisionSetup();

    $this->actingAs(User::factory()->create());
    $this->get(route('properties.projects.quotes.versions.show', [$property, $project, $quote, $quote->current_version_id]))->assertNotFound();
    $this->get(route('properties.projects.quotes.versions.create', [$property, $project, $quote]))->assertNotFound();
    $this->post(route('properties.projects.quotes.versions.store', [$property, $project, $quote]), revisedEstimate())->assertNotFound();
    expect($quote->versions()->count())->toBe(1);
});
