<?php

use App\Http\Controllers\Admin\InvitationController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Middleware\RequireSystemAdmin;
use Illuminate\Support\Facades\Route;

Route::prefix('/admin')->name('admin.')->group(function () {
    // الدعوة لمدير النظام وللموارد البشرية، ويتحقق منها المتحكم.
    Route::get('/users/invite', [InvitationController::class, 'create'])->name('invite');
    Route::post('/users/invite', [InvitationController::class, 'store'])->middleware('throttle:forms')->name('invite.store');

    Route::middleware(RequireSystemAdmin::class)->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users');
        Route::get('/users/{user}', [UserController::class, 'show'])->whereNumber('user')->name('user');
        Route::get('/roles', [RoleController::class, 'index'])->name('roles');
        Route::get('/log', LogController::class)->name('log');

        Route::middleware('throttle:forms')->group(function () {
            Route::post('/users/{user}/roles', [UserController::class, 'roles'])->whereNumber('user')->name('user.roles');
            Route::post('/users/{user}/suspend', [UserController::class, 'suspend'])->whereNumber('user')->name('user.suspend');
            Route::post('/users/{user}/restore', [UserController::class, 'restore'])->whereNumber('user')->name('user.restore');
            Route::post('/roles', [RoleController::class, 'save'])->name('roles.save');
        });
    });
});
