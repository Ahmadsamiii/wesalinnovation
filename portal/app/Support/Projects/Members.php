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
    /** حد من يدعوهم الداعي الواحد، ومنهم من أُوقف، فلا تُستعمل الدعوة لإرسال البريد بلا حد. */
    private const LIMIT = 10;

    /** الرد واحد سواء كان للبريد حساب أم لا، فلا يُعرف منه من له حساب. */
    public static function invite(Project $project, string $email, string $name, User $by): bool
    {
        $email = mb_strtolower($email);
        $user = User::where('email', $email)->first();
        $member = $user === null ? null : $project->members()->where('user_id', $user->id)->first();

        // عضو قائم لا يتغير، ولا يعيد الداعي إلا من أوقفه هو.
        if ($member !== null) {
            if ($member->stopped_at !== null && $member->stopped_by === $by->id && $member->invited_by === $by->id) {
                self::restore($member, $by);
            }

            return true;
        }

        if ($project->members()->where('invited_by', $by->id)->count() >= self::LIMIT) {
            return false;
        }

        // موظفو الشركة يصلون بأدوارهم، لا بدعوة العميل. وإضافتهم إن كان لهم حساب تكشف من له حساب.
        if (CompanyEmail::isCompany($email) || $user?->status === UserStatus::Suspended) {
            return true;
        }

        $user ??= ApprovalIntake::client($email, ['name' => $name]);
        $project->members()->create([
            'user_id' => $user->id, 'role' => MemberRole::Viewer, 'invited_by' => $by->id, 'invited_name' => $name,
        ]);
        $project->events()->create(['user_id' => $by->id, 'type' => 'member_invited', 'meta' => ['member' => $user->id]]);
        self::welcome($project, $user);

        return true;
    }

    /** يضيف مدير المشروع صاحب اعتماد لم يُربط حسابه مالكًا، بعد أن يتحقق أنه من الجهة. */
    public static function admit(Project $project, OfferApproval $approval, User $by): bool
    {
        $contact = ['name' => $approval->approver_name, 'phone' => $approval->approver_phone];

        return self::own($project, $approval->approver_email, $contact, $by);
    }

    /**
     * يضيف المدير مالكًا للمشروع. بريد الشركة وحساب الموظف لا يملكان مشروع عميل.
     *
     * @param  array{name: string, phone?: ?string}  $contact
     */
    public static function own(Project $project, string $email, array $contact, User $by): bool
    {
        $email = mb_strtolower($email);
        $user = User::where('email', $email)->first();

        if (CompanyEmail::isCompany($email) || ($user !== null && ! $user->isClient())) {
            return false;
        }

        $user ??= ApprovalIntake::client($email, $contact);
        self::reactivate($user);
        $project->members()->updateOrCreate(['user_id' => $user->id], [
            'role' => MemberRole::Owner, 'invited_by' => null, 'stopped_at' => null, 'stopped_by' => null,
        ]);
        $project->events()->create(['user_id' => $by->id, 'type' => 'member_admitted', 'meta' => ['member' => $user->id]]);
        self::welcome($project, $user);

        return true;
    }

    /** يعيد من أُوقف. يستدعيه من له حق إيقافه. */
    public static function restore(ProjectMember $member, User $by): void
    {
        if ($member->stopped_at === null) {
            return;
        }

        $project = Project::findOrFail($member->project_id);
        $person = $member->user;
        self::reactivate($person);
        $member->update(['stopped_at' => null, 'stopped_by' => null]);
        $project->events()->create(['user_id' => $by->id, 'type' => 'member_restored', 'meta' => ['member' => $person->id]]);
        Audit::record(AuditAction::MemberRestored, $person, meta: ['project' => $project->id, 'by' => $by->id]);
        self::welcome($project, $person);
    }

    /** حساب العميل الموقوف لانتهاء عضويته يعود كما كان. حساب الموظف لا يُمس من هنا. */
    private static function reactivate(User $user): void
    {
        if ($user->isClient() && $user->status === UserStatus::Suspended) {
            $user->forceFill(['status' => $user->password === null ? UserStatus::Invited : UserStatus::Active])->save();
        }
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
