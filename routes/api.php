<?php

use App\Http\Controllers\Api\V1\AppConfigController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\HomeController;
use App\Http\Controllers\Api\V1\LearningController;
use App\Http\Controllers\Api\V1\LiveClassController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\SubscriptionController;
use App\Http\Controllers\Api\V1\Teacher\CourseController as TeacherCourseController;
use App\Http\Controllers\Api\V1\Teacher\GroupController;
use App\Http\Controllers\Api\V1\Teacher\LessonController as TeacherLessonController;
use App\Http\Controllers\Api\V1\Teacher\LiveClassController as TeacherLiveClassController;
use App\Http\Controllers\Api\V1\Teacher\ModuleController as TeacherModuleController;
use App\Http\Controllers\Api\V1\TwoFactorController;
use App\Http\Controllers\Api\V1\UploadController;
use Illuminate\Support\Facades\Route;

/*
| API v1, used by the web app (/app) and the mobile apps. JSON only.
| Breaking changes go to /api/v2; v1 stays while old app versions are in use.
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('app-config', AppConfigController::class)->name('app-config');

    Route::get('plans', [SubscriptionController::class, 'plans'])->name('plans');

    Route::prefix('catalog')->name('catalog.')->group(function () {
        Route::get('courses', [CatalogController::class, 'index'])->name('courses');
        Route::get('courses/{slug}', [CatalogController::class, 'show'])->name('courses.show');
        Route::get('filters', [CatalogController::class, 'filters'])->name('filters');
    });

    Route::prefix('auth')->name('auth.')->group(function () {
        Route::get('session', [AuthController::class, 'session'])->name('session');
        Route::middleware('throttle:login')->group(function () {
            Route::post('login', [AuthController::class, 'login'])->name('login');
            Route::post('token', [AuthController::class, 'token'])->name('token');
            Route::post('register', [AuthController::class, 'register'])->name('register');
        });
        Route::post('two-factor', [AuthController::class, 'twoFactor'])->middleware('throttle:two-factor')->name('two-factor');

        Route::middleware('throttle:auth-mail')->group(function () {
            Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->name('forgot-password');
            Route::post('reset-password', [AuthController::class, 'resetPassword'])->name('reset-password');
        });
        Route::post('verify-email/{id}/{hash}', [AuthController::class, 'verifyEmail'])
            ->middleware('throttle:6,1')->whereNumber('id')->name('verify-email');
    });

    Route::middleware(['auth:sanctum', 'active', 'signed-in'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/verification-notification', [AuthController::class, 'resendVerification'])
            ->middleware('throttle:auth-mail')->name('auth.verification-notification');

        Route::get('me', [MeController::class, 'show'])->name('me');
        Route::patch('me', [MeController::class, 'update'])->name('me.update');
        Route::put('me/password', [MeController::class, 'password'])->name('me.password');

        Route::post('me/two-factor', [TwoFactorController::class, 'enable'])->name('me.two-factor.enable');
        Route::post('me/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('me.two-factor.confirm');
        Route::delete('me/two-factor', [TwoFactorController::class, 'disable'])->name('me.two-factor.disable');
        Route::post('me/two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('me.two-factor.recovery-codes');

        Route::get('auth/devices', [DeviceController::class, 'index'])->name('devices');
        Route::put('auth/devices/current', [DeviceController::class, 'updateCurrent'])->name('devices.current');
        Route::delete('auth/devices/{device}', [DeviceController::class, 'destroy'])->whereNumber('device')->name('devices.destroy');
        Route::post('auth/devices/sign-out-others', [DeviceController::class, 'signOutOthers'])->name('devices.sign-out-others');

        Route::get('home', HomeController::class)->name('home');
        Route::get('me/badges', [NotificationController::class, 'badges'])->name('me.badges');
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('notifications/{id}/read', [NotificationController::class, 'read'])->whereUuid('id')->name('notifications.read');
        Route::get('my/subscription', [SubscriptionController::class, 'show'])->name('my.subscription');
        Route::post('subscription-requests', [SubscriptionController::class, 'request'])->middleware('throttle:10,1')->name('subscription-requests.store');
        Route::delete('subscription-requests/{subscriptionRequest}', [SubscriptionController::class, 'cancelRequest'])->name('subscription-requests.destroy');

        Route::middleware('verified.api')->group(function () {
            // Learning.
            Route::post('courses/{course}/enroll', [LearningController::class, 'enroll'])->name('courses.enroll');
            Route::get('my/courses', [LearningController::class, 'myCourses'])->name('my.courses');
            Route::get('courses/{slug}/outline', [LearningController::class, 'outline'])->name('courses.outline');
            Route::get('lessons/{lesson}', [LearningController::class, 'lesson'])->name('lessons.show');
            Route::put('lessons/{lesson}/progress', [LearningController::class, 'saveProgress'])->middleware('throttle:120,1')->name('lessons.progress');
            Route::get('lessons/{lesson}/pdf', [LearningController::class, 'pdf'])->name('lessons.pdf');
            Route::get('resources/{resource}/download', [LearningController::class, 'download'])->name('resources.download');

            // Messages.
            Route::get('conversations', [ConversationController::class, 'index'])->name('conversations.index');
            Route::get('support/conversation', [ConversationController::class, 'support'])->name('support.conversation');
            Route::get('support/inbox', [ConversationController::class, 'inbox'])->name('support.inbox');
            Route::get('conversations/{conversation}', [ConversationController::class, 'show'])->name('conversations.show');
            Route::patch('conversations/{conversation}', [ConversationController::class, 'update'])->name('conversations.update');
            Route::get('conversations/{conversation}/messages', [ConversationController::class, 'messages'])->name('conversations.messages');
            Route::post('conversations/{conversation}/messages', [ConversationController::class, 'send'])->middleware('throttle:30,1')->name('conversations.send');
            Route::post('conversations/{conversation}/read', [ConversationController::class, 'read'])->name('conversations.read');
            Route::patch('messages/{message}', [ConversationController::class, 'edit'])->name('messages.update');
            Route::delete('messages/{message}', [ConversationController::class, 'destroy'])->name('messages.destroy');

            // Live classes.
            Route::get('live-classes', [LiveClassController::class, 'index'])->name('live.index');
            Route::get('live-classes/{liveClass}', [LiveClassController::class, 'show'])->name('live.show');
            Route::post('live-classes/{liveClass}/join', [LiveClassController::class, 'join'])->middleware('throttle:30,1')->name('live.join');

            Route::post('uploads', [UploadController::class, 'store'])->middleware('throttle:60,1')->name('uploads.store');
            Route::post('uploads/{uuid}/complete', [UploadController::class, 'complete'])->whereUuid('uuid')->name('uploads.complete');

            // Teacher course builder.
            Route::prefix('teacher')->name('teacher.')->group(function () {
                Route::get('courses', [TeacherCourseController::class, 'index'])->name('courses.index');
                Route::post('courses', [TeacherCourseController::class, 'store'])->name('courses.store');
                Route::get('courses/{course}', [TeacherCourseController::class, 'show'])->name('courses.show');
                Route::patch('courses/{course}', [TeacherCourseController::class, 'update'])->name('courses.update');
                Route::delete('courses/{course}', [TeacherCourseController::class, 'destroy'])->name('courses.destroy');
                Route::post('courses/{course}/submit', [TeacherCourseController::class, 'submit'])->name('courses.submit');
                Route::put('courses/{course}/teachers', [TeacherCourseController::class, 'teachers'])->name('courses.teachers');
                Route::put('courses/{course}/order', [TeacherModuleController::class, 'reorder'])->name('courses.order');

                Route::post('courses/{course}/modules', [TeacherModuleController::class, 'store'])->name('modules.store');
                Route::patch('modules/{module}', [TeacherModuleController::class, 'update'])->name('modules.update');
                Route::delete('modules/{module}', [TeacherModuleController::class, 'destroy'])->name('modules.destroy');

                Route::post('modules/{module}/lessons', [TeacherLessonController::class, 'store'])->name('lessons.store');
                Route::get('lessons/{lesson}', [TeacherLessonController::class, 'show'])->name('lessons.show');
                Route::patch('lessons/{lesson}', [TeacherLessonController::class, 'update'])->name('lessons.update');
                Route::delete('lessons/{lesson}', [TeacherLessonController::class, 'destroy'])->name('lessons.destroy');
                Route::post('lessons/{lesson}/resources', [TeacherLessonController::class, 'addResource'])->name('lessons.resources.store');
                Route::delete('resources/{resource}', [TeacherLessonController::class, 'removeResource'])->name('resources.destroy');

                Route::get('groups', [GroupController::class, 'index'])->name('groups.index');
                Route::get('groups/{group}/roster', [GroupController::class, 'roster'])->name('groups.roster');

                Route::get('live-options', [TeacherLiveClassController::class, 'options'])->name('live.options');
                Route::post('live-classes', [TeacherLiveClassController::class, 'store'])->name('live.store');
                Route::patch('live-classes/{liveClass}', [TeacherLiveClassController::class, 'update'])->name('live.update');
                Route::post('live-classes/{liveClass}/cancel', [TeacherLiveClassController::class, 'cancel'])->name('live.cancel');
                Route::post('live-classes/{liveClass}/retry', [TeacherLiveClassController::class, 'retry'])->name('live.retry');
                Route::get('live-classes/{liveClass}/attendance', [TeacherLiveClassController::class, 'attendance'])->name('live.attendance');
                Route::put('live-classes/{liveClass}/attendance/{attendance}', [TeacherLiveClassController::class, 'assignAttendance'])->name('live.attendance.assign');
            });
        });
    });
});
