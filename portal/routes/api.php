<?php

use App\Http\Controllers\Intake\OfferApprovalController;
use Illuminate\Support\Facades\Route;

// بلا جلسة ولا رمز CSRF: الطلب يُعرف بتوقيعه وحده.
Route::post('/intake/offer-approved', OfferApprovalController::class)->middleware('throttle:intake')->name('intake.offer');
