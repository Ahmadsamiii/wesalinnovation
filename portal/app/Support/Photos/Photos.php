<?php

namespace App\Support\Photos;

use App\Enums\PhotoStatus;
use App\Enums\PortalSystem;
use App\Mail\ProfilePhotoMail;
use App\Models\ProfilePhoto;
use App\Models\User;
use App\Support\Access;
use App\Support\Roles\RoleHolders;
use App\Support\SafeMail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * الصورة الشخصية: يرفعها صاحبها مرة كل ستة أشهر على الأكثر، وتبقى معلقة حتى يعتمدها مسؤول الموارد البشرية.
 * لا تظهر إلا لصاحبها. والرفض لا يُحسب من المدة. الملف في تخزين خاص، ولا يُقدَّم إلا من طريق البوابة.
 */
class Photos
{
    public const ROLE = 'hr_officer';

    public const MONTHS = 6;

    public const MAX_KB = 2048;

    public const MIN_PIXELS = 400;

    /** @var array<string, string> */
    public const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png'];

    /** من يراجع الصور: مسؤول الموارد البشرية ومدير النظام. */
    public static function reviews(User $user): bool
    {
        return Access::isAdmin($user) || Access::holds($user, PortalSystem::Hr, self::ROLE);
    }

    /** لا يعتمد أحد صورته بنفسه، إلا مدير النظام إن لم يبق غيره يعتمدها. */
    public static function mayReview(User $by, ProfilePhoto $photo): bool
    {
        return self::reviews($by) && $photo->isPending()
            && (! $by->is($photo->user) || (Access::isAdmin($by) && self::reviewers($photo->user)->isEmpty()));
    }

    public static function pending(User $user): ?ProfilePhoto
    {
        return ProfilePhoto::where(['user_id' => $user->id, 'status' => PhotoStatus::Pending])->latest('id')->first();
    }

    /** موعد السماح بصورة جديدة، أو null إن كان الرفع متاحًا الآن. يُحسب من رفع آخر صورة معتمدة. */
    public static function nextChange(User $user): ?CarbonImmutable
    {
        $last = $user->photo;
        $next = $last === null ? null : CarbonImmutable::instance($last->created_at)->addMonths(self::MONTHS);

        return $next !== null && $next->isFuture() ? $next : null;
    }

    public static function canUpload(User $user): bool
    {
        return self::pending($user) === null && self::nextChange($user) === null;
    }

    /**
     * من تصله الصورة للاعتماد: مسؤولو الموارد البشرية، فإن لم يوجد أحد فمدير النظام. دون صاحب الصورة.
     *
     * @return Collection<int, User>
     */
    public static function reviewers(User $owner): Collection
    {
        $officers = RoleHolders::acting(PortalSystem::Hr, self::ROLE);
        $who = $officers->isNotEmpty() ? $officers : RoleHolders::acting(PortalSystem::Admin, 'system_admin');

        return $who->reject(fn (User $user): bool => $user->is($owner))->values();
    }

    /** يحفظ الصورة بعد تنظيفها ويبلّغ المراجعين. null إن لم تكن صورة سليمة. */
    public static function submit(User $user, UploadedFile $file): ?ProfilePhoto
    {
        $mime = (string) $file->getMimeType();
        $clean = PhotoFile::clean((string) file_get_contents($file->getRealPath()), $mime);

        if ($clean === null) {
            return null;
        }

        $path = 'profile-photos/'.$user->id.'/'.Str::random(40).'.'.self::TYPES[$mime];
        Storage::disk('local')->put($path, $clean);
        $photo = ProfilePhoto::create(['user_id' => $user->id, 'path' => $path, 'mime' => $mime]);

        foreach (self::reviewers($user) as $reviewer) {
            self::tell($reviewer, $photo, 'submitted', 'staff');
        }

        return $photo;
    }

    /** يعتمد الصورة، وتحلّ محل المعتمدة قبلها. */
    public static function approve(ProfilePhoto $photo, User $by): void
    {
        $old = ProfilePhoto::where(['user_id' => $photo->user_id, 'status' => PhotoStatus::Approved])->get();
        $photo->update(['status' => PhotoStatus::Approved, 'reviewed_by' => $by->id, 'reviewed_at' => now()]);

        foreach ($old as $previous) {
            Storage::disk('local')->delete($previous->path);
            $previous->delete();
        }

        self::tell($photo->user, $photo, 'approved', 'owner');
    }

    /** يرفض الصورة بسبب يُكتب لصاحبها، ويحذف الملف. */
    public static function reject(ProfilePhoto $photo, User $by, string $reason): void
    {
        $photo->update(['status' => PhotoStatus::Rejected, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'reason' => $reason]);
        Storage::disk('local')->delete($photo->path);
        self::tell($photo->user, $photo, 'rejected', 'owner');
    }

    /** يسحب صاحب الصورة طلبه المعلق. لا يُحسب من المدة. */
    public static function withdraw(ProfilePhoto $photo): void
    {
        Storage::disk('local')->delete($photo->path);
        $photo->delete();
    }

    /** إشعار البوابة وبريد واحد. لا يرمي: تعذّر البريد لا يمنع القرار. */
    private static function tell(User $to, ProfilePhoto $photo, string $event, string $audience): void
    {
        $mail = (new ProfilePhotoMail($photo, $event, $audience))->greet($to);

        SafeMail::send($to->inbox(), $mail, $to->locale ?: 'ar', $to->id);
    }
}
