<?php

use App\Enums\ComparisonCriterionType;
use App\Enums\Currency;
use App\Enums\PropertyRole;
use App\Models\ComparisonCriterion;
use App\Models\ComparisonValue;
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

/**
 * A member's USD property whose bathroom project has two priced quotes, and a kitchen project.
 *
 * @return array{0: User, 1: Property, 2: Project, 3: Quote, 4: Quote, 5: Project}
 */
function criteriaSetup(): array
{
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create(['currency' => Currency::Usd]);
    $bathroom = Project::factory()->for($property)->create(['title' => 'Bathroom remodel']);
    $kitchen = Project::factory()->for($property)->create(['title' => 'Kitchen refresh']);
    $tile = Quote::factory()->for($bathroom)->priced(845000)->create([
        'property_id' => $property->id,
        'contractor_id' => Contractor::factory()->for($property)->create(['business_name' => 'Cedar Tile'])->id,
        'title' => 'A: tile',
    ]);
    $bath = Quote::factory()->for($bathroom)->priced(1020000)->create([
        'property_id' => $property->id,
        'contractor_id' => Contractor::factory()->for($property)->create(['business_name' => 'Birch Baths'])->id,
        'title' => 'B: remodel',
    ]);

    return [$user, $property, $bathroom, $tile, $bath, $kitchen];
}

/** @param  list<int>  $versions */
function criteriaCompareUrl(Project $project, array $versions = []): string
{
    return route('properties.projects.quotes.compare', [$project->property_id, $project, ...($versions === [] ? [] : ['versions' => $versions])]);
}

function criterionFor(Project $project, string $label, ComparisonCriterionType $type = ComparisonCriterionType::Text): ComparisonCriterion
{
    return ComparisonCriterion::factory()->for($project)->create(['property_id' => $project->property_id, 'label' => $label, 'type' => $type]);
}

function answersUrl(Quote $quote, ?QuoteVersion $version = null): string
{
    return route('properties.projects.quotes.versions.comparison-values.update', [
        $quote->property_id, $quote->project_id, $quote, $version ?? $quote->currentVersion,
    ]);
}

/** @return list<string> */
function criterionLabels(Project $project): array
{
    return $project->comparisonCriteria()->orderBy('position')->pluck('label')->all();
}

it('shows a bathroom criterion only on its project, in its configured order', function () {
    [$user, $property, $bathroom, $tile, $bath, $kitchen] = criteriaSetup();
    $compare = criteriaCompareUrl($bathroom, [$tile->current_version_id, $bath->current_version_id]);
    $this->actingAs($user)->from($compare);

    $this->post(route('properties.projects.comparison-criteria.store', [$property, $bathroom]), ['label' => 'Grout sealing', 'type' => 'coverage'])
        ->assertRedirect($compare);
    $this->post(route('properties.projects.comparison-criteria.store', [$property, $bathroom]), ['label' => 'Daily cleanup', 'type' => 'text'])
        ->assertRedirect($compare);
    $grout = $bathroom->comparisonCriteria()->where('label', 'Grout sealing')->sole();
    $cleanup = $bathroom->comparisonCriteria()->where('label', 'Daily cleanup')->sole();
    $this->patch(route('properties.projects.comparison-criteria.position', [$property, $bathroom, $cleanup]), ['position' => 1])
        ->assertRedirect($compare);

    $this->get($compare)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('criteria', fn ($criteria) => collect($criteria)->map(fn (array $criterion): array => [$criterion['label'], $criterion['type']])->all() === [
            ['Daily cleanup', 'text'], ['Grout sealing', 'coverage'],
        ])
        ->where('comparison.columns.0.criteria', fn ($answers) => collect($answers)->pluck('criterion_id')->all() === [$cleanup->id, $grout->id]));
    $this->get(criteriaCompareUrl($kitchen))->assertOk()->assertInertia(fn (Assert $page) => $page->where('criteria', []));
    $this->get(criteriaCompareUrl(Project::factory()->for(Property::factory()->withMember($user))->create()))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('criteria', []));
});

