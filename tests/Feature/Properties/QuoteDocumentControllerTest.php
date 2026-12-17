<?php

use App\Enums\PropertyRole;
use App\Models\Attachment;
use App\Models\Contractor;
use App\Models\Project;
use App\Models\Property;
use App\Models\Quote;
use App\Models\QuoteAcceptance;
use App\Models\QuoteVersion;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
});

/**
 * A member's property with a quote whose first estimate is version 1.
 *
 * @return array{0: User, 1: Property, 2: Project, 3: Quote}
 */
function quoteDocumentSetup(): array
{
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $project = Project::factory()->for($property)->create();
    $quote = Quote::factory()->for($project)->priced(845000, ['received_on' => '2026-12-03'])->create([
        'property_id' => $property->id,
        'contractor_id' => Contractor::factory()->for($property)->create()->id,
    ]);

    return [$user, $property, $project, $quote];
}

function storeVersionDocument(Property $property, Project $project, Quote $quote, QuoteVersion $version): string
{
    return route('properties.projects.quotes.versions.documents.store', [$property, $project, $quote, $version]);
}

/**
 * The original bytes a member downloads for a document.
 */
function downloadedBytes(TestCase $test, Property $property, Attachment $attachment): string
{
    return $test->get(route('properties.documents.download', [$property, $attachment]))
        ->assertOk()
        ->assertDownload($attachment->original_name)
        ->streamedContent();
}

