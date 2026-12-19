<?php

use App\Http\Controllers\ComparisonCriterionController;
use App\Http\Controllers\ComparisonValueController;
use App\Http\Controllers\ContractorController;
use App\Http\Controllers\ContractorDocumentController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectDocumentController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\PropertyDocumentController;
use App\Http\Controllers\PropertyMemberController;
use App\Http\Controllers\QuoteAcceptanceController;
use App\Http\Controllers\QuoteComparisonController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\QuoteDocumentController;
use App\Http\Controllers\QuoteVersionController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Welcome', [
    'canRegister' => (bool) config('fortify.registration_enabled'),
]))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::get('properties', [PropertyController::class, 'index'])->name('properties.index');
    Route::post('properties', [PropertyController::class, 'store'])->name('properties.store');
    Route::get('properties/{property}', [PropertyController::class, 'show'])
        ->can('view', 'property')
        ->name('properties.show');
    Route::patch('properties/{property}', [PropertyController::class, 'update'])
        ->can('update', 'property')
        ->name('properties.update');
    Route::post('properties/{property}/archive', [PropertyController::class, 'archive'])
        ->can('update', 'property')
        ->name('properties.archive');
    Route::post('properties/{property}/restore', [PropertyController::class, 'restore'])
        ->can('update', 'property')
        ->name('properties.restore');
    Route::post('properties/{property}/select', [PropertyController::class, 'select'])
        ->can('view', 'property')
        ->name('properties.select');

    Route::prefix('properties/{property}/projects')->name('properties.projects.')
        ->scopeBindings()->can('view', 'property')->group(function () {
            Route::get('/', [ProjectController::class, 'index'])->name('index');
            Route::get('create', [ProjectController::class, 'create'])->name('create');
            Route::post('/', [ProjectController::class, 'store'])->name('store');
            Route::get('{project}', [ProjectController::class, 'show'])->name('show');
            Route::get('{project}/edit', [ProjectController::class, 'edit'])->name('edit');
            Route::patch('{project}', [ProjectController::class, 'update'])->name('update');
            Route::patch('{project}/status', [ProjectController::class, 'status'])->name('status');
            Route::post('{project}/archive', [ProjectController::class, 'archive'])->name('archive');
            Route::post('{project}/documents', [ProjectDocumentController::class, 'store'])
                ->middleware('throttle:attachment-uploads')
                ->name('documents.store');
            Route::get('{project}/documents/{attachment}', [ProjectDocumentController::class, 'download'])->name('documents.download');
            Route::get('{project}/documents/{attachment}/preview', [ProjectDocumentController::class, 'preview'])->name('documents.preview');
            Route::delete('{project}/documents/{attachment}', [ProjectDocumentController::class, 'destroy'])->name('documents.destroy');
            Route::get('{project}/quotes/create', [QuoteController::class, 'create'])->name('quotes.create');
            Route::get('{project}/quotes/compare', [QuoteComparisonController::class, 'show'])->name('quotes.compare');
            Route::post('{project}/comparison-criteria', [ComparisonCriterionController::class, 'store'])->name('comparison-criteria.store');
            Route::patch('{project}/comparison-criteria/{comparisonCriterion}', [ComparisonCriterionController::class, 'update'])->name('comparison-criteria.update');
            Route::patch('{project}/comparison-criteria/{comparisonCriterion}/position', [ComparisonCriterionController::class, 'position'])->name('comparison-criteria.position');
            Route::delete('{project}/comparison-criteria/{comparisonCriterion}', [ComparisonCriterionController::class, 'destroy'])->name('comparison-criteria.destroy');
            Route::post('{project}/quotes', [QuoteController::class, 'store'])->name('quotes.store');
            Route::get('{project}/quotes/{quote}', [QuoteController::class, 'show'])->name('quotes.show');
            Route::get('{project}/quotes/{quote}/edit', [QuoteController::class, 'edit'])->name('quotes.edit');
            Route::patch('{project}/quotes/{quote}', [QuoteController::class, 'update'])->name('quotes.update');
            Route::get('{project}/quotes/{quote}/versions/create', [QuoteVersionController::class, 'create'])->name('quotes.versions.create');
            Route::post('{project}/quotes/{quote}/versions', [QuoteVersionController::class, 'store'])->name('quotes.versions.store');
            Route::get('{project}/quotes/{quote}/versions/{version}', [QuoteVersionController::class, 'show'])->name('quotes.versions.show');
            Route::put('{project}/quotes/{quote}/versions/{version}/comparison-values', [ComparisonValueController::class, 'update'])->name('quotes.versions.comparison-values.update');
            Route::post('{project}/quotes/{quote}/versions/{version}/acceptances', [QuoteAcceptanceController::class, 'store'])->name('quotes.versions.acceptances.store');
            Route::post('{project}/quotes/{quote}/documents', [QuoteDocumentController::class, 'store'])
                ->middleware('throttle:attachment-uploads')
                ->name('quotes.documents.store');
            Route::post('{project}/quotes/{quote}/versions/{version}/documents', [QuoteDocumentController::class, 'storeForVersion'])
                ->middleware('throttle:attachment-uploads')
                ->name('quotes.versions.documents.store');
            Route::delete('{project}/quotes/{quote}/documents/{attachment}', [QuoteDocumentController::class, 'destroy'])->name('quotes.documents.destroy');
        });

    Route::get('properties/{property}/quotes', [QuoteController::class, 'index'])
        ->can('view', 'property')
        ->name('properties.quotes.index');

    Route::prefix('properties/{property}/tasks')->name('properties.tasks.')
        ->scopeBindings()->can('view', 'property')->group(function () {
            Route::get('/', [TaskController::class, 'index'])->name('index');
            Route::get('create', [TaskController::class, 'create'])->name('create');
            Route::post('/', [TaskController::class, 'store'])->name('store');
            Route::get('{task}/edit', [TaskController::class, 'edit'])->name('edit');
            Route::patch('{task}', [TaskController::class, 'update'])->name('update');
            Route::patch('{task}/status', [TaskController::class, 'status'])->name('status');
        });

    Route::prefix('properties/{property}/rooms')->name('properties.rooms.')
        ->scopeBindings()->can('view', 'property')->group(function () {
            Route::get('/', [RoomController::class, 'index'])->name('index');
            Route::post('/', [RoomController::class, 'store'])->name('store');
            Route::patch('{room}', [RoomController::class, 'update'])->name('update');
            Route::post('{room}/archive', [RoomController::class, 'archive'])->name('archive');
        });

    Route::prefix('properties/{property}/contractors')->name('properties.contractors.')
        ->scopeBindings()->can('view', 'property')->group(function () {
            Route::get('/', [ContractorController::class, 'index'])->name('index');
            Route::get('create', [ContractorController::class, 'create'])->name('create');
            Route::post('/', [ContractorController::class, 'store'])->name('store');
            Route::get('{contractor}', [ContractorController::class, 'show'])->name('show');
            Route::get('{contractor}/edit', [ContractorController::class, 'edit'])->name('edit');
            Route::patch('{contractor}', [ContractorController::class, 'update'])->name('update');
            Route::post('{contractor}/archive', [ContractorController::class, 'archive'])->name('archive');
            Route::post('{contractor}/documents', [ContractorDocumentController::class, 'store'])
                ->middleware('throttle:attachment-uploads')
                ->name('documents.store');
            Route::delete('{contractor}/documents/{attachment}', [ContractorDocumentController::class, 'destroy'])->name('documents.destroy');
        });

    Route::prefix('properties/{property}/documents')->name('properties.documents.')
        ->scopeBindings()->can('view', 'property')->group(function () {
            Route::get('/', [PropertyDocumentController::class, 'index'])->name('index');
            Route::get('{attachment}', [PropertyDocumentController::class, 'download'])->name('download');
            Route::get('{attachment}/preview', [PropertyDocumentController::class, 'preview'])->name('preview');
        });

    Route::get('properties/{property}/members', [PropertyMemberController::class, 'index'])
        ->can('view', 'property')
        ->name('properties.members.index');
    Route::post('properties/{property}/members', [PropertyMemberController::class, 'store'])
        ->can('manageMembers', 'property')
        ->middleware('throttle:20,1')
        ->name('properties.members.store');
    Route::scopeBindings()->group(function () {
        Route::patch('properties/{property}/members/{user}', [PropertyMemberController::class, 'update'])
            ->can('manageMembers', 'property')
            ->name('properties.members.update');
        Route::delete('properties/{property}/members/{user}', [PropertyMemberController::class, 'destroy'])
            ->can('manageMembers', 'property')
            ->name('properties.members.destroy');
    });
});

require __DIR__.'/settings.php';