it('shows Unknown for unset answers and keeps text, Excluded and Not applicable distinct after reload', function () {
    [$user, $property, $bathroom, $tile, $bath] = criteriaSetup();
    $grout = criterionFor($bathroom, 'Grout sealing', ComparisonCriterionType::Coverage);
    $fan = criterionFor($bathroom, 'Exhaust fan', ComparisonCriterionType::Coverage);
    $cleanup = criterionFor($bathroom, 'Daily cleanup');
    $compare = criteriaCompareUrl($bathroom, [$tile->current_version_id, $bath->current_version_id]);

    $this->actingAs($user)->from($compare)->put(answersUrl($tile), ['values' => [
        ['criterion_id' => $grout->id, 'value' => 'excluded'],
        ['criterion_id' => $fan->id, 'value' => 'not_applicable'],
        ['criterion_id' => $cleanup->id, 'value' => 'Excluded'],
    ]])->assertSessionHasNoErrors()->assertRedirect($compare);

    $this->get($compare)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('comparison.columns.0.id', $tile->current_version_id)
        ->where('comparison.columns.0.criteria', [
            ['criterion_id' => $grout->id, 'value' => 'excluded', 'label' => 'Excluded'],
            ['criterion_id' => $fan->id, 'value' => 'not_applicable', 'label' => 'Not applicable'],
            ['criterion_id' => $cleanup->id, 'value' => 'Excluded', 'label' => 'Excluded'],
        ])
        ->where('comparison.columns.1.criteria', [
            ['criterion_id' => $grout->id, 'value' => null, 'label' => 'Unknown'],
            ['criterion_id' => $fan->id, 'value' => null, 'label' => 'Unknown'],
            ['criterion_id' => $cleanup->id, 'value' => null, 'label' => 'Unknown'],
        ]));
});

it('clears an answer left empty or Unknown and leaves unsent criteria alone', function () {
    [$user, , $bathroom, $tile] = criteriaSetup();
    $grout = criterionFor($bathroom, 'Grout sealing', ComparisonCriterionType::Coverage);
    $cleanup = criterionFor($bathroom, 'Daily cleanup');
    $vanity = criterionFor($bathroom, 'Vanity brand');
    $version = $tile->currentVersion;
    foreach ([[$grout, 'included'], [$cleanup, 'Swept nightly'], [$vanity, 'Kohler']] as [$criterion, $value]) {
        ComparisonValue::factory()->create(['comparison_criterion_id' => $criterion->id, 'quote_version_id' => $version->id, 'value' => $value]);
    }

    $this->actingAs($user)->put(answersUrl($tile), ['values' => [
        ['criterion_id' => $grout->id, 'value' => 'unknown'],
        ['criterion_id' => $cleanup->id, 'value' => '   '],
    ]])->assertSessionHasNoErrors();

    expect(ComparisonValue::query()->pluck('value', 'comparison_criterion_id')->all())->toBe([$vanity->id => 'Kohler']);
});

it('keeps independent edits from two members whose dialogs opened before either saved', function () {
    [$user, $property, $bathroom, $tile] = criteriaSetup();
    $other = User::factory()->create();
    $property->users()->attach($other, ['role' => PropertyRole::Member]);
    $permits = criterionFor($bathroom, 'Permits', ComparisonCriterionType::Coverage);
    $cleanup = criterionFor($bathroom, 'Daily cleanup');

    // Each dialog sends only the answers changed since it opened.
    $this->actingAs($user)->put(answersUrl($tile), ['values' => [['criterion_id' => $permits->id, 'value' => 'excluded']]])
        ->assertSessionHasNoErrors();
    $this->actingAs($other)->put(answersUrl($tile), ['values' => [['criterion_id' => $cleanup->id, 'value' => 'Swept nightly']]])
        ->assertSessionHasNoErrors();

    expect(ComparisonValue::query()->pluck('value', 'comparison_criterion_id')->all())
        ->toBe([$permits->id => 'excluded', $cleanup->id => 'Swept nightly']);
});

