<?php

use App\Http\Controllers\AnalysisController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\RequirementController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::resource('projects', ProjectController::class);
    Route::resource('projects.documents', DocumentController::class)
        ->only(['store', 'show', 'destroy'])
        ->scoped();
    Route::resource('projects.analyses', AnalysisController::class)->only(['store']);
    Route::resource('projects.requirements', RequirementController::class)
        ->only(['update'])
        ->scoped();
});

require __DIR__.'/settings.php';
