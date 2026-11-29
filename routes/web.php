<?php

use App\Http\Controllers\Admin\SwitchLocaleController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\SpaController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('public.home'))->name('home');

Route::get('/health', HealthController::class)->name('health');

Route::get('/courses', [\App\Http\Controllers\Site\CatalogPageController::class, 'index'])->name('courses.index');
Route::get('/courses/{slug}', [\App\Http\Controllers\Site\CatalogPageController::class, 'show'])->name('courses.show');

// Student and teacher app. The same build runs inside the mobile apps (Capacitor),
// so every screen lives in the SPA and talks to /api/v1 only.
Route::get('/app/{path?}', SpaController::class)->where('path', '.*')->name('app');

Route::get('/admin/locale/{locale}', SwitchLocaleController::class)
    ->middleware('auth')
    ->name('admin.locale');