it('saves a retry by criterion after a failed save that answered a criterion removed meanwhile', function () {
    [$user, $property, $bathroom, $tile] = criteriaSetup();
    [$first, $second, $third] = collect(['A', 'B', 'C'])->map(fn (string $label) => criterionFor($bathroom, $label))->all();
    $compare = criteriaCompareUrl($bathroom, [$tile->current_version_id]);
    $this->actingAs($user)->delete(route('properties.projects.comparison-criteria.destroy', [$property, $bathroom, $first]))
        ->assertSessionHasNoErrors();

    $this->from($compare)->put(answersUrl($tile), ['values' => [['criterion_id' => $first->id, 'value' => 'Answer for A']]])
        ->assertRedirect($compare)
        ->assertSessionHasErrors(['values.0.criterion_id' => 'Choose criteria of this project. A criterion may have been removed; reload the page.']);
    $this->get($compare)->assertInertia(fn (Assert $page) => $page
        ->where('criteria', fn ($criteria) => collect($criteria)->pluck('id')->all() === [$second->id, $third->id]));

    // The dialog drops the answer for A and sends the retry keyed by C's id, not by field position.
    $this->put(answersUrl($tile), ['values' => [['criterion_id' => $third->id, 'value' => 'Answer for C']]])
        ->assertSessionHasNoErrors();

    expect(ComparisonValue::query()->pluck('value', 'comparison_criterion_id')->all())->toBe([$third->id => 'Answer for C']);
});

