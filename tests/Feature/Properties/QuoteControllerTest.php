<?php

use App\Enums\Coverage;
use App\Enums\Currency;
use App\Enums\QuoteStatus;
use App\Models\Contractor;
use App\Models\Project;
use App\Models\Property;
use App\Models\Quote;
use App\Models\QuoteVersion;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** @return array{0: User, 1: Property, 2: Project, 3: Contractor} */
function quoteSetup(array $project = [], Currency $currency = Currency::Usd): array
{
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create(['currency' => $currency]);

    return [
        $user,
        $property,
        Project::factory()->for($property)->create(['title' => 'Bathroom remodel', ...$project]),
        Contractor::factory()->for($property)->create(['business_name' => 'Cedar Tile']),
    ];
}

it('turns an unpriced request into a priced verbal estimate whose dates and terms survive reload', function () {
    [$user, $property, $project, $contractor] = quoteSetup(['currency' => Currency::Eur], Currency::Cad);

    $response = $this->actingAs($user)->post(route('properties.projects.quotes.store', [$property, $project]), [
        'title' => 'Tile and fixtures',
        'contractor_id' => $contractor->id,
        'status' => 'requested',
        'requested_on' => '2026-12-01',
        'notes' => 'Asked for a site visit.',
        'property_id' => Property::factory()->create()->id,
        'current_version_id' => 99,
    ]);

    $quote = $project->quotes()->sole();
    $detail = route('properties.projects.quotes.show', [$property, $project, $quote]);
    $response->assertRedirect($detail);
    expect($quote->property_id)->toBe($property->id)
        ->and($quote->status)->toBe(QuoteStatus::Requested)
        ->and($quote->current_version_id)->toBeNull()
        ->and(QuoteVersion::query()->count())->toBe(0);

    $this->get($detail)->assertInertia(fn (Assert $page) => $page
        ->component('quotes/Show')
        ->where('quote.amount', null)
        ->where('quote.estimate', null)
        ->where('quote.requested_on', '2026-12-01'));

    $estimate = [
        'title' => 'Tile and fixtures',
        'contractor_id' => $contractor->id,
        'status' => 'received',
        'requested_on' => '2026-12-01',
        'notes' => 'Asked for a site visit.',
        'price_received' => true,
        'amount' => '8450.5',
        'received_on' => '2026-12-03',
        'expires_on' => '2027-01-31',
        'estimated_duration' => '3 weeks',
        'estimated_start_on' => '2027-02-15',
        'deposit_terms' => '25% on booking',
        'payment_terms' => 'Balance on completion',
        'warranty' => '2 years labour',
        'scope' => 'Remove and retile floor',
        'exclusions' => 'Permit, disposal',
        'materials' => 'included',
        'permits' => 'excluded',
    ];
    $this->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), $estimate)
        ->assertRedirect($detail);

    $quote->refresh();
    $version = $quote->currentVersion;
    expect($quote->status)->toBe(QuoteStatus::Received)
        ->and($version->version)->toBe(1)
        ->and($version->amount_minor)->toBe(845050)
        ->and($version->currency)->toBe(Currency::Cad)
        ->and($version->materials)->toBe(Coverage::Included)
        ->and($version->permits)->toBe(Coverage::Excluded)
        ->and($version->disposal)->toBe(Coverage::Unknown);

    $this->get($detail)->assertInertia(fn (Assert $page) => $page
        ->where('quote.amount', '8450.50')
        ->where('quote.currency', 'CAD')
        ->where('quote.version', 1)
        ->where('quote.estimate.received_on', '2026-12-03')
        ->where('quote.estimate.expires_on', '2027-01-31')
        ->where('quote.estimate.estimated_duration', '3 weeks')
        ->where('quote.estimate.estimated_start_on', '2027-02-15')
        ->where('quote.estimate.deposit_terms', '25% on booking')
        ->where('quote.estimate.payment_terms', 'Balance on completion')
        ->where('quote.estimate.warranty', '2 years labour')
        ->where('quote.estimate.scope', 'Remove and retile floor')
        ->where('quote.estimate.exclusions', 'Permit, disposal')
        ->where('quote.estimate.coverage', [
            ['cost' => 'materials', 'label' => 'Materials', 'value' => 'included', 'value_label' => 'Included'],
            ['cost' => 'permits', 'label' => 'Permits', 'value' => 'excluded', 'value_label' => 'Excluded'],
            ['cost' => 'disposal', 'label' => 'Disposal', 'value' => 'unknown', 'value_label' => 'Unknown'],
        ])
        ->where('quote.notes', 'Asked for a site visit.'));

    // The original estimate is preserved: a second estimate, or a new contractor, is rejected.
    $other = Contractor::factory()->for($property)->create();
    $this->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), [...$estimate, 'amount' => '1'])
        ->assertSessionHasErrors('amount');
    $this->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), [
        'title' => 'Tile', 'contractor_id' => $other->id, 'status' => 'negotiating',
    ])->assertSessionHasErrors('contractor_id');

    $this->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), [
        'title' => 'Tile, revised title', 'contractor_id' => $contractor->id, 'status' => 'negotiating', 'requested_on' => '2026-12-02',
    ])->assertRedirect($detail);

    expect($quote->refresh()->title)->toBe('Tile, revised title')
        ->and($quote->status)->toBe(QuoteStatus::Negotiating)
        ->and($quote->versions()->count())->toBe(1)
        ->and($quote->currentVersion->amount_minor)->toBe(845050)
        ->and($quote->currentVersion->expires_on)->toBe('2027-01-31');
    expect(fn () => $quote->currentVersion->update(['amount_minor' => 1]))->toThrow(LogicException::class);
});

