<?php

use App\Http\Controllers\PropertyController;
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
});

require __DIR__.'/settings.php';
