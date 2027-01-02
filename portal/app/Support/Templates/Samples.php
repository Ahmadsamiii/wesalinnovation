<?php

namespace App\Support\Templates;

use App\Enums\AccountKind;
use App\Enums\DutyKind;
use App\Enums\DutyOwner;
use App\Enums\Gender;
use App\Enums\PhotoStatus;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Mail\ContractMail;
use App\Mail\DutyMail;
use App\Mail\EngagementCodeMail;
use App\Mail\EngagementMail;
use App\Mail\InvitationMail;
use App\Mail\LoginCodeMail;
use App\Mail\ManagerNoticeMail;
use App\Mail\MeetingMail;
use App\Mail\OwnerApprovedMail;
use App\Mail\PasswordResetMail;
use App\Mail\PortalMail;
use App\Mail\ProfilePhotoMail;
use App\Mail\ProjectNoticeMail;
use App\Mail\ReminderMail;
use App\Mail\SignCodeMail;
use App\Mail\SupportTicketMail;
use App\Models\Client;
use App\Models\Contract;
use App\Models\DutyOccurrence;
use App\Models\DutyRule;
use App\Models\Engagement;
use App\Models\Meeting;
use App\Models\OfferApproval;
use App\Models\ProfilePhoto;
use App\Models\Project;
use App\Models\ProjectGate;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Contracts\ContractFacts;
use App\Support\Contracts\Values;
use App\Support\Duties\DutyText;
use App\Support\Engagements\EngagementFacts;
use App\Support\Meetings\MeetingTime;
use App\Support\Projects\WorkingDays;
use Carbon\CarbonImmutable;

/** أصناف الرسائل نفسها ببيانات مخترعة لا تُحفظ، للمعاينة ورسالة التجربة. بلغة الصفحة الحالية. */
final class Samples
{
    /** لا سطر بهذا الرقم، فلا تصل المعاينة إلى بيانات مشروع حقيقي. */
    private const NOBODY = 0;

    private const EMAIL = 'name@example.sa';

    private const PHONE = '+966500000000';

    private const HALALAS = 12_000_000;

    private const DAYS = 60;

    private const MONTHS = 12;

    private const DUTY_DAYS = 7;

    /**
     * قيمة كل متغير في الفهرس.
     *
     * @return array<string, string>
     */
    public static function values(string $look): array
    {
        $text = __('message_templates.samples');
        $money = Values::money(self::HALALAS, app()->getLocale());
        $days = trans_choice('contracts.server.text.working_days', self::DAYS, ['days' => self::DAYS]);
        $date = ContractFacts::date(now());
        $later = ContractFacts::date(now()->addDays(self::DAYS));

        return [
            'as' => __('contract_mail.as.'.$look), 'role' => $text['role'][$look], 'value' => $money, 'total' => $money, 'days' => $days, 'duration' => $days,
            'manager_phone' => self::PHONE, 'phone' => self::PHONE, 'username' => self::EMAIL, 'email' => self::EMAIL,
            'version' => '1', 'approved_version' => '1', 'notes' => '3', 'count' => '2', 'number' => 'C-1001', 'ref' => 'A-1001', 'code' => '123456',
            'approved_by' => $text['client'][$look], 'signed_for_client' => $text['client'][$look], 'approver' => $text['client'][$look],
            'contact' => $text['client'][$look], 'waiting_on' => $text['client'][$look],
            'requested_on' => $date, 'approved_on' => $date, 'client_signed_on' => $date, 'effective' => $date, 'sent_on' => $date,
            'approved_at' => ContractFacts::time(now()), 'pm_note' => $text['note'], 'organisation' => $text['entity'],
            'entity_data' => $text['licence'], 'signatory_data' => $text['person'], 'attachment_data' => $text['attachment'],
            'day' => MeetingTime::day(self::moment()), 'time' => MeetingTime::range(self::moment()), 'length' => __('meetings.length'),
            'system' => route('home'), 'link' => route('home'), 'minutes' => (string) config('portal.code_minutes'), 'hours' => (string) config('portal.invite_hours'),
            'year' => (string) now('Asia/Riyadh')->year, 'left' => DutyText::left(self::DAYS), 'due' => $later, 'duty_owner' => DutyOwner::Accountant->label(),
            'provider' => $text['provider'][$look], 'starts_on' => $date, 'launched_on' => $date, 'returned_on' => $date, 'expected_end' => $later, 'ends_on' => $later,
            'support_months' => EngagementFacts::months(self::MONTHS), 'read_days' => (string) config('engagements.read_days'),
        ] + array_filter($text, is_string(...));
    }