it('keeps each revision\'s original PDF retrievable after revisions and permitted removals', function () {
    [$user, $property, $project, $quote] = quoteDocumentSetup();
    $first = $quote->currentVersion;
    $this->actingAs($user);

    $this->post(storeVersionDocument($property, $project, $quote, $first), [
        'document' => TestCase::realUpload('estimate-v1.pdf', TestCase::pdfBytes('first')),
    ])->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', 'Document added to version 1.');

    $this->post(route('properties.projects.quotes.versions.store', [$property, $project, $quote]), [
        'base_version' => 1,
        'amount' => '7900.25',
        'currency' => 'USD',
        'received_on' => '2026-12-10',
    ])->assertSessionHasNoErrors();
    $second = $quote->refresh()->currentVersion;

    $this->post(storeVersionDocument($property, $project, $quote, $second), [
        'document' => TestCase::realUpload('estimate-v2.pdf', TestCase::pdfBytes('second')),
    ])->assertSessionHasNoErrors();
    $this->post(storeVersionDocument($property, $project, $quote, $second), [
        'document' => TestCase::realUpload('draft.pdf', TestCase::pdfBytes('draft')),
    ])->assertSessionHasNoErrors();

    $original = $first->attachments()->sole();
    $draft = $second->attachments()->where('original_name', 'draft.pdf')->sole();
    $revised = $second->attachments()->where('original_name', 'estimate-v2.pdf')->sole();

    // Removing a document of the current version is permitted and leaves every other file in place.
    $this->delete(route('properties.projects.quotes.documents.destroy', [$property, $project, $quote, $draft]))
        ->assertRedirect(route('properties.projects.quotes.show', [$property, $project, $quote]))
        ->assertSessionHasNoErrors();

    // An earlier version keeps its documents and takes no new ones.
    $this->delete(route('properties.projects.quotes.documents.destroy', [$property, $project, $quote, $original]))
        ->assertSessionHasErrors(['document' => 'Version 1 is no longer the current estimate. Documents of earlier versions are kept as recorded; add new documents to version 2.']);
    $this->post(storeVersionDocument($property, $project, $quote, $first), [
        'document' => TestCase::realUpload('late.pdf', TestCase::pdfBytes('late')),
    ])->assertSessionHasErrors('document');

    expect(Attachment::query()->pluck('original_name')->sort()->values()->all())->toBe(['estimate-v1.pdf', 'estimate-v2.pdf'])
        ->and(Storage::disk('local')->allFiles())->toHaveCount(2)
        ->and(downloadedBytes($this, $property, $original))->toBe(TestCase::pdfBytes('first'))
        ->and(downloadedBytes($this, $property, $revised))->toBe(TestCase::pdfBytes('second'));

    $this->get(route('properties.projects.quotes.versions.show', [$property, $project, $quote, $first]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('documents.version.version', 1)
            ->where('documents.version.kept', 'earlier')
            ->where('documents.version.can_upload', false)
            ->where('documents.version.can_remove', false)
            ->has('documents.version.documents', 1)
            ->where('documents.version.documents.0.id', $original->id));
    $this->get(route('properties.projects.quotes.show', [$property, $project, $quote]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('documents.version.version', 2)
            ->where('documents.version.kept', null)
            ->where('documents.version.can_remove', true)
            ->has('documents.version.documents', 1)
            ->where('documents.version.documents.0.id', $revised->id));
});

it('keeps request documents with the quote when its first price arrives', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $project = Project::factory()->for($property)->create();
    $contractor = Contractor::factory()->for($property)->create();
    $quote = Quote::factory()->for($project)->create(['property_id' => $property->id, 'contractor_id' => $contractor->id]);
    $detail = route('properties.projects.quotes.show', [$property, $project, $quote]);

    $this->actingAs($user)->post(route('properties.projects.quotes.documents.store', [$property, $project, $quote]), [
        'document' => TestCase::realUpload('floor plan.pdf', TestCase::pdfBytes('plan')),
    ])->assertRedirect($detail)->assertSessionHasNoErrors();

    $this->get($detail)->assertInertia(fn (Assert $page) => $page
        ->where('documents.version', null)
        ->has('documents.request.documents', 1));

    $this->patch(route('properties.projects.quotes.update', [$property, $project, $quote]), [
        'title' => $quote->title,
        'contractor_id' => $contractor->id,
        'status' => 'received',
        'requested_on' => $quote->requested_on,
        'price_received' => true,
        'amount' => '8450',
        'received_on' => $quote->requested_on,
    ])->assertSessionHasNoErrors();

    $request = $quote->attachments()->sole();
    expect($request->quote_version_id)->toBeNull()
        ->and(downloadedBytes($this, $property, $request))->toBe(TestCase::pdfBytes('plan'));

    $this->get($detail)->assertInertia(fn (Assert $page) => $page
        ->where('documents.version.version', 1)
        ->has('documents.version.documents', 0)
        ->has('documents.request.documents', 1)
        ->where('documents.request.documents.0.name', 'floor plan.pdf')
        ->where('documents.request.can_remove', true));
});

it('locks an accepted version\'s documents against additions and removal', function () {
    [$user, $property, $project, $quote] = quoteDocumentSetup();
    $version = $quote->currentVersion;
    $estimate = Attachment::factory()->forQuote($quote, $version)->create();
    Storage::disk('local')->put($estimate->storage_key, TestCase::pdfBytes());
    QuoteAcceptance::factory()->create(['quote_version_id' => $version->id]);
    $message = 'Version 1 has been accepted, so its documents are kept as recorded. Record a revision to add documents.';

    $this->actingAs($user)
        ->delete(route('properties.projects.quotes.documents.destroy', [$property, $project, $quote, $estimate]))
        ->assertSessionHasErrors(['document' => $message]);
    $this->post(storeVersionDocument($property, $project, $quote, $version), [
        'document' => TestCase::realUpload('signed.pdf', TestCase::pdfBytes('signed')),
    ])->assertSessionHasErrors(['document' => $message]);

    expect(Attachment::query()->pluck('id')->all())->toBe([$estimate->id])
        ->and(Storage::disk('local')->allFiles())->toBe([$estimate->storage_key]);
    $this->get(route('properties.projects.quotes.show', [$property, $project, $quote]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('documents.version.kept', 'accepted')
            ->where('documents.version.can_upload', false)
            ->where('documents.version.can_remove', false));
});

it('rejects a file chosen for a version that another member has since revised', function () {
    [$user, $property, $project, $quote] = quoteDocumentSetup();
    $first = $quote->currentVersion;
    $chosenFor = storeVersionDocument($property, $project, $quote, $first);
    $quote->recordVersion(['amount_minor' => 790025, 'currency' => $first->currency, 'received_on' => '2026-12-10']);

    $this->actingAs($user)->post($chosenFor, [
        'document' => TestCase::realUpload('estimate-v1.pdf', TestCase::pdfBytes('first')),
    ])->assertSessionHasErrors(['document' => 'Version 1 is no longer the current estimate. Documents of earlier versions are kept as recorded; add new documents to version 2.']);

    expect(Attachment::query()->exists())->toBeFalse()
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('keeps documents of archived projects\' quotes readable and closed to changes', function () {
    [$user, $property, $project, $quote] = quoteDocumentSetup();
    $request = Attachment::factory()->forQuote($quote)->create();
    Storage::disk('local')->put($request->storage_key, TestCase::pdfBytes());
    $project->forceFill(['archived_at' => now()])->save();
    $message = 'This project has been archived. Its quotes are read-only.';

    $this->actingAs($user);
    $this->post(route('properties.projects.quotes.documents.store', [$property, $project, $quote]), [
        'document' => TestCase::realUpload('late.pdf', TestCase::pdfBytes()),
    ])->assertSessionHasErrors(['document' => $message]);
    $this->post(storeVersionDocument($property, $project, $quote, $quote->currentVersion), [
        'document' => TestCase::realUpload('late.pdf', TestCase::pdfBytes()),
    ])->assertSessionHasErrors(['document' => $message]);
    $this->delete(route('properties.projects.quotes.documents.destroy', [$property, $project, $quote, $request]))
        ->assertSessionHasErrors(['document' => $message]);

    expect(downloadedBytes($this, $property, $request))->toBe(TestCase::pdfBytes())
        ->and(Attachment::query()->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles())->toBe([$request->storage_key]);
    $this->get(route('properties.projects.quotes.show', [$property, $project, $quote]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('documents.request.can_upload', false)
            ->where('documents.request.can_remove', false)
            ->where('documents.version.can_upload', false));
});

it('rejects versions and documents of other quotes, other records and other properties', function () {
    [$user, $property, $project, $quote] = quoteDocumentSetup();
    $sibling = Quote::factory()->for($project)->priced()->create(['property_id' => $property->id]);
    $siblingDocument = Attachment::factory()->forQuote($sibling, $sibling->currentVersion)->create();
    $projectDocument = Attachment::factory()->for($project)->create(['property_id' => $property->id]);
    $contractorDocument = Attachment::factory()->forContractor($quote->contractor)->create();
    [, $otherProperty, $otherProject, $otherQuote] = quoteDocumentSetup();
    $otherProperty->users()->attach($user, ['role' => PropertyRole::Member]);

    $this->actingAs($user);

    foreach ([$siblingDocument, $projectDocument, $contractorDocument] as $document) {
        $this->delete(route('properties.projects.quotes.documents.destroy', [$property, $project, $quote, $document]))->assertNotFound();
    }

    $upload = fn () => ['document' => TestCase::realUpload('estimate.pdf', TestCase::pdfBytes())];
    $this->post(storeVersionDocument($property, $project, $quote, $sibling->currentVersion), $upload())->assertNotFound();
    $this->post(storeVersionDocument($property, $project, $otherQuote, $otherQuote->currentVersion), $upload())->assertNotFound();
    $this->post(route('properties.projects.quotes.documents.store', [$property, $otherProject, $otherQuote]), $upload())->assertNotFound();

    expect(Attachment::query()->count())->toBe(3)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('rejects quote documents that cross property or quote boundaries at the database', function () {
    [, $property, , $quote] = quoteDocumentSetup();
    [, , , $otherQuote] = quoteDocumentSetup();

    expect(fn () => DB::transaction(fn () => Attachment::factory()->forQuote($otherQuote)->create(['property_id' => $property->id])))
        ->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => Attachment::factory()->forQuote($quote, $otherQuote->currentVersion)->create()))
        ->toThrow(QueryException::class)
        ->and(fn () => Attachment::factory()->forQuote($quote)->create(['project_id' => $quote->project_id]))
        ->toThrow(LogicException::class, 'A document belongs to exactly one project, contractor or quote.');

    expect(Attachment::query()->exists())->toBeFalse();
});

it('rejects an invalid upload to a version without leaving a record or file', function () {
    [$user, $property, $project, $quote] = quoteDocumentSetup();

    $this->actingAs($user)
        ->post(storeVersionDocument($property, $project, $quote, $quote->currentVersion), [
            'document' => TestCase::realUpload('estimate.pdf', '<html><script>alert(1)</script></html>'),
        ])
        ->assertSessionHasErrors(['document' => 'The document contents do not match its file type.']);

    expect(Attachment::query()->exists())->toBeFalse()
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});
