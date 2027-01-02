<?php

namespace App\Http\Controllers;

use App\Models\ProfilePhoto;
use App\Support\Photos\Photos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** الصورة الشخصية من حساب صاحبها: رفعها وسحب طلبها وعرضها له ولمن يراجعها. */
class AccountPhotoController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->validate(
            ['photo' => ['required', 'file', 'mimetypes:'.implode(',', array_keys(Photos::TYPES)), 'max:'.Photos::MAX_KB]],
            ['photo.required' => __('photos.error.required'), 'photo.mimetypes' => __('photos.error.type'), 'photo.max' => __('photos.error.size'), 'photo.uploaded' => __('photos.error.size')],
        );

        return match (true) {
            ! Photos::canUpload($user) => back()->with('error', __('photos.error.closed')),
            ! $this->bigEnough($request->file('photo')) => back()->withErrors(['photo' => __('photos.error.small', ['pixels' => Photos::MIN_PIXELS])]),
            Photos::submit($user, $request->file('photo')) === null => back()->withErrors(['photo' => __('photos.error.broken')]),
            default => redirect()->route('account')->with('notice', __('photos.sent')),
        };
    }

    public function destroy(Request $request): RedirectResponse
    {
        $photo = Photos::pending($request->user());
        $photo === null || Photos::withdraw($photo);

        return redirect()->route('account')->with('notice', __('photos.withdrawn'));
    }

    /** صاحب الصورة يراها، ومن يراجعها يراها ما دامت معلقة. لا أحد غيرهما. */
    public function show(Request $request, ProfilePhoto $photo): StreamedResponse
    {
        $user = $request->user();
        abort_unless($photo->user_id === $user->id || Photos::mayReview($user, $photo) || (Photos::reviews($user) && $photo->isPending()), 404);
        abort_unless(Storage::disk('local')->exists($photo->path), 404);

        return Storage::disk('local')->response($photo->path, null, [
            'Content-Type' => $photo->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=300',
        ]);
    }

    private function bigEnough(UploadedFile $file): bool
    {
        $size = @getimagesize($file->getRealPath());

        return $size !== false && min($size[0], $size[1]) >= Photos::MIN_PIXELS;
    }
}
