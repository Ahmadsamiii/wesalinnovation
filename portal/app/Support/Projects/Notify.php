<?php

namespace App\Support\Projects;

use App\Enums\UserStatus;
use App\Mail\PortalMail;
use App\Mail\ProjectNoticeMail;
use App\Models\Project;
use App\Models\ProjectGate;
use App\Models\User;
use App\Support\SafeMail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;

/** يرسل تنبيهات المشروع بعد الرد على الطلب، فلا ينتظر المستخدم خادم البريد. */
class Notify
{
    public static function owners(Project $project, string $key, ?Model $item = null): void
    {
        $owners = $project->members()->where('role', 'owner')->whereNull('stopped_at')->with('user')->get();

        foreach ($owners as $member) {
            self::send($member->user, new ProjectNoticeMail($project, $key, $item));
        }
    }

    public static function manager(Project $project, string $key, ?Model $item = null): void
    {
        $manager = User::find($project->manager_id);

        if ($manager !== null) {
            self::send($manager, new ProjectNoticeMail($project, $key, $item));
        }
    }

    /**
     * يرسل الآن إلى المالكين المفعّلين.
     *
     * @return array<int, int> أرقام من وصلهم، وفارغة إن لم يصل أحدًا
     */
    public static function now(Project $project, string $key, ?Model $item = null): array
    {
        return Gates::owners($project)->filter(fn (User $owner): bool => SafeMail::send(
            $owner->inbox(), (new ProjectNoticeMail($project, $key, $item))->greet($owner), $owner->locale ?: 'ar', $owner->id,
        ))->pluck('id')->values()->all();
    }

    /** بعد القرار: تنبيه المدير، وبدء المرحلة التالية. وتنبيه المالك بالضمني يعيده الأمر المجدول. */
    public static function decided(Project $project, ProjectGate $gate, string $decision): void
    {
        self::manager($project, $decision === 'changes' ? 'gate_changes' : ($decision === 'implicit' ? 'gate_implicit' : 'gate_approved'), $gate);

        if ($decision === 'changes') {
            return;
        }

        // نقطة الانطلاق لا تخص مرحلة، واعتمادها يبدأ الأولى.
        $next = $project->phases()->where('position', ($gate->phase_position ?? 0) + 1)->first();

        if ($next !== null) {
            self::owners($project, 'phase_started', $next);
        }
    }

    public static function send(User $user, Mailable $mail): void
    {
        if ($user->status === UserStatus::Suspended) {
            return;
        }

        $locale = $user->locale ?: 'ar';

        $mail instanceof PortalMail && $mail->greet($user);

        defer(fn () => SafeMail::send($user->inbox(), $mail, $locale, $user->id), always: true);
    }
}
