<?php

namespace App\Support\Projects;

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

    /** بعد القرار: تنبيه المدير، وبدء المرحلة التالية، وما يلزم المالك. */
    public static function decided(Project $project, ProjectGate $gate, string $decision): void
    {
        self::manager($project, $decision === 'changes' ? 'gate_changes' : ($decision === 'implicit' ? 'gate_implicit' : 'gate_approved'), $gate);

        if ($decision === 'implicit') {
            self::owners($project, 'gate_implicit', $gate);
        }

        if ($decision === 'changes' || $gate->phase_position === null) {
            return;
        }

        $next = $project->phases()->where('position', $gate->phase_position + 1)->first();

        if ($next !== null) {
            self::owners($project, 'phase_started', $next);
        }
    }

    public static function send(User $user, Mailable $mail): void
    {
        $locale = $user->locale ?: 'ar';

        defer(fn () => SafeMail::send($user->email, $mail, $locale, $user->id), always: true);
    }
}