    public static function mail(string $template, string $look): PortalMail
    {
        [$group, $key] = explode('.', $template);
        $reader = self::reader($template, $look);

        $mail = match ($group) {
            'account' => self::account($key, $reader),
            'contract' => $key === 'sign_code' ? new SignCodeMail('123456', self::contract()) : new ContractMail(self::contract(), $key, route('home')),
            'contracts' => new ReminderMail(collect($key === 'late' ? [] : [self::contract()]), $key, null, collect($key === 'late' || $key === 'mixed' ? [self::contract()] : [])),
            'engagement' => $key === 'sign_code' ? new EngagementCodeMail('123456', self::engagement(true))
                : new EngagementMail(self::engagement(! str_ends_with($key, '_delivery')), str_replace('_delivery', '', $key), route('home')),
            'owner' => new OwnerApprovedMail(self::approval($reader), $key === 'activation' ? route('home') : null),
            'approval' => new ManagerNoticeMail(self::approval($reader), $key),
            'project' => new ProjectNoticeMail(self::project(), $key, self::gate(['gate_last' => 0, 'gate_reminder' => 1][$key] ?? 3)),
            'duty' => new DutyMail(self::duty($key), $key, 'd7'),
            'photo' => new ProfilePhotoMail(self::photo($reader), substr($key, strpos($key, '_') + 1), strstr($key, '_', true)),
            'support' => new SupportTicketMail(self::ticket($reader), substr($key, strpos($key, '_') + 1), strstr($key, '_', true)),
            'meeting' => new MeetingMail(self::meeting(), substr($key, strpos($key, '_') + 1), str_starts_with($key, 'manager_')),
        };

        return $mail->greet($reader);
    }

    public static function reader(string $template, string $look): User
    {
        $about = Catalog::about($template);
        $audience = $about['to'] === 'holder' ? null : $about['audiences'][0] ?? null;
        $kind = match (true) {
            $template === 'account.invite_client', $audience === 'clients' => AccountKind::Client,
            $template === 'account.invite_provider', $audience === 'providers' => AccountKind::Provider,
            default => AccountKind::Staff,
        };

        return self::person(__('message_templates.samples.'.$kind->value.'.'.$look), $look)
            ->forceFill(['kind' => $kind]);
    }

    private static function account(string $key, User $reader): PortalMail
    {
        return match ($key) {
            'code' => new LoginCodeMail('123456'),
            'reset' => new PasswordResetMail(route('home')),
            // المنصب يُعرف من الأدوار الممنوحة، ولا دور لشخص المعاينة.
            'invite_ceo' => new class($reader, route('home')) extends InvitationMail
            {
                public function template(): string
                {
                    return 'account.invite_ceo';
                }
            },
            default => new InvitationMail($reader, route('home')),
        };
    }

    private static function person(string $name, string $look): User
    {
        return (new User)->forceFill([
            'id' => self::NOBODY, 'name' => $name, 'name_en' => $name, 'email' => self::EMAIL, 'gender' => $look === 'f' ? Gender::Female : Gender::Male, 'kind' => AccountKind::Staff,
        ]);
    }

    private static function project(): Project
    {
        $text = __('message_templates.samples');
        $project = (new Project)->forceFill([
            'id' => self::NOBODY, 'name' => $text['project'], 'name_en' => $text['project'], 'manager_name' => $text['manager'], 'manager_name_en' => $text['manager'],
            'manager_phone' => self::PHONE, 'total_halalas' => self::HALALAS, 'duration_days' => self::DAYS, 'offer_code' => 'SAMPLE',
        ]);

        return $project->setRelation('manager', self::person($text['manager'], 'm'))
            ->setRelation('client', (new Client)->forceFill(['name' => $text['entity'], 'name_en' => $text['entity']]));
    }

