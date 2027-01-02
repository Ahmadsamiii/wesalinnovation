<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PhotoStatus;
use App\Http\Controllers\Controller;
use App\Models\ProfilePhoto;
use App\Support\Photos\Photos;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** اعتماد الصور الشخصية: لمسؤول الموارد البشرية ومدير النظام. الأقدم طلبًا أولًا. */
class PhotoReviewController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(Photos::reviews($request->user()), 404);

        return view('admin.photos', [
            'user' => $request->user(),
            'photos' => ProfilePhoto::with('user')->where('status', PhotoStatus::Pending)->orderBy('id')->get(),
        ]);
    }

    public function approve(Request $request, ProfilePhoto $photo): RedirectResponse
    {
        abort_unless(Photos::mayReview($request->user(), $photo), 404);
        Photos::approve($photo, $request->user());

        return back()->with('notice', __('photos.review.approved'));
    }

    public function reject(Request $request, ProfilePhoto $photo): RedirectResponse
    {
        abort_unless(Photos::mayReview($request->user(), $photo), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']], ['reason.required' => __('photos.review.reason_required'), 'reason.max' => __('photos.review.reason_long')]);
        Photos::reject($photo, $request->user(), trim($data['reason']));

        return back()->with('notice', __('photos.review.rejected'));
    }
}