it('stores a zero price as zero and treats a missing price as unpriced', function (Currency $currency, string $amount, string $shown) {
    [$user, $property, $project, $contractor] = quoteSetup(currency: $currency);
    $store = route('properties.projects.quotes.store', [$property, $project]);
    $fields = ['title' => 'Inspection', 'contractor_id' => $contractor->id, 'status' => 'received', 'price_received' => true, 'received_on' => '2026-12-03'];

    $this->actingAs($user)->post($store, $fields)->assertSessionHasErrors('amount');
    $this->post($store, [...$fields, 'amount' => ''])->assertSessionHasErrors('amount');
    $this->post($store, [...$fields, 'amount' => '-1'])->assertSessionHasErrors('amount');
    $this->post($store, [...$fields, 'amount' => '1.1234'])->assertSessionHasErrors('amount');
    expect(Quote::query()->count())->toBe(0);

    $this->post($store, [...$fields, 'amount' => $amount])->assertSessionHasNoErrors();
    $quote = $project->quotes()->sole();
    expect($quote->currentVersion->amount_minor)->toBe(0);

    $this->get(route('properties.projects.show', [$property, $project, 'tab' => 'quotes']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('quoteList.quotes.data.0.amount', $shown)
            ->where('quoteList.quotes.data.0.currency', $currency->value));
})->with([
    'USD' => [Currency::Usd, '0', '0.00'],
    'JPY' => [Currency::Jpy, '0', '0'],
    'KWD' => [Currency::Kwd, '0.000', '0.000'],
]);

it('validates statuses against the price and keeps dates in order', function () {
    [$user, $property, $project, $contractor] = quoteSetup();
    $store = route('properties.projects.quotes.store', [$property, $project]);
    $request = ['title' => 'Vanity', 'contractor_id' => $contractor->id, 'requested_on' => '2026-12-05'];
    $priced = [...$request, 'price_received' => true, 'amount' => '100', 'received_on' => '2026-12-06'];

    $this->actingAs($user);
    $this->post($store, [...$request, 'status' => 'received'])->assertSessionHasErrors('status');
    $this->post($store, [...$request, 'status' => 'negotiating'])->assertSessionHasErrors('status');
    $this->post($store, [...$request, 'status' => 'accepted'])->assertSessionHasErrors('status');
    $this->post($store, [...$priced, 'status' => 'requested'])->assertSessionHasErrors('status');
    $this->post($store, [...$priced, 'status' => 'received', 'received_on' => '2026-12-04'])->assertSessionHasErrors('received_on');
    $this->post($store, [...$priced, 'status' => 'received', 'expires_on' => '2026-12-05'])->assertSessionHasErrors('expires_on');
    $this->post($store, [...$priced, 'status' => 'received', 'received_on' => '2026-02-30'])->assertSessionHasErrors('received_on');
    $this->post($store, [...$priced, 'status' => 'received', 'received_on' => null])->assertSessionHasErrors('received_on');
    $this->post($store, [...$request, 'status' => 'requested', 'requested_on' => '12/05/2026'])->assertSessionHasErrors('requested_on');
    expect(Quote::query()->count())->toBe(0);

    foreach (['requested', 'declined', 'expired', 'withdrawn'] as $status) {
        $this->post($store, [...$request, 'status' => $status])->assertSessionHasNoErrors();
    }
    $this->post($store, [...$priced, 'status' => 'negotiating', 'expires_on' => '2026-12-06'])->assertSessionHasNoErrors();

    $quote = $project->quotes()->whereNotNull('current_version_id')->sole();
    $update = route('properties.projects.quotes.update', [$property, $project, $quote]);
    $this->patch($update, [...$request, 'status' => 'requested'])->assertSessionHasErrors('status');
    $this->patch($update, [...$request, 'status' => 'received', 'requested_on' => '2026-12-07'])->assertSessionHasErrors('requested_on');
    $this->patch($update, [...$request, 'status' => 'declined'])->assertSessionHasNoErrors();
    expect($quote->refresh()->status)->toBe(QuoteStatus::Declined);
});

it('lets one contractor quote two projects with a single contact record', function () {
    [$user, $property, $bathroom, $contractor] = quoteSetup();
    $kitchen = Project::factory()->for($property)->create(['title' => 'Kitchen']);

    $this->actingAs($user);
    foreach ([$bathroom, $kitchen] as $project) {
        $this->post(route('properties.projects.quotes.store', [$property, $project]), [
            'title' => "{$project->title} quote", 'contractor_id' => $contractor->id, 'status' => 'requested',
        ])->assertSessionHasNoErrors();
    }
    Quote::factory()->for($bathroom)->priced(845000)->create(['contractor_id' => $contractor->id, 'property_id' => $property->id, 'title' => 'Second bathroom quote']);

    expect($property->contractors()->count())->toBe(1)
        ->and($contractor->quotes()->distinct()->count('project_id'))->toBe(2);

    $this->get(route('properties.contractors.show', [$property, $contractor]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('related.quote_count', 3)
            ->has('related.quotes', 3)
            ->where('related.quotes.0.title', 'Second bathroom quote')
            ->where('related.quotes.0.amount', '8450.00')
            ->has('related.projects', 2)
            ->where('related.projects.0.title', 'Bathroom remodel')
            ->where('related.projects.0.quote_count', 2)
            ->where('related.projects.1.title', 'Kitchen')
            ->where('related.projects.1.quote_count', 1));

    $this->get(route('properties.projects.show', $bathroom->only('property_id', 'id') + ['property' => $property, 'project' => $bathroom]))
        ->assertInertia(fn (Assert $page) => $page->where('quoteCount', 2)->where('quoteList', null));
    $this->get(route('properties.projects.show', [$property, $kitchen, 'tab' => 'quotes']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('quoteCount', 1)
            ->has('quoteList.quotes.data', 1)
            ->where('quoteList.quotes.data.0.contractor.name', 'Cedar Tile'));
});

it('rejects foreign contractors, projects and quotes', function () {
    [$user, $property, $project, $contractor] = quoteSetup();
    $foreignProperty = Property::factory()->withMember($user)->create();
    $foreignContractor = Contractor::factory()->for($foreignProperty)->create();
    $foreignProject = Project::factory()->for($foreignProperty)->create();
    $otherProject = Project::factory()->for($property)->create();
    $quote = Quote::factory()->for($project)->create(['property_id' => $property->id, 'contractor_id' => $contractor->id]);
    $fields = ['title' => 'Quote', 'status' => 'requested'];

    $this->actingAs($user);
    $this->post(route('properties.projects.quotes.store', [$property, $project]), [...$fields, 'contractor_id' => $foreignContractor->id])
        ->assertSessionHasErrors('contractor_id');
    $this->post(route('properties.projects.quotes.store', [$property, $project]), [...$fields, 'contractor_id' => 999999])
        ->assertSessionHasErrors('contractor_id');
    $this->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), [...$fields, 'contractor_id' => $foreignContractor->id])
        ->assertSessionHasErrors('contractor_id');
    $this->post(route('properties.projects.quotes.store', [$property, $foreignProject]), [...$fields, 'contractor_id' => $contractor->id])
        ->assertNotFound();
    $this->get(route('properties.projects.quotes.show', [$property, $otherProject, $quote]))->assertNotFound();
    $this->get(route('properties.projects.quotes.show', [$foreignProperty, $project, $quote]))->assertNotFound();
    $this->patch(route('properties.projects.quotes.update', [$property, $otherProject, $quote]), [...$fields, 'contractor_id' => $contractor->id])
        ->assertNotFound();
    expect($quote->refresh()->contractor_id)->toBe($contractor->id)
        ->and(Quote::query()->count())->toBe(1);

    expect(fn () => DB::table('quotes')->insert([
        'property_id' => $property->id, 'project_id' => $project->id, 'contractor_id' => $foreignContractor->id,
        'title' => 'Cross-property', 'status' => 'requested',
    ]))->toThrow(QueryException::class);
    expect(fn () => DB::table('quotes')->insert([
        'property_id' => $property->id, 'project_id' => $foreignProject->id, 'contractor_id' => $contractor->id,
        'title' => 'Cross-property', 'status' => 'requested',
    ]))->toThrow(QueryException::class);

    $otherQuote = Quote::factory()->for($otherProject)->priced()->create(['property_id' => $property->id]);
    expect(fn () => $quote->forceFill(['current_version_id' => $otherQuote->current_version_id])->save())
        ->toThrow(QueryException::class);
});

it('denies non-members and removed members', function () {
    [$user, $property, $project, $contractor] = quoteSetup();
    $quote = Quote::factory()->for($project)->create(['property_id' => $property->id, 'contractor_id' => $contractor->id]);
    $outsider = User::factory()->create();
    $fields = ['title' => 'Quote', 'contractor_id' => $contractor->id, 'status' => 'requested'];

    $this->actingAs($outsider);
    $this->get(route('properties.quotes.index', $property))->assertNotFound();
    $this->get(route('properties.projects.quotes.show', [$property, $project, $quote]))->assertNotFound();
    $this->get(route('properties.projects.quotes.create', [$property, $project]))->assertNotFound();
    $this->post(route('properties.projects.quotes.store', [$property, $project]), $fields)->assertNotFound();
    $this->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), $fields)->assertNotFound();

    $property->users()->detach($user);
    $this->actingAs($user)->get(route('properties.projects.quotes.show', [$property, $project, $quote]))->assertNotFound();
    expect(Quote::query()->count())->toBe(1);
});

