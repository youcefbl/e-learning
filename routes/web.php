<?php

use App\Http\Controllers\Admin\SwitchLocaleController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Site\CatalogPageController;
use App\Http\Controllers\SpaController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('public.home'))->name('home');

Route::get('/health', HealthController::class)->name('health');

foreach (['privacy' => 'Privacy policy', 'terms' => 'Terms of use'] as $page => $title) {
    Route::get("/{$page}", fn () => view('public.legal.show', ['page' => $page, 'title' => __($title), 'updated' => '2026-11-29']))->name($page);
}

Route::get('/courses', [CatalogPageController::class, 'index'])->name('courses.index');
Route::get('/courses/{slug}', [CatalogPageController::class, 'show'])->name('courses.show');

// Student and teacher app. The same build runs inside the mobile apps (Capacitor),
// so every screen lives in the SPA and talks to /api/v1 only.
Route::get('/app/{path?}', SpaController::class)->where('path', '.*')->name('app');

Route::get('/admin/locale/{locale}', SwitchLocaleController::class)
    ->middleware('auth')
    ->name('admin.locale');
