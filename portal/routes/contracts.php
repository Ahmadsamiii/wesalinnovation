<?php

use App\Http\Controllers\Contracts\ContractController;
use App\Http\Controllers\Contracts\ContractIndexController;
use App\Http\Controllers\Contracts\DetailsController;
use App\Http\Controllers\Contracts\DraftController;
use App\Http\Controllers\Contracts\NoteController;
use App\Http\Controllers\Contracts\ReviewController;
use App\Http\Controllers\Contracts\SealController;
use App\Http\Controllers\Contracts\SignController;
use App\Http\Controllers\Contracts\TemplateController;
use Illuminate\Support\Facades\Route;

Route::get('/contracts', ContractIndexController::class)->name('contracts.index');

Route::controller(TemplateController::class)->prefix('/contracts/templates')->name('contracts.templates')->group(function () {
    Route::get('/', 'index');
    Route::get('/{template}', 'edit')->name('.edit');
    Route::post('/', 'store')->middleware('throttle:forms')->name('.store');
    Route::post('/{template}', 'update')->middleware('throttle:forms')->name('.update');
});

Route::prefix('/projects/{project}/contract')->name('contract.')->group(function () {
    Route::get('/', [ContractController::class, 'show'])->name('show');
    Route::get('/read', [ContractController::class, 'read'])->name('read');
    Route::get('/pdf', [ContractController::class, 'pdf'])->name('pdf');
    Route::get('/file', [ContractController::class, 'file'])->name('file');
    Route::get('/authorization', [DetailsController::class, 'authorization'])->name('authorization');
    Route::get('/draft/new', [DraftController::class, 'template'])->name('template');
    Route::get('/draft', [DraftController::class, 'edit'])->name('draft');
    Route::get('/sign', [SignController::class, 'show'])->name('sign');
    Route::get('/sign/code', [SignController::class, 'code'])->name('code');

    Route::middleware('throttle:forms')->group(function () {
        Route::post('/details', [DetailsController::class, 'store'])->name('details');
        Route::post('/details/return', [DetailsController::class, 'giveBack'])->name('details.return');
        Route::post('/details/change', [DetailsController::class, 'change'])->name('details.change');
        Route::post('/seal', [SealController::class, 'store'])->name('seal');
        Route::post('/seal/remove', [SealController::class, 'destroy'])->name('seal.remove');
        Route::post('/request', [ContractController::class, 'request'])->name('request');
        Route::post('/draft', [DraftController::class, 'store'])->name('create');
        Route::post('/draft/party', [DraftController::class, 'party'])->name('draft.party');
        Route::post('/draft/part', [DraftController::class, 'save'])->name('draft.save');
        Route::post('/draft/send', [DraftController::class, 'send'])->name('draft.send');
        Route::post('/review', ReviewController::class)->name('review');
        Route::post('/sign', [SignController::class, 'store'])->name('sign.store');
        Route::post('/sign/return', [DetailsController::class, 'reopen'])->name('sign.return');
        Route::post('/sign/code', [SignController::class, 'confirm'])->name('code.confirm');
        Route::post('/sign/code/resend', [SignController::class, 'resend'])->name('code.resend');
        Route::post('/notes', [NoteController::class, 'store'])->name('notes.store');
        Route::patch('/notes/{note}', [NoteController::class, 'update'])->name('notes.update');
        Route::delete('/notes/{note}', [NoteController::class, 'destroy'])->name('notes.destroy');
        Route::post('/notes/{note}/resolve', [NoteController::class, 'resolve'])->name('notes.resolve');
    });
});
