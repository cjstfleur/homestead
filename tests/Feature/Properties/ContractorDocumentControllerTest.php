<?php

use App\Models\Attachment;
use App\Models\Contractor;
use App\Models\Property;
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

it('shows license and insurance documents on the contractor profile with their original bytes', function () {
    $user = User::factory()->create(['name' => 'Jordan Lee']);
    $property = Property::factory()->withMember($user)->create();
    $contractor = Contractor::factory()->for($property)->create();
    $profile = route('properties.contractors.show', [$property, $contractor]);

    $this->actingAs($user);
    foreach (['license.pdf' => 'license', 'insurance.pdf' => 'insurance'] as $name => $marker) {
        $this->post(route('properties.contractors.documents.store', [$property, $contractor]), [
            'document' => TestCase::realUpload($name, TestCase::pdfBytes($marker)),
        ])->assertRedirect($profile)->assertSessionHasNoErrors();
    }

    [$license, $insurance] = $contractor->attachments()->orderBy('id')->get()->all();
    expect($license->property_id)->toBe($property->id)
        ->and($license->project_id)->toBeNull()
        ->and($license->uploaded_by_id)->toBe($user->id);

    $this->get($profile)->assertInertia(fn (Assert $page) => $page
        ->component('contractors/Show')
        ->where('documents.can_manage', true)
        ->has('documents.documents', 2)
        ->where('documents.documents.0.name', 'license.pdf')
        ->where('documents.documents.0.uploaded_by', 'Jordan Lee')
        ->where('documents.documents.1.name', 'insurance.pdf'));

    $download = $this->get(route('properties.documents.download', [$property, $insurance]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/octet-stream')
        ->assertDownload('insurance.pdf');
    expect($download->streamedContent())->toBe(TestCase::pdfBytes('insurance'));

    $preview = $this->get(route('properties.documents.preview', [$property, $license]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    expect($preview->headers->get('Content-Disposition'))->toStartWith('inline;')
        ->and($preview->streamedContent())->toBe(TestCase::pdfBytes('license'));
});

it('removes a credential document and its stored file only', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $contractor = Contractor::factory()->for($property)->create();
    [$kept, $removed] = Attachment::factory()->forContractor($contractor)->count(2)->create()->all();
    Storage::disk('local')->put($kept->storage_key, TestCase::pdfBytes('kept'));
    Storage::disk('local')->put($removed->storage_key, TestCase::pdfBytes('removed'));

    $this->actingAs($user)
        ->delete(route('properties.contractors.documents.destroy', [$property, $contractor, $removed]))
        ->assertRedirect(route('properties.contractors.show', [$property, $contractor]))
        ->assertInertiaFlash('toast.message', 'Document removed.');

    expect($contractor->attachments()->pluck('id')->all())->toBe([$kept->id])
        ->and(Storage::disk('local')->allFiles())->toBe([$kept->storage_key]);
    $this->get(route('properties.documents.download', [$property, $removed]))->assertNotFound();
});

it('keeps an archived contractor\'s documents readable and closed to changes', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $contractor = Contractor::factory()->for($property)->create(['archived_at' => now()]);
    $attachment = Attachment::factory()->forContractor($contractor)->create();
    Storage::disk('local')->put($attachment->storage_key, TestCase::pdfBytes());
    $message = 'This contractor has been archived. The profile is read-only.';

    $this->actingAs($user)
        ->post(route('properties.contractors.documents.store', [$property, $contractor]), [
            'document' => TestCase::realUpload('late.pdf', TestCase::pdfBytes()),
        ])
        ->assertSessionHasErrors(['document' => $message]);
    $this->delete(route('properties.contractors.documents.destroy', [$property, $contractor, $attachment]))
        ->assertSessionHasErrors(['document' => $message]);

    $this->get(route('properties.documents.download', [$property, $attachment]))->assertOk();
    $this->get(route('properties.contractors.show', [$property, $contractor]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('documents.can_manage', false)
            ->has('documents.documents', 1));
    expect(Storage::disk('local')->allFiles())->toBe([$attachment->storage_key]);
});

it('rejects invalid credential uploads without leaving a record or file', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $contractor = Contractor::factory()->for($property)->create();

    $this->actingAs($user)
        ->post(route('properties.contractors.documents.store', [$property, $contractor]), [
            'document' => TestCase::realUpload('license.html', '<script>alert(1)</script>'),
        ])
        ->assertSessionHasErrors('document');

    expect(Attachment::query()->exists())->toBeFalse()
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('scopes contractor documents to the route contractor and property', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $contractor = Contractor::factory()->for($property)->create();
    $sibling = Contractor::factory()->for($property)->create();
    $siblingDocument = Attachment::factory()->forContractor($sibling)->create();
    $other = Property::factory()->withMember($user)->create();
    $foreignContractor = Contractor::factory()->for($other)->create();
    $foreignDocument = Attachment::factory()->forContractor($foreignContractor)->create();

    $this->actingAs($user);
    $this->delete(route('properties.contractors.documents.destroy', [$property, $contractor, $siblingDocument]))->assertNotFound();
    $this->delete(route('properties.contractors.documents.destroy', [$property, $foreignContractor, $foreignDocument]))->assertNotFound();
    $this->post(route('properties.contractors.documents.store', [$property, $foreignContractor]), [
        'document' => TestCase::realUpload('license.pdf', TestCase::pdfBytes()),
    ])->assertNotFound();

    expect(Attachment::query()->count())->toBe(2)
        ->and(Storage::disk('local')->allFiles())->toBe([])
        ->and(fn () => DB::transaction(fn () => Attachment::factory()->forContractor($foreignContractor)->create(['property_id' => $property->id])))
        ->toThrow(QueryException::class);
});
