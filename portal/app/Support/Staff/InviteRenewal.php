<?php

namespace App\Support\Staff;

use App\Enums\AuditAction;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Engagement;
use App\Models\ProjectMember;
use App\Models\RoleAssignment;
use App\Models\User;

/**
 * من يصله رابط تفعيل جديد من غير أن يرسله إليه أحد: بطلبه من صفحة الرابط المنتهي، أو مع رسالة عقد.
 * العميل ما دام في مشروع. ومقدم الخدمة ما دام عقده ينتظر توقيعه. والموظف إن كان له دور ودعاه أحد قبل أيام، فقد يكون بريده الشخصي مكتوبًا خطأ.
 * ومدير النظام لا يصله رابط إلا ممن يدعوه.
 */
class InviteRenewal
{
    /** أيام بعد انتهاء الدعوة يتجدد فيها رابطها. */
    private const DAYS = 7;

    public static function allows(?User $user): bool
    {
        if ($user?->status !== UserStatus::Invited) {
            return false;
        }

        // ومن أُعيد عقده لأنه ليس المفوّض أُوقفت عضويته، فلا يحيي رابطه بنفسه.
        if ($user->isClient()) {
            return ProjectMember::where('user_id', $user->id)->whereNull('stopped_at')->exists();
        }

        // لا عضوية لمقدم الخدمة قبل التوقيع الأخير، فالعقد الذي وصل إليه هو ما يجدد رابطه.
        if ($user->isProvider()) {
            return Engagement::where(['user_id' => $user->id, 'step' => 'person'])->exists();
        }

        $roles = RoleAssignment::where('user_id', $user->id)->pluck('role');

        return $roles->isNotEmpty() && ! $roles->contains('system_admin') && self::invitedLately($user);
    }

    /**
     * الدعوة التي أرسلها أحد وحدها تُحسب، فلا تمدد رسائل العقود ولا طلبات صاحبها المدة.
     * ومن أُوقف حسابه بعدها ثم أُعيد تلزمه دعوة جديدة.
     */
    private static function invitedLately(User $user): bool
    {
        $suspended = (int) AuditLog::where(['user_id' => $user->id, 'action' => AuditAction::AccountSuspended])->max('id');

        return AuditLog::where(['user_id' => $user->id, 'action' => AuditAction::Invited])->whereNull('meta->with')
            ->where('id', '>', $suspended)->where('created_at', '>', now()->subHours(config('portal.invite_hours'))->subDays(self::DAYS))->exists();
    }
}
