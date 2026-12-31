<?php

use App\Http\Controllers\Engagements\DraftController;
use App\Http\Controllers\Engagements\EngagementController;
use App\Http\Controllers\Engagements\IndexController;
use App\Http\Controllers\Engagements\ReviewController;
use App\Http\Controllers\Engagements\SignController;
use App\Http\Controllers\Engagements\TeamController;
use Illuminate\Support\Facades\Route;

// فريق المشروع: عقود الخدمات فيه، وإنشاء عقد جديد. لمدير المشروع وحده.
Route::prefix('/projects/{project}/team')->group(function () {
    Route::get('/', TeamController::class)->name('projects.team');
    Route::get('/new', [DraftController::class, 'create'])->name('engagements.create');
    Route::post('/', [DraftController::class, 'store'])->middleware('throttle:forms')->name('engagements.store');
});

Route::prefix('/engagements')->name('engagements.')->group(function () {
    Route::get('/', IndexController::class)->name('index');

    Route::prefix('/{engagement}')->whereNumber('engagement')->group(function () {
        Route::get('/', [ReviewController::class, 'show'])->name('show');
        Route::get('/edit', [DraftController::class, 'edit'])->name('edit');
        Route::get('/pdf', [EngagementController::class, 'pdf'])->name('pdf');
        Route::get('/proof', [EngagementController::class, 'proof'])->name('proof');
        Route::get('/sign', [SignController::class, 'show'])->name('sign');
        Route::get('/sign/code', [SignController::class, 'code'])->name('code');

        Route::middleware('throttle:forms')->group(function () {
            Route::post('/', [DraftController::class, 'update'])->name('update');
            Route::post('/send', [DraftController::class, 'send'])->name('send');
            Route::post('/approve', [ReviewController::class, 'approve'])->name('approve');
            Route::post('/return', [ReviewController::class, 'giveBack'])->name('return');
            Route::post('/cancel', [EngagementController::class, 'cancel'])->name('cancel');
            Route::post('/end', [EngagementController::class, 'end'])->name('end');
            Route::post('/launch', [EngagementController::class, 'launch'])->name('launch');
            Route::post('/extend', [EngagementController::class, 'extend'])->name('extend');
            Route::post('/sign', [SignController::class, 'store'])->name('sign.store');
            Route::post('/sign/code', [SignController::class, 'confirm'])->name('code.confirm');
            Route::post('/sign/code/resend', [SignController::class, 'resend'])->name('code.resend');
        });
    });
});