it('keeps archived contractor history and offers only active contractors for new requests', function () {
    [$user, $property, $project, $contractor] = quoteSetup();
    $active = Contractor::factory()->for($property)->create(['business_name' => 'Active Plumbing']);
    $quote = Quote::factory()->for($project)->priced(50000)->create(['property_id' => $property->id, 'contractor_id' => $contractor->id]);
    $contractor->forceFill(['archived_at' => now()])->save();

    $this->actingAs($user);
    $this->get(route('properties.projects.quotes.create', [$property, $project]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('contractors', 1)
            ->where('contractors.0.id', $active->id)
            ->where('today', now($property->timezone)->toDateString())
            ->where('defaultCurrency', 'USD'));
    $this->get(route('properties.projects.quotes.edit', [$property, $project, $quote]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('contractors', 2)
            ->where('quote.contractor.archived', true));
    $this->post(route('properties.projects.quotes.store', [$property, $project]), [
        'title' => 'New', 'contractor_id' => $contractor->id, 'status' => 'requested',
    ])->assertSessionHasErrors('contractor_id');
    $this->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), [
        'title' => 'Kept', 'contractor_id' => $contractor->id, 'status' => 'withdrawn',
    ])->assertSessionHasNoErrors();

    $this->get(route('properties.contractors.show', [$property, $contractor]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('related.quote_count', 1)
            ->where('related.quotes.0.title', 'Kept')
            ->where('related.quotes.0.contractor.archived', true));
});

it('keeps quotes of archived projects readable and closed to changes', function () {
    [$user, $property, $project, $contractor] = quoteSetup();
    $quote = Quote::factory()->for($project)->create(['property_id' => $property->id, 'contractor_id' => $contractor->id]);
    $project->forceFill(['archived_at' => now()])->save();
    $fields = ['title' => 'Quote', 'contractor_id' => $contractor->id, 'status' => 'requested'];

    $this->actingAs($user);
    $this->get(route('properties.projects.quotes.show', [$property, $project, $quote]))
        ->assertInertia(fn (Assert $page) => $page->where('project.archived', true));
    $this->get(route('properties.projects.quotes.create', [$property, $project]))->assertNotFound();
    $this->get(route('properties.projects.quotes.edit', [$property, $project, $quote]))->assertNotFound();
    $this->post(route('properties.projects.quotes.store', [$property, $project]), $fields)->assertSessionHasErrors('title');
    $this->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), [...$fields, 'title' => 'Changed'])
        ->assertSessionHasErrors('title');
    expect($quote->refresh()->title)->not->toBe('Changed')
        ->and(Quote::query()->count())->toBe(1);
});

