<?php

use App\Http\Controllers\Admin\DutySettingsController;
use App\Http\Controllers\Admin\InvitationController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\PhotoReviewController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SupportQueueController;
use App\Http\Controllers\Admin\TemplateController;
use App\Http\Controllers\Admin\TemplatesController;
use App\Http\Controllers\Admin\TemplateSwitchController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Middleware\RequireSystemAdmin;
use Illuminate\Support\Facades\Route;

Route::prefix('/admin')->name('admin.')->group(function () {
    // الدعوة لمدير النظام وللموارد البشرية، ويتحقق منها المتحكم.
    Route::get('/users/invite', [InvitationController::class, 'create'])->name('invite');
    Route::post('/users/invite', [InvitationController::class, 'store'])->middleware('throttle:forms')->name('invite.store');

    // طابور الدعم الفني لمدير النظام ومسؤول الدعم، ويتحقق منه المتحكم.
    Route::get('/support', SupportQueueController::class)->name('support');

    // اعتماد الصور الشخصية لمسؤول الموارد البشرية ومدير النظام، ويتحقق منه المتحكم.
    Route::get('/photos', [PhotoReviewController::class, 'index'])->name('photos');
    Route::middleware('throttle:forms')->group(function () {
        Route::post('/photos/{photo}/approve', [PhotoReviewController::class, 'approve'])->whereNumber('photo')->name('photos.approve');
        Route::post('/photos/{photo}/reject', [PhotoReviewController::class, 'reject'])->whereNumber('photo')->name('photos.reject');
    });

    Route::middleware(RequireSystemAdmin::class)->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users');
        Route::get('/users/{user}', [UserController::class, 'show'])->whereNumber('user')->name('user');
        Route::get('/roles', [RoleController::class, 'index'])->name('roles');
        Route::get('/log', LogController::class)->name('log');

        // الالتزامات النظامية: بيانات الشركة وقواعد الالتزامات.
        Route::get('/duties', [DutySettingsController::class, 'index'])->name('duties');
        Route::get('/duties/rules/new', [DutySettingsController::class, 'create'])->name('duties.new');
        Route::get('/duties/rules/{rule}', [DutySettingsController::class, 'edit'])->whereNumber('rule')->name('duties.rule');

        Route::middleware('throttle:forms')->group(function () {
            Route::post('/users/{user}/roles', [UserController::class, 'roles'])->whereNumber('user')->name('user.roles');
            Route::post('/users/{user}/suspend', [UserController::class, 'suspend'])->whereNumber('user')->name('user.suspend');
            Route::post('/users/{user}/restore', [UserController::class, 'restore'])->whereNumber('user')->name('user.restore');
            Route::post('/roles', [RoleController::class, 'save'])->name('roles.save');
            Route::post('/duties/facts', [DutySettingsController::class, 'facts'])->name('duties.facts');
            Route::post('/duties/rules', [DutySettingsController::class, 'store'])->name('duties.store');
            Route::post('/duties/rules/{rule}', [DutySettingsController::class, 'update'])->whereNumber('rule')->name('duties.update');
            Route::post('/duties/rules/{rule}/review', [DutySettingsController::class, 'review'])->whereNumber('rule')->name('duties.review');
        });
    });
});

/*
 * قوالب الرسائل. {channel} قناة من MessageChannel (وغيرها 404)، و{template} مفتاح القالب أو general للقالب العام في البريد،
 * و{variant} نسخة من MessageVariant. وما كان {template} فيه اختياريًا يشمل القناة كلها حين يغيب.
 */
Route::middleware(RequireSystemAdmin::class)->prefix('/admin/templates')->name('templates.')
    ->where(['template' => '[a-z_]+(\.[a-z0-9_]+)?', 'variant' => 'ar-m|ar-f|en-m|en-f|all', 'change' => '[0-9]+'])->group(function () {
        Route::get('/general/{variant?}', [TemplateController::class, 'general'])->name('general');
        Route::get('/{channel}/history', [TemplateController::class, 'history'])->name('history');
        Route::get('/{channel}/edit/{template}/{variant?}', [TemplateController::class, 'show'])->name('show');
        Route::get('/{channel}/edit/{template}/{variant}/preview', [TemplateController::class, 'preview'])->name('preview');
        // الحفظ التلقائي أثناء الكتابة يتكرر أكثر من بقية الطلبات، والتجربة ترسل بريدًا فعليًا.
        Route::post('/{channel}/edit/{template}/{variant}/draft', [TemplateController::class, 'draft'])->middleware('throttle:120,1,templates-draft')->name('draft');
        Route::post('/{channel}/edit/{template}/{variant}/test', [TemplateController::class, 'test'])->middleware('throttle:5,10,templates-test')->name('test');

        Route::middleware('throttle:forms')->group(function () {
            Route::post('/history/{change}/restore', [TemplateController::class, 'revert'])->name('version.restore');
            Route::post('/{channel}/publish/{template?}', [TemplateController::class, 'publish'])->name('publish');
            Route::post('/{channel}/discard/{template?}', [TemplateController::class, 'discard'])->name('discard');
            Route::post('/{channel}/restore/{template?}', [TemplateController::class, 'restore'])->name('restore');
            Route::post('/{channel}/switch', [TemplateSwitchController::class, 'channel'])->name('channel');
            Route::post('/{channel}/switch/{template}', [TemplateSwitchController::class, 'template'])->name('toggle');
        });

        Route::get('/{channel?}', [TemplatesController::class, 'index'])->name('index');
    });
