<?php

use App\Models\Attachment;
use App\Models\Contractor;
use App\Models\Project;
use App\Models\Property;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
});

it('indexes every document of the property with its owning record and excludes other properties', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $project = Project::factory()->for($property)->create(['title' => 'Bathroom remodel']);
    $contractor = Contractor::factory()->for($property)->create(['business_name' => 'Cedar Tile']);
    $quote = Quote::factory()->for($project)->priced()->create([
        'property_id' => $property->id,
        'contractor_id' => $contractor->id,
        'title' => 'Tile and fixtures',
    ]);
    $version = $quote->currentVersion;
    Attachment::factory()->for($project)->create(['property_id' => $property->id, 'original_name' => 'a plan.pdf']);
    Attachment::factory()->forContractor($contractor)->create(['original_name' => 'b license.pdf']);
    Attachment::factory()->forQuote($quote)->create(['original_name' => 'c request.pdf']);
    Attachment::factory()->forQuote($quote, $version)->create(['original_name' => 'd estimate.pdf']);
    $other = Property::factory()->withMember($user)->create();
    $otherProject = Project::factory()->for($other)->create();
    Attachment::factory()->for($otherProject)->create(['property_id' => $other->id, 'original_name' => 'e other.pdf']);
    Attachment::factory()->forContractor(Contractor::factory()->for($other)->create())->create(['original_name' => 'f other.pdf']);

    $this->actingAs($user)
        ->get(route('properties.documents.index', [$property, 'sort' => 'name']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('documents/Index')
            ->where('documentList.documents.total', 4)
            ->where('documentList.documents.data.0.name', 'a plan.pdf')
            ->where('documentList.documents.data.0.owner', [
                'type' => 'project', 'id' => $project->id, 'title' => 'Bathroom remodel', 'archived' => false,
                'project_id' => null, 'project_title' => null, 'version_id' => null, 'version' => null,
            ])
            ->where('documentList.documents.data.1.owner.type', 'contractor')
            ->where('documentList.documents.data.1.owner.title', 'Cedar Tile')
            ->where('documentList.documents.data.2.owner', [
                'type' => 'quote', 'id' => $quote->id, 'title' => 'Tile and fixtures', 'archived' => false,
                'project_id' => $project->id, 'project_title' => 'Bathroom remodel', 'version_id' => null, 'version' => null,
            ])
            ->where('documentList.documents.data.3.owner.version_id', $version->id)
            ->where('documentList.documents.data.3.owner.version', 1));
});

it('filters by owning record, searches names literally, sorts and paginates', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $project = Project::factory()->for($property)->create();
    $contractor = Contractor::factory()->for($property)->create();
    Attachment::factory()->forContractor($contractor)->create(['original_name' => '100% insured.pdf']);
    Attachment::factory()->for($project)->create(['property_id' => $property->id, 'original_name' => '100% tile.pdf']);
    Attachment::factory()->for($project)->create(['property_id' => $property->id, 'original_name' => '1000 tile.pdf']);
    Attachment::factory()->for($project)->count(14)->create(['property_id' => $property->id, 'created_at' => now()->subWeek()]);

    $this->actingAs($user)
        ->get(route('properties.documents.index', [$property, 'search' => '100%']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('documentList.documents.total', 2)
            ->where('documentList.filters.type', 'all'));

    $this->get(route('properties.documents.index', [$property, 'search' => '100%', 'type' => 'contractor']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('documentList.documents.data', 1)
            ->where('documentList.documents.data.0.name', '100% insured.pdf'));

    $this->get(route('properties.documents.index', [$property, 'type' => 'project', 'sort' => 'oldest']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('documentList.documents.total', 16)
            ->where('documentList.documents.last_page', 2)
            ->where('documentList.documents.data.0.owner.type', 'project'));

    $this->get(route('properties.documents.index', [$property, 'type' => 'project', 'page' => 9]))
        ->assertRedirect(route('properties.documents.index', [$property, 'search' => '', 'type' => 'project', 'sort' => 'newest', 'page' => 2]));
});

it('downloads only documents of the route property and denies copied URLs after access is revoked', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $contractor = Contractor::factory()->for($property)->create();
    $attachment = Attachment::factory()->forContractor($contractor)->create();
    $other = Property::factory()->withMember($user)->create();
    $foreign = Attachment::factory()->forContractor(Contractor::factory()->for($other)->create())->create();
    Storage::disk('local')->put($attachment->storage_key, TestCase::pdfBytes());
    Storage::disk('local')->put($foreign->storage_key, TestCase::pdfBytes());
    $download = route('properties.documents.download', [$property, $attachment]);

    $this->get($download)->assertRedirect(route('login'));
    $this->actingAs($user)->get($download)->assertOk();
    $this->get(route('properties.documents.download', [$property, $foreign]))->assertNotFound();
    $this->get(route('properties.documents.preview', [$property, $foreign]))->assertNotFound();

    $property->users()->detach($user);

    $this->get($download)->assertNotFound();
    $this->get(route('properties.documents.preview', [$property, $attachment]))->assertNotFound();
    $this->get(route('properties.documents.index', $property))->assertNotFound();
    $this->get(route('properties.documents.download', [$other, $foreign]))->assertOk();
});

it('downloads formats without a safe preview instead of displaying them', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $attachment = Attachment::factory()->forContractor(Contractor::factory()->for($property)->create())->create([
        'original_name' => 'certificate.docx',
        'mime_type' => 'application/zip',
    ]);
    Storage::disk('local')->put($attachment->storage_key, 'PK');

    $this->actingAs($user)
        ->get(route('properties.documents.preview', [$property, $attachment]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/octet-stream')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertDownload('certificate.docx');
});

it('rolls back and re-applies the attachment targets migration', function () {
    // The quote coverage and comparison criteria migrations run after it.
    $this->artisan('migrate:rollback', ['--step' => 3])->assertSuccessful();
    expect(DB::getSchemaBuilder()->hasColumn('attachments', 'contractor_id'))->toBeFalse()
        ->and(DB::getSchemaBuilder()->hasColumn('attachments', 'project_id'))->toBeTrue();

    $this->artisan('migrate')->assertSuccessful();
    expect(DB::getSchemaBuilder()->hasColumns('attachments', ['contractor_id', 'quote_id', 'quote_version_id']))->toBeTrue();
});

it('refuses to roll back the attachment targets migration while contractor or quote documents exist', function () {
    $contractor = Contractor::factory()->create();
    $credential = Attachment::factory()->forContractor($contractor)->create();
    $quote = Quote::factory()->priced()->create();
    $original = Attachment::factory()->forQuote($quote, $quote->currentVersion)->create();

    // The quote coverage and comparison criteria migrations run after it and roll back first.
    expect(fn () => $this->artisan('migrate:rollback', ['--step' => 3])->run())
        ->toThrow(RuntimeException::class, 'Contractor and quote documents exist. Remove them before rolling back, or their owners would be lost.');

    expect(DB::getSchemaBuilder()->hasColumns('attachments', ['contractor_id', 'quote_id', 'quote_version_id']))->toBeTrue()
        ->and($credential->fresh()->contractor_id)->toBe($contractor->id)
        ->and($original->fresh()->only('quote_id', 'quote_version_id'))->toBe(['quote_id' => $quote->id, 'quote_version_id' => $quote->current_version_id]);
});
