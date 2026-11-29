<?php

use App\Http\Controllers\Admin\SwitchLocaleController;
use App\Http\Controllers\CspReportController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Site\CatalogPageController;
use App\Http\Controllers\Site\NotMeController;
use App\Http\Controllers\Site\ReceiptController;
use App\Http\Controllers\SpaController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('public.home'))->name('home');

Route::get('/health', HealthController::class)->name('health');
Route::get('/health/full', [HealthController::class, 'full'])->name('health.full');

foreach (['privacy' => 'Privacy policy', 'terms' => 'Terms of use'] as $page => $title) {
    Route::get("/{$page}", fn () => view('public.legal.show', ['page' => $page, 'title' => __($title), 'updated' => '2026-11-30']))->name($page);
}

// Stand-in for Zoom / Google Meet links made by the "Test" meeting account (FakeProvider).
Route::get('/demo-meeting/{id}', fn (string $id) => view('public.demo-meeting', ['id' => $id, 'host' => request()->boolean('host'),
    'student' => preg_match('/^[A-Z0-9]{6}$/', (string) request('student')) ? request('student') : null]))
    ->where('id', '[a-z0-9]{1,40}')->name('demo-meeting');

// Content security policy reports from browsers (SecurityHeaders): logged, no CSRF token.
Route::post('/csp-report', CspReportController::class)->middleware('throttle:30,1')
    ->withoutMiddleware([PreventRequestForgery::class])->name('csp-report');

// A payment receipt's check page (QR code on the printed receipt).
Route::get('/receipts/{code}', [ReceiptController::class, 'show'])->where('code', '[a-z0-9]{12}')
    ->middleware('throttle:30,1')->name('receipts.show');

// "This wasn't me" from the new-device email (signed link, works signed out).
Route::middleware(['signed', 'throttle:10,1'])->group(function () {
    Route::get('/account/not-me/{signIn}', [NotMeController::class, 'show'])->whereNumber('signIn')->name('security.not-me');
    Route::post('/account/not-me/{signIn}', [NotMeController::class, 'secure'])->whereNumber('signIn');
});

Route::get('/courses', [CatalogPageController::class, 'index'])->name('courses.index');
Route::get('/plans', [CatalogPageController::class, 'plans'])->name('plans');
Route::get('/courses/{slug}', [CatalogPageController::class, 'show'])->name('courses.show');

// Student and teacher app. The same build runs inside the mobile apps (Capacitor),
// so every screen lives in the SPA and talks to /api/v1 only.
Route::get('/app/{path?}', SpaController::class)->where('path', '.*')->name('app');

Route::get('/admin/locale/{locale}', SwitchLocaleController::class)
    ->middleware('auth')
    ->name('admin.locale');
