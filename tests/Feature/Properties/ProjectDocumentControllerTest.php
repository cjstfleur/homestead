<?php

use App\Models\Attachment;
use App\Models\Project;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
});

/**
 * Create an upload whose content type is detected from its bytes, like a real request.
 */
function realUpload(string $name, string $contents): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'upload');
    file_put_contents($path, $contents);

    return new UploadedFile($path, $name, null, null, true);
}

function pdfBytes(): string
{
    return "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
}

function documentsTab(Property $property, Project $project): string
{
    return route('properties.projects.show', [$property, $project, 'tab' => 'documents']);
}

it('stores an upload privately with its metadata and returns the original bytes to a member', function () {
    $user = User::factory()->create(['name' => 'Jordan Lee']);
    $property = Property::factory()->withMember($user)->create();
    $project = Project::factory()->for($property)->create();

    $this->actingAs($user)
        ->post(route('properties.projects.documents.store', [$property, $project]), [
            'document' => realUpload("Bathroom\x07 \u{202E}estimate.PDF", pdfBytes()),
        ])
        ->assertRedirect(documentsTab($property, $project));

    $attachment = $project->attachments()->sole();
    expect($attachment->property_id)->toBe($property->id)
        ->and($attachment->uploaded_by_id)->toBe($user->id)
        ->and($attachment->original_name)->toBe('Bathroom estimate.pdf')
        ->and($attachment->mime_type)->toBe('application/pdf')
        ->and($attachment->size)->toBe(strlen(pdfBytes()))
        ->and($attachment->disk)->toBe('local')
        ->and($attachment->storage_key)->toMatch('/^attachments\/[A-Za-z0-9]{40}$/')
        ->and(Storage::disk('local')->allFiles())->toBe([$attachment->storage_key]);

    $download = $this->get(route('properties.projects.documents.download', [$property, $project, $attachment]))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Type', 'application/octet-stream')
        ->assertDownload('Bathroom estimate.pdf');
    expect($download->streamedContent())->toBe(pdfBytes());

    $preview = $this->get(route('properties.projects.documents.preview', [$property, $project, $attachment]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    expect($preview->headers->get('Content-Disposition'))->toStartWith('inline;')
        ->and($preview->streamedContent())->toBe(pdfBytes());

    $this->get(documentsTab($property, $project))->assertInertia(fn (Assert $page) => $page
        ->component('projects/Show')
        ->where('taskList', null)
        ->has('documentList.documents.data', 1)
        ->where('documentList.documents.data.0.name', 'Bathroom estimate.pdf')
        ->where('documentList.documents.data.0.uploaded_by', 'Jordan Lee')
        ->where('documentList.documents.data.0.previewable', true)
        ->where('documentList.upload.extensions', array_keys(config('attachments.formats'))));
});

it('accepts text, spreadsheet and office content that detection labels generically', function (string $name, Closure $contents, string $mime) {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $project = Project::factory()->for($property)->create();

    $this->actingAs($user)->post(route('properties.projects.documents.store', [$property, $project]), [
        'document' => realUpload($name, $contents()),
    ])->assertSessionHasNoErrors();

    $attachment = $project->attachments()->sole();
    expect($attachment->mime_type)->toBe($mime)
        ->and($attachment->isPreviewable())->toBeFalse();
})->with([
    'JSON notes' => ['notes.txt', fn () => "{\"tile\": [\"north\", \"south\"]}\n", 'application/json'],
    'source code notes' => ['notes.txt', fn () => "#include <stdio.h>\nint main(void){return 0;}\n", 'text/x-c'],
    'quoted CSV' => ['quantities.csv', fn () => "\"item\",\"qty\"\n\"tile\",4\n", 'text/plain'],
    'generic zip DOCX' => ['scope.docx', function (): string {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('notes.txt', 'Scope of work');
        $zip->close();

        return (string) file_get_contents($path);
    }, 'application/zip'],
]);

it('downloads formats without a safe preview instead of displaying them', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $project = Project::factory()->for($property)->create();

    $this->actingAs($user)->post(route('properties.projects.documents.store', [$property, $project]), [
        'document' => realUpload('measurements.csv', "wall,width\nnorth,120\n"),
    ])->assertSessionHasNoErrors();

    $attachment = $project->attachments()->sole();

    $this->get(route('properties.projects.documents.preview', [$property, $project, $attachment]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/octet-stream')
        ->assertDownload('measurements.csv');
});

it('rejects invalid and oversized uploads without leaving a record or file', function (Closure $upload, string $message) {
    config(['attachments.max_kilobytes' => 1]);
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $project = Project::factory()->for($property)->create();

    $this->actingAs($user)
        ->post(route('properties.projects.documents.store', [$property, $project]), ['document' => $upload()])
        ->assertSessionHasErrors(['document' => $message]);

    expect(Attachment::query()->exists())->toBeFalse()
        ->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'missing file' => [fn () => null, 'Choose a document to upload.'],
    'unlisted extension' => [fn () => realUpload('page.html', '<script>alert(1)</script>'), 'Upload a PDF, JPG, JPEG, PNG, WEBP, HEIC, TXT, CSV, DOCX, XLSX file.'],
    'content disguised as a PDF' => [fn () => realUpload('estimate.pdf', '<html><script>alert(1)</script></html>'), 'The document contents do not match its file type.'],
    'oversized' => [fn () => realUpload('estimate.pdf', pdfBytes().str_repeat('0', 2048)), 'The document must not be larger than 1 KB.'],
]);

it('removes the record and its stored file', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $project = Project::factory()->for($property)->create();
    $this->actingAs($user)->post(route('properties.projects.documents.store', [$property, $project]), [
        'document' => realUpload('plan.pdf', pdfBytes()),
    ]);
    $attachment = $project->attachments()->sole();

    $this->delete(route('properties.projects.documents.destroy', [$property, $project, $attachment]))
        ->assertRedirect(documentsTab($property, $project));

    expect(Attachment::query()->exists())->toBeFalse()
        ->and(Storage::disk('local')->allFiles())->toBe([]);
    $this->get(route('properties.projects.documents.download', [$property, $project, $attachment]))->assertNotFound();
});

it('keeps documents of archived projects readable and blocks new uploads and removal', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $project = Project::factory()->for($property)->create(['archived_at' => now()]);
    $attachment = Attachment::factory()->for($project)->create(['property_id' => $property->id]);
    Storage::disk('local')->put($attachment->storage_key, pdfBytes());

    $this->actingAs($user)
        ->post(route('properties.projects.documents.store', [$property, $project]), [
            'document' => realUpload('late.pdf', pdfBytes()),
        ])
        ->assertSessionHasErrors(['document' => 'This project has been archived.']);
    $this->delete(route('properties.projects.documents.destroy', [$property, $project, $attachment]))
        ->assertSessionHasErrors(['document' => 'This project has been archived.']);

    $this->get(route('properties.projects.documents.download', [$property, $project, $attachment]))->assertOk();
    expect($project->attachments()->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles())->toBe([$attachment->storage_key]);
});

it('denies a copied document URL after membership is revoked', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $project = Project::factory()->for($property)->create();
    $attachment = Attachment::factory()->for($project)->create(['property_id' => $property->id]);
    Storage::disk('local')->put($attachment->storage_key, pdfBytes());
    $download = route('properties.projects.documents.download', [$property, $project, $attachment]);

    $this->get($download)->assertRedirect(route('login'));
    $this->actingAs($user)->get($download)->assertOk();
    $property->users()->detach($user);

    $this->get($download)->assertNotFound();
    $this->get(route('properties.projects.documents.preview', [$property, $project, $attachment]))->assertNotFound();
    $this->get(documentsTab($property, $project))->assertNotFound();
    $this->post(route('properties.projects.documents.store', [$property, $project]), [
        'document' => realUpload('plan.pdf', pdfBytes()),
    ])->assertNotFound();
    $this->delete(route('properties.projects.documents.destroy', [$property, $project, $attachment]))->assertNotFound();

    expect($project->attachments()->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles())->toBe([$attachment->storage_key]);
});

