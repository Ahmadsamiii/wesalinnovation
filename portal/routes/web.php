<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountPhotoController;
use App\Http\Controllers\ActivationController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\Meetings\MeetController;
use App\Http\Controllers\Meetings\MeetingController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\Projects\CommentController;
use App\Http\Controllers\Projects\FileController;
use App\Http\Controllers\Projects\GateController;
use App\Http\Controllers\Projects\ProjectController;
use App\Http\Controllers\Projects\ProjectPeopleController;
use App\Http\Controllers\Projects\WorkController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\Support\SupportController;
use App\Http\Controllers\ThemeController;
use App\Http\Controllers\TourController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\VerifyController;
use App\Http\Controllers\VerifyLookupController;
use Illuminate\Support\Facades\Route;

Route::get('/language/{locale}', LanguageController::class)->name('language');
Route::get('/theme/{theme}', ThemeController::class)->name('theme');

// التحقق من وثيقة صدرت من البوابة: يفتحه رمز QR فيها، بلا حساب.
Route::get('/verify', VerifyLookupController::class)->middleware('throttle:forms')->name('verify.lookup');
Route::get('/verify/{code}', VerifyController::class)->where('code', '[A-Za-z0-9-]{8,16}')->middleware('throttle:forms')->name('verify');

// تحديد موعد الاجتماع: رابط موقّع لكل عرض، يفتحه من عنده الرابط بلا حساب.
Route::controller(MeetController::class)->prefix('/kickoff/{offer}')->whereAlphaNumeric('offer')->group(function () {
    Route::get('/', 'show')->middleware('throttle:forms')->defaults('kickoff', true)->name('kickoff');
    Route::post('/', 'store')->middleware('throttle:meet')->defaults('kickoff', true)->name('kickoff.store');
});

Route::controller(MeetController::class)->prefix('/meet/{offer}')->whereAlphaNumeric('offer')->group(function () {
    Route::get('/', 'show')->middleware('throttle:forms')->name('meet');
    Route::post('/', 'store')->middleware('throttle:meet')->name('meet.store');
});