it('keeps answers separate for two revisions of one quote', function () {
    [$user, , $bathroom, $tile, $bath] = criteriaSetup();
    $grout = criterionFor($bathroom, 'Grout sealing', ComparisonCriterionType::Coverage);
    $original = $tile->currentVersion;
    $revision = $tile->recordVersion(['amount_minor' => 830000, 'currency' => Currency::Usd, 'received_on' => '2026-12-10']);
    $this->actingAs($user);

    $this->put(answersUrl($tile, $original), ['values' => [['criterion_id' => $grout->id, 'value' => 'excluded']]])->assertSessionHasNoErrors();
    $this->put(answersUrl($tile, $revision), ['values' => [['criterion_id' => $grout->id, 'value' => 'included']]])->assertSessionHasNoErrors();
    $this->put(answersUrl($tile, $original), ['values' => [['criterion_id' => $grout->id, 'value' => 'not_applicable']]])->assertSessionHasNoErrors();

    $this->get(criteriaCompareUrl($bathroom, [$original->id, $revision->id, $bath->current_version_id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('comparison.columns', fn ($columns) => collect($columns)->mapWithKeys(fn (array $column): array => [$column['id'] => $column['criteria'][0]['label']])->all() === [
            $revision->id => 'Included', $original->id => 'Not applicable', $bath->current_version_id => 'Unknown',
        ]));
    expect(ComparisonValue::query()->count())->toBe(2)
        ->and($original->fresh()->amount_minor)->toBe(845000);
});

it('validates answers against each criterion type', function (Closure $values, string $field, string $message) {
    [$user, , $bathroom, $tile] = criteriaSetup();
    $grout = criterionFor($bathroom, 'Grout sealing', ComparisonCriterionType::Coverage);
    $cleanup = criterionFor($bathroom, 'Daily cleanup');

    $this->actingAs($user)->put(answersUrl($tile), ['values' => $values($grout, $cleanup)])
        ->assertSessionHasErrors([$field => $message]);

    expect(ComparisonValue::query()->count())->toBe(0);
})->with([
    'a coverage criterion given text' => [
        fn (ComparisonCriterion $grout) => [['criterion_id' => $grout->id, 'value' => 'Sealed twice']],
        'values.0.value', 'Choose Included, Excluded, Unknown or Not applicable for Grout sealing.',
    ],
    'text that is too long, after a valid answer' => [
        fn (ComparisonCriterion $grout, ComparisonCriterion $cleanup) => [
            ['criterion_id' => $grout->id, 'value' => 'included'],
            ['criterion_id' => $cleanup->id, 'value' => str_repeat('a', ComparisonCriterion::TEXT_MAX_LENGTH + 1)],
        ],
        'values.1.value', 'The answer for Daily cleanup must not be longer than 2000 characters.',
    ],
    'the same criterion twice' => [
        fn (ComparisonCriterion $grout) => [['criterion_id' => $grout->id, 'value' => 'included'], ['criterion_id' => $grout->id, 'value' => 'excluded']],
        'values.0.criterion_id', 'Each criterion can be answered once.',
    ],
    'a non-numeric criterion' => [
        fn () => [['criterion_id' => 'grout', 'value' => 'included']],
        'values.0.criterion_id', 'Choose criteria of this project.',
    ],
    'no answers' => [fn () => [], 'values', 'Record at least one answer.'],
]);

it('refuses criteria of another project for a version', function (Closure $criterion) {
    [$user, , $bathroom, $tile, , $kitchen] = criteriaSetup();
    $own = criterionFor($bathroom, 'Grout sealing');

    $this->actingAs($user)->put(answersUrl($tile), ['values' => [
        ['criterion_id' => $own->id, 'value' => 'Sealed'],
        ['criterion_id' => $criterion($kitchen)->id, 'value' => 'Sealed'],
    ]])->assertSessionHasErrors(['values.1.criterion_id' => 'Choose criteria of this project. A criterion may have been removed; reload the page.']);

    expect(ComparisonValue::query()->count())->toBe(0);
})->with([
    'another project of the property' => [fn (Project $kitchen) => criterionFor($kitchen, 'Grout sealing')],
    'another property' => [fn () => ComparisonCriterion::factory()->create()],
]);

it('does not record answers for a version of another project or quote', function (Closure $url) {
    [$user, $property, $bathroom, $tile, $bath, $kitchen] = criteriaSetup();
    $grout = criterionFor($bathroom, 'Grout sealing');
    $kitchenQuote = Quote::factory()->for($kitchen)->priced()->create(['property_id' => $property->id]);

    $this->actingAs($user)->put($url($property, $bathroom, $tile, $bath, $kitchenQuote), ['values' => [['criterion_id' => $grout->id, 'value' => 'Sealed']]])
        ->assertNotFound();

    expect(ComparisonValue::query()->count())->toBe(0);
})->with([
    'a version of another quote' => [fn (Property $property, Project $bathroom, Quote $tile, Quote $bath) => route('properties.projects.quotes.versions.comparison-values.update', [$property, $bathroom, $tile, $bath->current_version_id])],
    'a quote of another project' => [fn (Property $property, Project $bathroom, Quote $tile, Quote $bath, Quote $kitchenQuote) => route('properties.projects.quotes.versions.comparison-values.update', [$property, $bathroom, $kitchenQuote, $kitchenQuote->current_version_id])],
]);

it('enforces one answer per criterion and version, within one project, in the database', function () {
    [, , $bathroom, $tile, , $kitchen] = criteriaSetup();
    $grout = criterionFor($bathroom, 'Grout sealing');
    $answer = ComparisonValue::factory()->create(['comparison_criterion_id' => $grout->id, 'quote_version_id' => $tile->current_version_id]);
    $insert = fn (array $attributes) => DB::table('comparison_values')->insert([...$answer->only('project_id', 'comparison_criterion_id', 'quote_id', 'quote_version_id'), 'value' => 'x', ...$attributes]);

    expect(fn () => $insert([]))->toThrow(QueryException::class)
        ->and(fn () => $insert(['comparison_criterion_id' => criterionFor($kitchen, 'Grout sealing')->id]))->toThrow(QueryException::class);
});

it('validates criterion labels and types', function (array $payload, array $errors) {
    [$user, $property, $bathroom] = criteriaSetup();
    criterionFor($bathroom, 'Grout sealing');

    $this->actingAs($user)->post(route('properties.projects.comparison-criteria.store', [$property, $bathroom]), $payload)
        ->assertSessionHasErrors($errors);

    expect(criterionLabels($bathroom))->toBe(['Grout sealing']);
})->with([
    'empty' => [[], ['label' => 'The label field is required.', 'type' => 'Choose the type of answer.']],
    'too long' => [['label' => str_repeat('a', 121), 'type' => 'text'], ['label' => 'The label field must not be greater than 120 characters.']],
    'unknown type' => [['label' => 'Vanity brand', 'type' => 'number'], ['type' => 'Choose the type of answer.']],
    'a duplicate label in another case' => [['label' => 'GROUT SEALING', 'type' => 'text'], ['label' => 'This project already has a criterion named Grout sealing.']],
]);

it('allows the same label on different projects', function () {
    [$user, $property, $bathroom, , , $kitchen] = criteriaSetup();
    criterionFor($kitchen, 'Grout sealing');

    $this->actingAs($user)->post(route('properties.projects.comparison-criteria.store', [$property, $bathroom]), ['label' => 'Grout sealing', 'type' => 'text'])
        ->assertSessionHasNoErrors();

    expect(criterionLabels($bathroom))->toBe(['Grout sealing']);
});

it('limits the number of criteria per project', function () {
    [$user, $property, $bathroom] = criteriaSetup();
    ComparisonCriterion::factory()->for($bathroom)->count(ComparisonCriterion::MAX_PER_PROJECT)->create(['property_id' => $property->id]);

    $this->actingAs($user)->post(route('properties.projects.comparison-criteria.store', [$property, $bathroom]), ['label' => 'One more', 'type' => 'text'])
        ->assertSessionHasErrors(['label' => 'A project can have at most 50 criteria.']);
});

it('renames a criterion and changes its type only while it has no answers', function () {
    [$user, $property, $bathroom, $tile] = criteriaSetup();
    $grout = criterionFor($bathroom, 'Grout sealing');
    $update = fn (array $payload) => $this->patch(route('properties.projects.comparison-criteria.update', [$property, $bathroom, $grout]), $payload);
    $this->actingAs($user);

    $update(['label' => 'Grout sealer', 'type' => 'coverage'])->assertSessionHasNoErrors();
    ComparisonValue::factory()->create(['comparison_criterion_id' => $grout->id, 'quote_version_id' => $tile->current_version_id, 'value' => 'included']);
    $update(['label' => 'Grout sealer', 'type' => 'text'])
        ->assertSessionHasErrors(['type' => 'The type cannot change after answers are recorded. Clear its answers first, or add a new criterion.']);
    $update(['label' => 'Sealed grout', 'type' => 'coverage'])->assertSessionHasNoErrors();

    expect($grout->fresh()->only('label', 'type'))->toBe(['label' => 'Sealed grout', 'type' => ComparisonCriterionType::Coverage]);
});

it('moves a criterion while the others keep their order', function (int $from, int $to, array $expected) {
    [$user, $property, $bathroom] = criteriaSetup();
    $criteria = collect(['A', 'B', 'C', 'D'])->map(fn (string $label) => criterionFor($bathroom, $label));

    $this->actingAs($user)->patch(route('properties.projects.comparison-criteria.position', [$property, $bathroom, $criteria[$from - 1]]), ['position' => $to])
        ->assertSessionHasNoErrors();

    expect(criterionLabels($bathroom))->toBe($expected)
        ->and($bathroom->comparisonCriteria()->orderBy('position')->pluck('position')->all())->toBe([1, 2, 3, 4]);
})->with([
    'down one' => [1, 2, ['B', 'A', 'C', 'D']],
    'to the end' => [2, 4, ['A', 'C', 'D', 'B']],
    'to the top' => [4, 1, ['D', 'A', 'B', 'C']],
    'in place' => [3, 3, ['A', 'B', 'C', 'D']],
]);

it('refuses positions outside the project order', function (mixed $position, string $message) {
    [$user, $property, $bathroom] = criteriaSetup();
    $first = criterionFor($bathroom, 'A');
    criterionFor($bathroom, 'B');

    $this->actingAs($user)->patch(route('properties.projects.comparison-criteria.position', [$property, $bathroom, $first]), ['position' => $position])
        ->assertSessionHasErrors(['position' => $message]);

    expect(criterionLabels($bathroom))->toBe(['A', 'B']);
})->with([
    'past the end' => [3, 'Choose a position from 1 to 2.'],
    'zero' => [0, 'The position field must be at least 1.'],
]);

it('removes a criterion with its answers and closes the gap in the order', function () {
    [$user, $property, $bathroom, $tile] = criteriaSetup();
    [$first, $middle, $last] = collect(['A', 'B', 'C'])->map(fn (string $label) => criterionFor($bathroom, $label))->all();
    ComparisonValue::factory()->create(['comparison_criterion_id' => $middle->id, 'quote_version_id' => $tile->current_version_id]);
    $kept = ComparisonValue::factory()->create(['comparison_criterion_id' => $last->id, 'quote_version_id' => $tile->current_version_id]);

    $this->actingAs($user)->delete(route('properties.projects.comparison-criteria.destroy', [$property, $bathroom, $middle]))
        ->assertSessionHasNoErrors();

    expect($bathroom->comparisonCriteria()->orderBy('position')->get()->map->only('label', 'position')->all())->toBe([
        ['label' => 'A', 'position' => 1], ['label' => 'C', 'position' => 2],
    ])->and(ComparisonValue::query()->pluck('id')->all())->toBe([$kept->id])
        ->and($tile->currentVersion()->exists())->toBeTrue();
});

it('keeps criteria of archived projects read-only but visible', function () {
    [$user, $property, $bathroom, $tile, $bath] = criteriaSetup();
    $grout = criterionFor($bathroom, 'Grout sealing');
    $bathroom->forceFill(['archived_at' => now()])->save();
    $message = 'This project has been archived. Its comparison criteria are read-only.';
    $this->actingAs($user);

    $this->post(route('properties.projects.comparison-criteria.store', [$property, $bathroom]), ['label' => 'Vanity', 'type' => 'text'])
        ->assertSessionHasErrors(['label' => $message]);
    $this->patch(route('properties.projects.comparison-criteria.update', [$property, $bathroom, $grout]), ['label' => 'Grout', 'type' => 'text'])
        ->assertSessionHasErrors(['label' => $message]);
    $this->delete(route('properties.projects.comparison-criteria.destroy', [$property, $bathroom, $grout]))
        ->assertSessionHasErrors(['label' => $message]);
    $this->put(answersUrl($tile), ['values' => [['criterion_id' => $grout->id, 'value' => 'Sealed']]])
        ->assertSessionHasErrors(['values' => $message]);

    expect(criterionLabels($bathroom))->toBe(['Grout sealing'])
        ->and(ComparisonValue::query()->count())->toBe(0);
    $this->get(criteriaCompareUrl($bathroom, [$tile->current_version_id, $bath->current_version_id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('criteria.0.label', 'Grout sealing')
        ->where('comparison.columns.0.criteria.0.label', 'Unknown'));
});

it('does not reveal criteria through another property', function () {
    [$user, , $bathroom, $tile] = criteriaSetup();
    $grout = criterionFor($bathroom, 'Grout sealing');
    $foreign = Property::factory()->withMember($user)->create();
    $this->actingAs($user);

    $this->patch(route('properties.projects.comparison-criteria.update', [$foreign, $bathroom, $grout]), ['label' => 'Changed', 'type' => 'text'])->assertNotFound();
    $this->delete(route('properties.projects.comparison-criteria.destroy', [$foreign, $bathroom, $grout]))->assertNotFound();
    $this->put(route('properties.projects.quotes.versions.comparison-values.update', [$foreign, $bathroom, $tile, $tile->current_version_id]), ['values' => [['criterion_id' => $grout->id, 'value' => 'x']]])->assertNotFound();

    expect($grout->fresh()->label)->toBe('Grout sealing');
});

it('denies criteria changes after membership is revoked', function () {
    [$user, $property, $bathroom, $tile] = criteriaSetup();
    $grout = criterionFor($bathroom, 'Grout sealing');
    $property->users()->detach($user);
    $this->actingAs($user);

    $this->post(route('properties.projects.comparison-criteria.store', [$property, $bathroom]), ['label' => 'Vanity', 'type' => 'text'])->assertNotFound();
    $this->patch(route('properties.projects.comparison-criteria.position', [$property, $bathroom, $grout]), ['position' => 1])->assertNotFound();
    $this->put(answersUrl($tile), ['values' => [['criterion_id' => $grout->id, 'value' => 'Sealed']]])->assertNotFound();

    expect(criterionLabels($bathroom))->toBe(['Grout sealing'])
        ->and(ComparisonValue::query()->count())->toBe(0);
});

it('sends guests to log in', function () {
    [, $property, $bathroom] = criteriaSetup();

    $this->post(route('properties.projects.comparison-criteria.store', [$property, $bathroom]), ['label' => 'Vanity', 'type' => 'text'])
        ->assertRedirect(route('login'));
});

it('rolls the criteria migration back and forth', function () {
    $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
    expect(DB::getSchemaBuilder()->hasTable('comparison_criteria'))->toBeFalse()
        ->and(DB::getSchemaBuilder()->hasTable('comparison_values'))->toBeFalse();

    $this->artisan('migrate')->assertSuccessful();
    expect(DB::getSchemaBuilder()->hasTable('comparison_values'))->toBeTrue();
});
