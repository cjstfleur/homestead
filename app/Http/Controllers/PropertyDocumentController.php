<?php

namespace App\Http\Controllers;

use App\Actions\DocumentFiles;
use App\Actions\ListPropertyDocuments;
use App\Models\Attachment;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The property's document index, and downloads for any of its documents. Each
 * request rechecks property membership, and documents resolve only within the
 * route's property.
 */
class PropertyDocumentController extends Controller
{
    public function __construct(private DocumentFiles $files) {}

    public function index(Request $request, Property $property, ListPropertyDocuments $listDocuments): Response|RedirectResponse
    {
        $list = $listDocuments($request, $property);
        $page = $list['documents'];

        if ($page->currentPage() > $page->lastPage()) {
            return redirect()->to($page->url($page->lastPage()));
        }

        return Inertia::render('documents/Index', [
            'property' => $property->only('id', 'name'),
            'documentList' => $list,
        ]);
    }

    public function download(Property $property, Attachment $attachment): StreamedResponse
    {
        return $this->files->response($attachment);
    }

    public function preview(Property $property, Attachment $attachment): StreamedResponse
    {
        return $this->files->response($attachment, preview: true);
    }
}
