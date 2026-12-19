<?php

use App\Enums\Currency;
use App\Models\Contractor;
use App\Models\Project;
use App\Models\Property;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * A member's property with an unpriced quote request.
 *
 * @return array{0: User, 1: Property, 2: Project, 3: Quote}
 */
function itemizedQuoteSetup(Currency $currency = Currency::Usd): array
{
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create(['currency' => $currency]);
    $project = Project::factory()->for($property)->create();
    $quote = Quote::factory()->for($project)->create([
        'property_id' => $property->id,
        'contractor_id' => Contractor::factory()->for($property)->create()->id,
        'title' => 'Tile and fixtures',
        'requested_on' => '2026-12-01',
    ]);

    return [$user, $property, $project, $quote];
}

/**
 * The first priced estimate of the setup quote, recorded from the quote form.
 *
 * @param  list<array<string, mixed>>  $lines
 * @return array<string, mixed>
 */
function firstEstimate(Quote $quote, string $amount, array $lines, array $overrides = []): array
{
    return [
        'title' => $quote->title,
        'contractor_id' => $quote->contractor_id,
        'status' => 'received',
        'price_received' => true,
        'amount' => $amount,
        'received_on' => '2026-12-03',
        'lines' => $lines,
        ...$overrides,
    ];
}

/** @return array<string, string> */
function quoteLine(string $description = '', string $quantity = '', string $unitCost = '', string $amount = ''): array
{
    return ['description' => $description, 'quantity' => $quantity, 'unit_cost' => $unitCost, 'amount' => $amount];
}

it('records an estimate without line items and ignores blank lines', function () {
    [$user, $property, $project, $quote] = itemizedQuoteSetup();

    $this->actingAs($user)
        ->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), firstEstimate($quote, '8450', [quoteLine()]))
        ->assertSessionHasNoErrors();

    expect($quote->refresh()->currentVersion->items()->count())->toBe(0);
    $this->get(route('properties.projects.quotes.show', [$property, $project, $quote]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('quote.estimate.amount', '8450.00')
            ->where('quote.estimate.items', [])
            ->where('quote.estimate.item_totals', null));
});

it('itemizes an estimate, letting entered line amounts win and keeping the quoted total', function () {
    [$user, $property, $project, $quote] = itemizedQuoteSetup();

    $this->actingAs($user)
        ->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), firstEstimate($quote, '8450', [
            quoteLine('Porcelain tile', '2.345', '10.01'),
            quoteLine('Grout', '0.005', '1.00'),
            quoteLine('Labour', '3', '100', '250'),
            quoteLine(),
            quoteLine('Permit'),
        ]))
        ->assertSessionHasNoErrors();

    $version = $quote->refresh()->currentVersion;
    expect($version->amount_minor)->toBe(845000)
        ->and($version->items()->get(['position', 'description', 'quantity_thousandths', 'unit_cost_minor', 'amount_minor', 'amount_calculated'])->toArray())->toBe([
            ['position' => 1, 'description' => 'Porcelain tile', 'quantity_thousandths' => 2345, 'unit_cost_minor' => 1001, 'amount_minor' => 2347, 'amount_calculated' => true],
            ['position' => 2, 'description' => 'Grout', 'quantity_thousandths' => 5, 'unit_cost_minor' => 100, 'amount_minor' => 1, 'amount_calculated' => true],
            ['position' => 3, 'description' => 'Labour', 'quantity_thousandths' => 3000, 'unit_cost_minor' => 10000, 'amount_minor' => 25000, 'amount_calculated' => false],
            ['position' => 4, 'description' => 'Permit', 'quantity_thousandths' => null, 'unit_cost_minor' => null, 'amount_minor' => null, 'amount_calculated' => false],
        ]);

    $this->get(route('properties.projects.quotes.show', [$property, $project, $quote]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('quote.amount', '8450.00')
            ->where('quote.estimate.items.0.quantity', '2.345')
            ->where('quote.estimate.items.0.unit_cost', '10.01')
            ->where('quote.estimate.items.0.amount', '23.47')
            ->where('quote.estimate.items.0.amount_calculated', true)
            ->where('quote.estimate.items.1.quantity', '0.005')
            ->where('quote.estimate.items.1.amount', '0.01')
            ->where('quote.estimate.items.2.quantity', '3')
            ->where('quote.estimate.items.2.amount', '250.00')
            ->where('quote.estimate.items.2.amount_calculated', false)
            ->where('quote.estimate.items.3.amount', null)
            ->where('quote.estimate.item_totals', [
                'sum' => '273.48',
                'difference' => '8176.52',
                'sum_exceeds_total' => false,
                'lines_without_amount' => 1,
            ]));
});