it('derives expiry warnings from the property-local date for open quotes only', function () {
    $this->travelTo('2026-12-15 03:00:00 UTC');
    [$user, $property, $project, $contractor] = quoteSetup();
    $property->forceFill(['timezone' => 'America/Los_Angeles'])->save();
    $make = fn (string $title, ?string $expires, QuoteStatus $status = QuoteStatus::Received) => Quote::factory()->for($project)
        ->priced(1000, ['received_on' => '2026-11-01', 'expires_on' => $expires])
        ->create(['property_id' => $property->id, 'contractor_id' => $contractor->id, 'title' => $title, 'status' => $status]);

    // It is still 2026-12-14 in Los Angeles.
    $make('a expired', '2026-12-13');
    $make('b today', '2026-12-14');
    $make('c within a week', '2026-12-21');
    $make('d later', '2026-12-22');
    $make('e no date', null);
    $make('f declined', '2026-12-01', QuoteStatus::Declined);
    $make('g negotiating', '2026-12-01', QuoteStatus::Negotiating);

    $this->actingAs($user)->get(route('properties.quotes.index', [$property, 'sort' => 'title']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('quotes/Index')
            ->where('quoteList.quotes.data.0.expiry', 'expired')
            ->where('quoteList.quotes.data.1.expiry', 'expiring')
            ->where('quoteList.quotes.data.2.expiry', 'expiring')
            ->where('quoteList.quotes.data.3.expiry', null)
            ->where('quoteList.quotes.data.4.expiry', null)
            ->where('quoteList.quotes.data.5.expiry', null)
            ->where('quoteList.quotes.data.6.expiry', 'expired'));
});

it('filters the property quote list for outstanding requests, contractors, projects and literal search', function () {
    [$user, $property, $project, $contractor] = quoteSetup();
    $kitchen = Project::factory()->for($property)->create(['title' => 'Kitchen']);
    $plumber = Contractor::factory()->for($property)->create(['business_name' => '100% Plumbing']);
    $attributes = ['property_id' => $property->id];
    $outstanding = Quote::factory()->for($project)->create([...$attributes, 'contractor_id' => $contractor->id, 'title' => 'Tile']);
    $priced = Quote::factory()->for($kitchen)->priced()->create([...$attributes, 'contractor_id' => $plumber->id, 'title' => 'Sink']);
    $declined = Quote::factory()->for($kitchen)->create([...$attributes, 'contractor_id' => $contractor->id, 'title' => 'Backsplash', 'status' => QuoteStatus::Declined]);
    Quote::factory()->create(['title' => 'Other property']);
    $index = fn (array $query) => route('properties.quotes.index', ['property' => $property, ...$query]);
    $ids = fn (array $query) => fn (Assert $page) => $page->where('quoteList.quotes.data', fn ($data) => collect($data)->pluck('id')->all() === $query);

    $this->actingAs($user);
    $this->get($index([]))->assertInertia($ids([$declined->id, $priced->id, $outstanding->id]));
    $this->get($index(['status' => 'requested']))->assertInertia(fn (Assert $page) => $page
        ->where('quoteList.filters.status', 'requested')
        ->has('quoteList.quotes.data', 1)
        ->where('quoteList.quotes.data.0.id', $outstanding->id)
        ->where('quoteList.quotes.data.0.project.title', 'Bathroom remodel'));
    $this->get($index(['contractor' => $contractor->id, 'sort' => 'oldest']))->assertInertia($ids([$outstanding->id, $declined->id]));
    $this->get($index(['project' => $kitchen->id, 'sort' => 'title']))->assertInertia($ids([$declined->id, $priced->id]));
    $this->get($index(['search' => '100%']))->assertInertia($ids([$priced->id]));
    $this->get($index(['search' => '%']))->assertInertia($ids([$priced->id]));
    $this->get($index(['status' => 'approved', 'contractor' => '999']))->assertInertia(fn (Assert $page) => $page
        ->where('quoteList.filters.status', 'all')
        ->where('quoteList.filters.contractor', 'all')
        ->has('quoteList.quotes.data', 3));
    $this->get($index(['page' => 5]))->assertRedirect();
});

it('rolls back and re-applies the quote migration', function () {
    // The quote items, work packages, attachment targets, quote coverage and comparison criteria migrations run after it.
    $this->artisan('migrate:rollback', ['--step' => 6])->assertSuccessful();
    expect(DB::getSchemaBuilder()->hasTable('quotes'))->toBeFalse();
    $this->artisan('migrate')->assertSuccessful();
    expect(DB::getSchemaBuilder()->hasTable('quote_versions'))->toBeTrue();
});
