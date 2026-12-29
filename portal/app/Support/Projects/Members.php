<?php

namespace App\Support\Projects;

use App\Enums\AuditAction;
use App\Enums\LinkPurpose;
use App\Enums\MemberRole;
use App\Enums\UserStatus;
use App\Mail\InvitationMail;
use App\Mail\ProjectNoticeMail;
use App\Models\OfferApproval;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Support\AccountLinks;
use App\Support\Audit;
use App\Support\CompanyEmail;
use App\Support\Intake\ApprovalIntake;
use App\Support\SignIn;
use Illuminate\Support\Facades\DB;

/** دعوة المطّلعين وإيقاف أعضاء العميل. */
class Members
{
    /** حد المطّلعين النشطين لكل داعٍ، فلا تُستعمل الدعوة لإرسال البريد بلا حد. */
    private const LIMIT = 10;

    /** الرد واحد سواء كان للبريد حساب أم لا، فلا يُعرف منه من له حساب. */
    public static function invite(Project $project, string $email, string $name, User $by): bool
    {
        if ($project->members()->where('invited_by', $by->id)->whereNull('stopped_at')->count() >= self::LIMIT) {
            return false;
        }

        $email = mb_strtolower($email);
        $user = User::where('email', $email)->first();

        if ($user?->status === UserStatus::Suspended || ($user === null && CompanyEmail::isCompany($email))) {
            return true;
        }

        $user ??= ApprovalIntake::client($email, ['name' => $name]);
        $member = $project->members()->where('user_id', $user->id)->first();

        // عضو قائم لا يتغير، ومن أوقفه مدير المشروع لا يعيده العميل.
        if ($member !== null && ($member->stopped_at === null || $member->stopped_by === $project->manager_id)) {
            return true;
        }

        $project->members()->updateOrCreate(['user_id' => $user->id], [
            'role' => MemberRole::Viewer, 'invited_by' => $by->id, 'stopped_at' => null, 'stopped_by' => null,
        ]);
        $project->events()->create(['user_id' => $by->id, 'type' => 'member_invited', 'meta' => ['member' => $user->id]]);
        self::welcome($project, $user);

        return true;
    }

    /** مدير المشروع يضيف صاحب اعتماد ثانٍ مالكًا، بعد أن يتحقق أنه من الجهة. */
    public static function admit(Project $project, OfferApproval $approval, User $by): bool
    {
        $email = $approval->approver_email;
        $user = User::where('email', $email)->first();

        if ($user?->status === UserStatus::Suspended || ($user === null && CompanyEmail::isCompany($email))) {
            return false;
        }

        $user ??= ApprovalIntake::client($email, ['name' => $approval->approver_name, 'phone' => $approval->approver_phone]);
        $project->members()->updateOrCreate(['user_id' => $user->id], [
            'role' => MemberRole::Owner, 'invited_by' => null, 'stopped_at' => null, 'stopped_by' => null,
        ]);
        $project->events()->create(['user_id' => $by->id, 'type' => 'member_admitted', 'meta' => ['ref' => $approval->ref]]);
        self::welcome($project, $user);

        return true;
    }

    /** يخرج من المشروع ومعه من دعاهم، وتنتهي جلسات من لم يبق له مشروع. */
    public static function stop(ProjectMember $member, User $by): void
    {
        if ($member->stopped_at !== null) {
            return;
        }

        DB::transaction(function () use ($member, $by): void {
            self::end($member, $by);
            ProjectMember::where('project_id', $member->project_id)->where('invited_by', $member->user_id)
                ->whereNull('stopped_at')->get()->each(fn (ProjectMember $invitee) => self::end($invitee, $by));
        });
    }

    private static function end(ProjectMember $member, User $by): void
    {
        $member->update(['stopped_at' => now(), 'stopped_by' => $by->id]);
        $person = $member->user;
        Project::findOrFail($member->project_id)->events()->create([
            'user_id' => $by->id, 'type' => 'member_stopped', 'meta' => ['member' => $person->id],
        ]);
        Audit::record(AuditAction::OwnerStopped, $person, meta: ['project' => $member->project_id, 'by' => $by->id]);

        if (! $person->isClient() || ProjectMember::where('user_id', $person->id)->whereNull('stopped_at')->exists()) {
            return;
        }

        $person->forceFill(['status' => UserStatus::Suspended])->save();
        AccountLinks::revoke($person, LinkPurpose::Invite);
        AccountLinks::revoke($person, LinkPurpose::Reset);
        SignIn::endAllSessions($person);
    }

    private static function welcome(Project $project, User $user): void
    {
        if (! $user->isClient() || $user->status !== UserStatus::Invited) {
            Notify::send($user, new ProjectNoticeMail($project, 'added'));

            return;
        }

        $token = AccountLinks::issue($user, LinkPurpose::Invite, now()->addHours(config('portal.invite_hours')));
        Notify::send($user, new InvitationMail($user, route('activate', $token)));
    }
}