it('scopes document IDs to the route project and property', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $project = Project::factory()->for($property)->create();
    $sibling = Project::factory()->for($property)->create();
    $other = Property::factory()->withMember($user)->create();
    $foreignProject = Project::factory()->for($other)->create();
    $foreign = Attachment::factory()->for($foreignProject)->create(['property_id' => $other->id]);
    $siblingDocument = Attachment::factory()->for($sibling)->create(['property_id' => $property->id]);
    Storage::disk('local')->put($foreign->storage_key, pdfBytes());
    Storage::disk('local')->put($siblingDocument->storage_key, pdfBytes());

    $this->actingAs($user);

    foreach ([[$property, $project, $foreign], [$property, $project, $siblingDocument], [$property, $foreignProject, $foreign]] as $parameters) {
        $this->get(route('properties.projects.documents.download', $parameters))->assertNotFound();
        $this->get(route('properties.projects.documents.preview', $parameters))->assertNotFound();
        $this->delete(route('properties.projects.documents.destroy', $parameters))->assertNotFound();
    }

    $this->post(route('properties.projects.documents.store', [$property, $foreignProject]), [
        'document' => realUpload('plan.pdf', pdfBytes()),
    ])->assertNotFound();

    expect(Attachment::query()->count())->toBe(2)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(2);
});

