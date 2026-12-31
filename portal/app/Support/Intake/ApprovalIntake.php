<?php

namespace App\Support\Intake;

use App\Enums\AccountKind;
use App\Enums\AuditAction;
use App\Enums\MemberRole;
use App\Enums\UserStatus;
use App\Models\OfferApproval;
use App\Models\Project;
use App\Models\User;
use App\Support\Audit;
use App\Support\CompanyEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** ينفّذ اعتمادًا واردًا مرة واحدة: مشروع واحد للعرض، وحساب واحد لمن اعتمده. */
class ApprovalIntake
{
    /**
     * @param  array<string, mixed>  $approval
     * @return array{OfferApproval, bool} الاعتماد، وهل أُنشئ المشروع الآن.
     */
    public static function handle(array $approval): array
    {
        // طلبان متزامنان: أحدهما يُنشئ، والآخر يصطدم بقفل أو بمفتاح مكرر فيعيد المحاولة ويقرأ ما أُنشئ.
        try {
            return DB::transaction(fn (): array => self::apply($approval), 3);
        } catch (UniqueConstraintViolationException) {
            return DB::transaction(fn (): array => self::apply($approval), 3);
        }
    }

    /**
     * @param  array<string, mixed>  $approval
     * @return array{OfferApproval, bool}
     */
    private static function apply(array $approval): array
    {
        if ($known = OfferApproval::where('ref', $approval['ref'])->first()) {
            return [$known, false];
        }

        $project = Project::where('offer_code', $approval['offer'])->lockForUpdate()->first();

        if ($project !== null) {
            return [self::second($project, $approval), false];
        }

        $template = OfferTemplate::load($approval['offer']);

        if (OfferTemplate::halalas($template['total_sar']) !== OfferTemplate::halalas($approval['total_sar'])) {
            throw new IntakeRefused('total_mismatch');
        }

        $project = ProjectCreator::create($approval['offer'], $template);
        [$owner, $outcome] = self::owner($project, $approval['approver']);
        $record = self::record($project, $approval, $owner, $outcome);
        $project->events()->create(['type' => 'approved', 'meta' => ['ref' => $record->ref]]);

        return [$record, true];
    }

    /**
     * صاحب بريد له حساب يُربط بالمشروع دون حساب ثانٍ، ولا يتغير شيء في حسابه.
     * وصفحة العرض لا تتحقق ممن يكتب البريد، فلا يُنشأ منها حساب على نطاق الشركة،
     * ولا يُربط حساب موقوف، ولا حساب مقدم خدمة. وفي كلها يُنشأ المشروع ويقرر مديره.
     *
     * @param  array<string, string>  $approver
     * @return array{?User, string}
     */
    private static function owner(Project $project, array $approver): array
    {
        $email = mb_strtolower($approver['email']);
        $user = User::where('email', $email)->first();

        if ($user?->status === UserStatus::Suspended) {
            return [null, 'suspended_account'];
        }

        if ($user?->isProvider()) {
            return [null, 'provider_account'];
        }

        if ($user === null && CompanyEmail::isCompany($email)) {
            return [null, 'company_email'];
        }

        $user ??= self::client($email, $approver);
        $project->members()->create(['user_id' => $user->id, 'role' => MemberRole::Owner]);

        return [$user, 'approved'];
    }

    /**
     * @param  array<string, string>  $approver
     */
    public static function client(string $email, array $approver): User
    {
        $user = User::create([
            'kind' => AccountKind::Client, 'status' => UserStatus::Invited,
            'email' => $email, 'personal_email' => $email,
            'name' => $approver['name'], 'name_en' => self::latin($approver['name']), 'phone' => $approver['phone'] ?? null,
        ]);
        Audit::record(AuditAction::ClientCreated, $user);

        return $user;
    }

    /** الاسم المكتوب بلا حرف عربي يصلح للنسخة الإنجليزية كما هو. */
    public static function latin(string $name): ?string
    {
        return preg_match('/\p{Arabic}/u', $name) === 1 ? null : $name;
    }

    /**
     * اعتماد ثانٍ للعرض نفسه برقم مختلف: يُسجَّل، ولا مشروع ولا حساب.
     *
     * @param  array<string, mixed>  $approval
     */
    private static function second(Project $project, array $approval): OfferApproval
    {
        $record = self::record($project, $approval, null, 'second');
        $project->events()->create(['type' => 'second_approval', 'meta' => ['ref' => $record->ref]]);

        return $record;
    }

    /**
     * @param  array<string, mixed>  $approval
     */
    private static function record(Project $project, array $approval, ?User $owner, string $outcome): OfferApproval
    {
        return OfferApproval::create([
            'ref' => $approval['ref'],
            'project_id' => $project->id,
            'user_id' => $owner?->id,
            'outcome' => $outcome,
            'approver_name' => $approval['approver']['name'],
            'approver_phone' => $approval['approver']['phone'],
            'approver_email' => mb_strtolower($approval['approver']['email']),
            'total_halalas' => OfferTemplate::halalas($approval['total_sar']),
            'approved_at' => Carbon::parse($approval['approved_at'])->utc(),
            'document_url' => $approval['document_url'] ?? null,
            'documents' => $approval['documents'] ?? null,
        ]);
    }
}