it('reports no difference when line amounts match the quoted total', function (string $amount, ?string $difference, bool $exceeds) {
    [$user, $property, $project, $quote] = itemizedQuoteSetup();

    $this->actingAs($user)
        ->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), firstEstimate($quote, $amount, [
            quoteLine('Vanity', '2', '100'),
            quoteLine('Install', amount: '100'),
        ]))
        ->assertSessionHasNoErrors();

    expect($quote->refresh()->currentVersion->amount())->toBe($amount);
    $this->get(route('properties.projects.quotes.show', [$property, $project, $quote]))
        ->assertInertia(fn (Assert $page) => $page->where('quote.estimate.item_totals', [
            'sum' => '300.00',
            'difference' => $difference,
            'sum_exceeds_total' => $exceeds,
            'lines_without_amount' => 0,
        ]));
})->with([
    'matching' => ['300.00', null, false],
    'quote below the lines' => ['250.00', '50.00', true],
    'quote above the lines' => ['325.50', '25.50', false],
]);

it('rounds calculated line amounts half up to each currency’s minor unit', function (Currency $currency, string $quantity, string $unitCost, int $minor, string $shown) {
    [$user, $property, $project, $quote] = itemizedQuoteSetup($currency);

    $this->actingAs($user)
        ->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), firstEstimate($quote, '1', [quoteLine('Fixture', $quantity, $unitCost)]))
        ->assertSessionHasNoErrors();

    expect($quote->refresh()->currentVersion->items()->sole()->amount_minor)->toBe($minor);
    $this->get(route('properties.projects.quotes.show', [$property, $project, $quote]))
        ->assertInertia(fn (Assert $page) => $page->where('quote.estimate.items.0.amount', $shown));
})->with([
    'USD rounds up at half a cent' => [Currency::Usd, '1.5', '0.33', 50, '0.50'],
    'USD rounds down below half a cent' => [Currency::Usd, '1.001', '0.49', 49, '0.49'],
    'JPY' => [Currency::Jpy, '1.5', '333', 500, '500'],
    'KWD' => [Currency::Kwd, '0.333', '1.000', 333, '0.333'],
]);

it('validates line items without recording the estimate', function (array $lines, string $field, string $message, string $currency = 'USD') {
    [$user, $property, $project, $quote] = itemizedQuoteSetup();

    $this->actingAs($user)
        ->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), firstEstimate($quote, '100', $lines, ['currency' => $currency]))
        ->assertSessionHasErrors([$field => $message]);

    expect($quote->versions()->count())->toBe(0)
        ->and(QuoteItem::query()->count())->toBe(0);
})->with([
    'quantity with four decimals' => [[quoteLine('Tile', '1.2345', '1')], 'lines.0.quantity', 'Enter a non-negative quantity with up to 9 whole digits and 3 decimal places.'],
    'negative quantity' => [[quoteLine('Tile', '-1', '1')], 'lines.0.quantity', 'Enter a non-negative quantity with up to 9 whole digits and 3 decimal places.'],
    'unit cost beyond the currency precision' => [[quoteLine('Tile', '1', '10.001')], 'lines.0.unit_cost', 'Enter a non-negative unit cost with up to 12 whole digits and the selected currency’s decimal precision.'],
    'fractional yen line amount' => [[quoteLine('Tile', amount: '1.5')], 'lines.0.amount', 'Enter a non-negative line amount with up to 12 whole digits and the selected currency’s decimal precision.', 'JPY'],
    'unknown line field' => [[[...quoteLine('Tile'), 'quote_version_id' => 1]], 'lines.0', 'Line 1 can only have a description, quantity, unit cost and amount.'],
    'long description' => [[quoteLine('Tile'), quoteLine(str_repeat('a', 2001))], 'lines.1.description', 'The line 2 description field must not be greater than 2000 characters.'],
    'calculated amount too large' => [[quoteLine('Tile', '999999999', '999999999999')], 'lines.0.amount', 'Quantity × unit cost is too large for line 1. Enter the line amount instead.'],
    'too many lines' => [array_fill(0, 101, quoteLine('Tile')), 'lines', 'Record up to 100 lines.'],
]);