it('rejects a document whose project belongs to another property at the database boundary', function () {
    $property = Property::factory()->create();
    $foreignProject = Project::factory()->create();

    expect(fn () => DB::transaction(fn () => Attachment::factory()->create([
        'property_id' => $property->id,
        'project_id' => $foreignProject->id,
    ])))->toThrow(QueryException::class);

    expect(Attachment::query()->exists())->toBeFalse();
});

it('deletes the stored file when the record cannot be saved', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $project = Project::factory()->for($property)->create();
    Attachment::creating(fn () => throw new RuntimeException('Database unavailable.'));

    expect(fn () => $this->actingAs($user)
        ->withoutExceptionHandling()
        ->post(route('properties.projects.documents.store', [$property, $project]), [
            'document' => realUpload('plan.pdf', pdfBytes()),
        ]))->toThrow(RuntimeException::class, 'Database unavailable.');

    expect(Attachment::query()->exists())->toBeFalse()
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('limits how many documents a user can upload per minute', function () {
    config(['attachments.uploads_per_minute' => 2]);
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $project = Project::factory()->for($property)->create();
    $store = route('properties.projects.documents.store', [$property, $project]);

    $this->actingAs($user);
    $this->post($store, ['document' => realUpload('one.pdf', pdfBytes())])->assertRedirect();
    $this->post($store, ['document' => realUpload('two.pdf', pdfBytes())])->assertRedirect();
    $this->post($store, ['document' => realUpload('three.pdf', pdfBytes())])->assertTooManyRequests();

    expect($project->attachments()->count())->toBe(2);
});

it('searches names literally, sorts and paginates documents within the project', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $project = Project::factory()->for($property)->create();
    $sibling = Project::factory()->for($property)->create();
    Attachment::factory()->for($sibling)->create(['property_id' => $property->id, 'original_name' => '100% tile.pdf']);
    Attachment::factory()->for($project)->create(['property_id' => $property->id, 'original_name' => '100% tile.pdf', 'created_at' => now()->subDay()]);
    Attachment::factory()->for($project)->create(['property_id' => $property->id, 'original_name' => '1000 tile.pdf']);
    Attachment::factory()->for($project)->count(15)->create(['property_id' => $property->id, 'original_name' => 'zz photo.png', 'created_at' => now()->subWeek()]);

    $this->actingAs($user)
        ->get(route('properties.projects.show', [$property, $project, 'tab' => 'documents', 'search' => '100%']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('documentList.documents.data', 1)
            ->where('documentList.documents.data.0.name', '100% tile.pdf'));

    $this->get(route('properties.projects.show', [$property, $project, 'tab' => 'documents', 'sort' => 'name']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('documentList.filters.sort', 'name')
            ->where('documentList.documents.total', 17)
            ->where('documentList.documents.data.0.name', '100% tile.pdf')
            ->where('documentList.documents.data.1.name', '1000 tile.pdf'));

    $this->get(route('properties.projects.show', [$property, $project, 'tab' => 'documents']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('documentList.filters.sort', 'newest')
            ->where('documentList.documents.data.0.name', '1000 tile.pdf')
            ->where('documentList.documents.data.1.name', '100% tile.pdf')
            ->where('documentList.documents.last_page', 2));

    $this->get(route('properties.projects.show', [$property, $project, 'tab' => 'documents', 'page' => 9]))
        ->assertRedirect(route('properties.projects.show', [$property, $project, 'tab' => 'documents', 'search' => '', 'sort' => 'newest', 'page' => 2]));
});