    private static function engagement(bool $support): Engagement
    {
        $text = __('message_templates.samples');

        // خطوة عند مقدم الخدمة، فلا يُبحث عن أصحاب الأدوار الحقيقيين.
        return (new Engagement)->forceFill([
            'id' => self::NOBODY, 'project_id' => self::NOBODY, 'number' => 'E-1001', 'step' => 'person', 'step_since' => now(), 'name' => $text['provider']['m'], 'name_en' => $text['provider']['m'],
            'email' => self::EMAIL, 'service' => $text['service'], 'starts_on' => now('Asia/Riyadh')->toDateString(), 'days' => self::DAYS, 'support_months' => $support ? self::MONTHS : null,
            'ends_on' => now('Asia/Riyadh')->addDays(self::DAYS)->toDateString(), 'effective_at' => now(),
        ])->setRelation('project', self::project());
    }

    /** موعد التزام مخترع، قبل أيام من حلوله. فيه ما لا يخرج إلى بيانات حقيقية. */
    private static function photo(User $owner): ProfilePhoto
    {
        return (new ProfilePhoto)->forceFill(['id' => self::NOBODY, 'status' => PhotoStatus::Pending, 'reason' => __('message_templates.samples.photo_reason')])->setRelation('user', $owner);
    }

    private static function ticket(User $owner): SupportTicket
    {
        return (new SupportTicket)->forceFill(['id' => self::NOBODY, 'category' => TicketCategory::Data, 'status' => TicketStatus::Open])->setRelation('user', $owner);
    }

    private static function duty(string $key): DutyOccurrence
    {
        $text = __('message_templates.samples');
        $rule = (new DutyRule)->forceFill([
            'name' => $text['duty'], 'name_en' => $text['duty'], 'authority' => $text['authority'], 'authority_en' => $text['authority'], 'owner' => DutyOwner::Accountant, 'kind' => DutyKind::Finance,
        ]);

        return (new DutyOccurrence)->forceFill([
            'id' => self::NOBODY, 'period' => null, 'due_on' => WorkingDays::today()->addDays($key === 'before' ? self::DUTY_DAYS : ($key === 'last' ? 1 : -self::DUTY_DAYS)),
        ])->setRelation('rule', $rule);
    }

    private static function contract(): Contract
    {
        // خطوة عند العميل: ما ينتظر الشركة يُبحث فيه عن أصحاب الأدوار الحقيقيين.
        return (new Contract)->forceFill(['id' => self::NOBODY, 'project_id' => self::NOBODY, 'step' => 'client_review', 'step_since' => now()])
            ->setRelation('project', self::project());
    }

    private static function approval(User $owner): OfferApproval
    {
        return (new OfferApproval)->forceFill(['id' => self::NOBODY, 'project_id' => self::NOBODY, 'ref' => 'A-1001', 'approved_at' => now()])
            ->setRelation('project', self::project())->setRelation('user', $owner);
    }

    /** @param  int  $left  أيام العمل الباقية من مهلتها، لتطابق نص الرسالة */
    private static function gate(int $left): ProjectGate
    {
        $name = __('message_templates.samples.item');

        return (new ProjectGate)->forceFill(['id' => self::NOBODY, 'name' => $name, 'name_en' => $name, 'due_on' => $left === 0 ? WorkingDays::today() : WorkingDays::add(WorkingDays::today(), $left)]);
    }

    private static function meeting(): Meeting
    {
        $text = __('message_templates.samples');

        return (new Meeting)->forceFill([
            'id' => self::NOBODY, 'manager_id' => self::NOBODY, 'offer' => 'SAMPLE', 'organisation' => $text['entity'], 'organisation_en' => $text['entity'],
            'project' => $text['project'], 'project_en' => $text['project'], 'contact_name' => $text['client']['m'], 'contact_email' => self::EMAIL,
            'contact_phone' => self::PHONE, 'starts_at' => self::moment(), 'created_at' => now(), 'updated_at' => now(),
        ])->setRelation('manager', self::person($text['manager'], 'm'));
    }

    private static function moment(): CarbonImmutable
    {
        return MeetingTime::at(WorkingDays::add(WorkingDays::today(), 3)->toDateString(), 10);
    }
}