it('keeps the older itemization intact when a revision changes the lines', function () {
    [$user, $property, $project, $quote] = itemizedQuoteSetup();
    $this->actingAs($user)
        ->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), firstEstimate($quote, '300', [quoteLine('Vanity', '2', '100'), quoteLine('Install', amount: '100')]))
        ->assertSessionHasNoErrors();
    $original = $quote->refresh()->currentVersion;
    $originalItems = $original->items()->get()->toArray();

    $this->post(route('properties.projects.quotes.versions.store', [$property, $project, $quote]), [
        'base_version' => 1,
        'amount' => '280',
        'currency' => 'USD',
        'received_on' => '2026-12-10',
        'lines' => [quoteLine('Vanity', '2', '90'), quoteLine('Install', amount: '100'), quoteLine('Disposal', amount: '20')],
    ])->assertSessionHasNoErrors();

    $revision = $quote->refresh()->currentVersion;
    expect($revision->version)->toBe(2)
        ->and($original->items()->get()->toArray())->toBe($originalItems)
        ->and($revision->items()->pluck('amount_minor')->all())->toBe([18000, 10000, 2000]);
    $this->get(route('properties.projects.quotes.versions.show', [$property, $project, $quote, $original]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('quote.estimate.version', 1)
            ->has('quote.estimate.items', 2)
            ->where('quote.estimate.items.0.unit_cost', '100.00')
            ->where('quote.estimate.item_totals.sum', '300.00')
            ->where('quote.estimate.item_totals.difference', null));
    $this->get(route('properties.projects.quotes.show', [$property, $project, $quote]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('quote.estimate.items', 3)
            ->where('quote.estimate.item_totals.sum', '300.00')
            ->where('quote.estimate.item_totals.difference', '20.00')
            ->where('quote.estimate.item_totals.sum_exceeds_total', true));
});

it('starts the revise form from the current lines', function () {
    [$user, $property, $project, $quote] = itemizedQuoteSetup();
    $this->actingAs($user)
        ->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), firstEstimate($quote, '300', [quoteLine('Vanity', '2', '100'), quoteLine('Install', amount: '100')]))
        ->assertSessionHasNoErrors();

    $response = $this->get(route('properties.projects.quotes.versions.create', [$property, $project, $quote]));

    $response->assertInertia(fn (Assert $page) => $page
        ->component('quotes/Revise')
        ->where('quote.estimate.items.0.description', 'Vanity')
        ->where('quote.estimate.items.0.amount_calculated', true)
        ->where('quote.estimate.items.1.amount', '100.00')
        ->where('quote.estimate.items.1.amount_calculated', false));
});

it('never changes or removes recorded line items', function () {
    $item = QuoteItem::factory()->create(['amount_minor' => 5000]);

    expect(fn () => $item->update(['amount_minor' => 1]))->toThrow(LogicException::class)
        ->and(fn () => $item->delete())->toThrow(LogicException::class)
        ->and($item->fresh()->amount_minor)->toBe(5000);
});

it('does not write line items to other quotes or properties', function () {
    [$user, $property, $project, $quote] = itemizedQuoteSetup();
    $foreignProperty = Property::factory()->create();
    $foreign = Quote::factory()->for(Project::factory()->for($foreignProperty))->priced()->create();
    $revision = ['base_version' => 1, 'amount' => '1', 'currency' => 'USD', 'received_on' => today()->toDateString(), 'lines' => [quoteLine('Injected', amount: '1')]];

    $this->actingAs($user);
    $this->post(route('properties.projects.quotes.versions.store', [$property, $project, $foreign]), $revision)->assertNotFound();
    $this->post(route('properties.projects.quotes.versions.store', [$foreignProperty, $foreign->project, $foreign]), $revision)->assertNotFound();
    $this->patch(route('properties.projects.quotes.update', [$foreignProperty, $foreign->project, $foreign]), firstEstimate($foreign, '1', [quoteLine('Injected', amount: '1')]))->assertNotFound();

    expect(QuoteItem::query()->count())->toBe(0)
        ->and($foreign->versions()->count())->toBe(1);
});

it('rolls back and re-applies the quote items migration', function () {
    // The work packages, attachment targets, quote coverage and comparison criteria migrations run after it.
    $this->artisan('migrate:rollback', ['--step' => 5])->assertSuccessful();
    expect(DB::getSchemaBuilder()->hasTable('quote_items'))->toBeFalse()
        ->and(DB::getSchemaBuilder()->hasTable('quote_versions'))->toBeTrue();

    $this->artisan('migrate')->assertSuccessful();
    expect(DB::getSchemaBuilder()->hasTable('quote_items'))->toBeTrue();
});
