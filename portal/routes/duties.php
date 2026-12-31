<?php

use App\Http\Controllers\Duties\DutyController;
use App\Http\Controllers\Duties\ListController;
use App\Http\Middleware\RequireDutyAccess;
use Illuminate\Support\Facades\Route;

// الالتزامات النظامية: لمن له دور فيها، وغيره يُجاب 404.
Route::middleware(RequireDutyAccess::class)->prefix('/duties')->name('duties.')->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/calendar', [ListController::class, 'calendar'])->name('calendar');
    Route::get('/archive', [ListController::class, 'archive'])->name('archive');

    Route::get('/{occurrence}', [DutyController::class, 'show'])->whereNumber('occurrence')->name('show');
    Route::get('/{occurrence}/proofs/{proof}', [DutyController::class, 'download'])->whereNumber(['occurrence', 'proof'])->name('download');

    Route::middleware('throttle:forms')->group(function () {
        Route::post('/{occurrence}', [DutyController::class, 'save'])->whereNumber('occurrence')->name('save');
        Route::post('/{occurrence}/proofs', [DutyController::class, 'proof'])->whereNumber('occurrence')->name('proof');
        Route::post('/{occurrence}/done', [DutyController::class, 'done'])->whereNumber('occurrence')->name('done');
        Route::post('/{occurrence}/reopen', [DutyController::class, 'reopen'])->whereNumber('occurrence')->name('reopen');
        Route::post('/rules/{rule}/event', [DutyController::class, 'event'])->whereNumber('rule')->name('event');
        Route::post('/rules/{rule}/check', [DutyController::class, 'check'])->whereNumber('rule')->name('check');
    });
});
