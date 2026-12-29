<?php

use App\Http\Controllers\ActivationController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\Projects\ProjectController;
use App\Http\Controllers\Projects\ProjectPeopleController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\TwoFactorController;
use Illuminate\Support\Facades\Route;

Route::get('/language/{locale}', LanguageController::class)->name('language');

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
        Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
        Route::get('/projects/{project}/people', [ProjectPeopleController::class, 'index'])->name('projects.people');
        Route::post('/projects/{project}/people/{member}/stop', [ProjectPeopleController::class, 'stop'])
            ->middleware('throttle:forms')->name('projects.people.stop');
    });
});