Route::middleware(['guest', 'throttle:forms'])->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::controller(TwoFactorController::class)->prefix('two-factor')->group(function () {
        Route::get('/', 'show')->name('two-factor');
        Route::get('/options', 'options')->name('two-factor.options');
        Route::post('/method', 'choose')->name('two-factor.method');
        Route::post('/resend', 'resend')->name('two-factor.resend');
        Route::post('/', 'verify')->name('two-factor.verify');
    });

    Route::controller(PasswordResetController::class)->group(function () {
        Route::get('/forgot-password', 'request')->name('password.request');
        Route::post('/forgot-password', 'email')->name('password.email');
        Route::get('/reset-password/{token}', 'edit')->name('password.reset');
        Route::post('/reset-password/{token}', 'update')->name('password.update');
    });

    Route::post('/activate/resend', [ActivationController::class, 'resend'])->name('activate.resend');
    Route::get('/activate/{token}', [ActivationController::class, 'show'])->name('activate');
    Route::post('/activate/{token}', [ActivationController::class, 'store'])->name('activate.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
    Route::post('/session/ping', [SessionController::class, 'ping'])->name('session.ping');
    Route::post('/session/expire', [SessionController::class, 'expire'])->name('session.expire');
    Route::post('/tour', TourController::class)->name('tour');

    Route::controller(SetupController::class)->prefix('setup')->name('setup.')->middleware('throttle:forms')
        ->group(function () {
            Route::get('/', 'methods')->name('methods');
            Route::post('/', 'saveMethods')->name('methods.store');
            Route::get('/app', 'app')->name('app');
            Route::post('/app', 'verifyApp')->name('app.verify');
            Route::get('/mail', 'mail')->name('mail');
            Route::post('/mail', 'verifyMail')->name('mail.verify');
            Route::post('/mail/resend', 'resendMail')->name('mail.resend');
            Route::get('/codes', 'codes')->name('codes');
            Route::post('/codes', 'confirmCodes')->name('codes.confirm');
            Route::get('/done', 'done')->name('done');
        });

    Route::get('/', HomeController::class)->middleware('setup.done')->name('home');

    Route::middleware('setup.done')->group(function () {
        require __DIR__.'/admin.php';
        require __DIR__.'/contracts.php';
        require __DIR__.'/engagements.php';
        require __DIR__.'/duties.php';

        Route::get('/account', AccountController::class)->name('account');
        Route::controller(AccountPhotoController::class)->prefix('/account/photo')->name('account.photo')->group(function () {
            Route::post('/', 'store')->middleware('throttle:forms')->name('.store');
            Route::delete('/', 'destroy')->name('.withdraw');
            Route::get('/{photo}', 'show')->whereNumber('photo')->name('.show');
        });

        Route::controller(SupportController::class)->prefix('/support')->name('support.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/new', 'create')->name('create');
            Route::get('/track', 'track')->middleware('throttle:forms')->name('track');
            Route::get('/{ticket}', 'show')->whereNumber('ticket')->name('show');
            Route::middleware('throttle:forms')->group(function () {
                Route::post('/', 'store')->name('store');
                Route::post('/{ticket}/reply', 'reply')->whereNumber('ticket')->name('reply');
                Route::post('/{ticket}/close', 'close')->whereNumber('ticket')->name('close');
                Route::post('/{ticket}/reopen', 'reopen')->whereNumber('ticket')->name('reopen');
            });
        });

        Route::controller(NoticeController::class)->prefix('/notices')->name('notices.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/bell', 'bell')->name('bell');
            Route::get('/{notice}', 'open')->whereNumber('notice')->name('open');
            Route::post('/read', 'readAll')->middleware('throttle:forms')->name('read-all');
            Route::post('/{notice}/read', 'read')->whereNumber('notice')->middleware('throttle:forms')->name('read');
        });

        Route::controller(MeetingController::class)->prefix('/meetings')->name('meetings.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/hours', 'hours')->middleware('throttle:forms')->name('hours');
            Route::post('/{meeting}/invite', 'invite')->whereNumber('meeting')->middleware('throttle:forms')->name('invite');
            Route::post('/{meeting}/cancel', 'cancel')->whereNumber('meeting')->middleware('throttle:forms')->name('cancel');
        });

        Route::controller(ProjectController::class)->prefix('/projects/{project}')->name('projects.')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/meeting', 'meeting')->name('meeting');
            Route::get('/roadmap', 'roadmap')->name('roadmap');
            Route::get('/deliverables', 'deliverables')->name('deliverables');
            Route::get('/approvals', 'approvals')->name('approvals');
            Route::get('/needs', 'needs')->name('needs');
            Route::get('/files', 'files')->name('files');
        });
        Route::get('/projects/{project}/people', [ProjectPeopleController::class, 'index'])->name('projects.people');
        Route::get('/projects/{project}/files/{file}', [FileController::class, 'download'])->name('projects.download');

        Route::middleware('throttle:forms')->prefix('/projects/{project}')->name('projects.')->group(function () {
            Route::post('/people', [ProjectPeopleController::class, 'invite'])->name('people.invite');
            Route::post('/people/owner', [ProjectPeopleController::class, 'owner'])->name('people.owner');
            Route::post('/people/{member}/restore', [ProjectPeopleController::class, 'restore'])->name('people.restore');
            Route::post('/approvals/{approval}/admit', [ProjectPeopleController::class, 'admit'])->name('people.admit');
            Route::post('/people/{member}/stop', [ProjectPeopleController::class, 'stop'])->name('people.stop');
            Route::post('/gates/{gate}/open', [GateController::class, 'open'])->name('gates.open');
            Route::post('/gates/{gate}/decide', [GateController::class, 'decide'])->name('gates.decide');
            Route::post('/advance', [WorkController::class, 'advance'])->name('advance');
            Route::post('/contract/undo', [WorkController::class, 'undoContract'])->name('contract.undo');
            Route::post('/kickoff', [WorkController::class, 'kickoff'])->name('kickoff');
            Route::post('/tasks/{task}', [WorkController::class, 'task'])->name('tasks.update');
            Route::post('/needs/{need}/done', [WorkController::class, 'need'])->name('needs.done');
            Route::post('/payments/{payment}/paid', [WorkController::class, 'paid'])->name('payments.paid');
            Route::post('/needs/{need}/files', [FileController::class, 'need'])->name('needs.upload');
            Route::post('/deliverables/{deliverable}/files', [FileController::class, 'deliverable'])->name('deliverables.upload');
            Route::post('/files', [FileController::class, 'document'])->name('documents.upload');
            Route::post('/comments', [CommentController::class, 'store'])->name('comments.store');
        });
    });
});
