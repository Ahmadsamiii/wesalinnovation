<?php

namespace Tests\Feature\Templates;

use App\Mail\ContractMail;
use App\Mail\InvitationMail;
use App\Mail\LoginCodeMail;
use App\Mail\ManagerNoticeMail;
use App\Mail\MeetingMail;
use App\Mail\OwnerApprovedMail;
use App\Mail\PasswordResetMail;
use App\Mail\PortalMail;
use App\Mail\ProjectNoticeMail;
use App\Mail\ReminderMail;
use App\Mail\SignCodeMail;
use App\Models\Contract;
use App\Models\Meeting;
use App\Models\User;
use App\Support\SafeMail;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\Email;
use Tests\Feature\Contracts\ContractTestCase;

/** كل رسالة ترسلها البوابة الآن، مبنية من صنفها الفعلي ببيانات وهمية. */
abstract class TemplateTestCase extends ContractTestCase
{
    use DutyMailSet;
    use EngagementMailSet;
    use PhotoMailSet;
    use SupportMailSet;

    private const LINK = 'https://example.sa/activate/sample';

    protected function setUp(): void
    {
        parent::setUp();
        // لا تختلف الرسائل باختلاف إعداد الجهاز.
        URL::forceRootUrl('https://portal.example.sa');
        URL::forceScheme('https');
        config(['mail.from' => ['address' => 'portal@example.sa', 'name' => 'Portal'], 'portal.copy_to' => 'copy@example.sa']);
    }

    /** يخرج البريد إلى ناقل في الذاكرة، بترويساته ومتنه كما يصل. */
    protected function realMail(): void
    {
        Mail::swap(new MailManager($this->app));
    }

    protected function deliver(PortalMail $mail, string $locale, ?User $user = null, string $to = 'reader@example.sa'): ?Email
    {
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $transport->flush();
        $this->assertTrue(SafeMail::send($to, $mail, $locale, $user?->id));

        return $transport->messages()->last()?->getOriginalMessage();
    }

    /**
     * @return array<string, PortalMail>
     */
    protected function everyMail(Contract $contract): array
    {
        return [
            ...$this->accountMails($contract), ...$this->contractMails($contract),
            ...$this->projectMails(), ...$this->meetingMails(), ...$this->engagementMails(self::LINK),
            ...$this->dutyMails(), ...$this->supportMails(), ...$this->photoMails(),
        ];
    }

    /**
     * @return array<string, PortalMail>
     */
    private function accountMails(Contract $contract): array
    {
        return [
            'code' => new LoginCodeMail('123456'), 'sign_code' => new SignCodeMail('123456', $contract), 'reset' => new PasswordResetMail(self::LINK),
            'invite.client' => new InvitationMail($this->owner, self::LINK), 'invite.staff' => new InvitationMail($this->pm, self::LINK),
            'invite.ceo' => new InvitationMail($this->ceo, self::LINK),
        ];
    }

    /**
     * @return array<string, PortalMail>
     */
    private function contractMails(Contract $contract): array
    {
        $mails = ['contract.sign.activation' => new ContractMail($contract, 'sign', self::LINK, self::LINK)];

        foreach (array_keys(__('contract_mail.lines')) as $key) {
            $mails['contract.'.$key] = new ContractMail($contract, $key, 'https://example.sa/contract', str_starts_with($key, 'r_activate_') ? self::LINK : null);
        }

        foreach (array_keys(__('contract_mail.grouped.about')) as $key) {
            $mails['grouped.'.$key] = new ReminderMail(collect([$contract]), $key, null, collect([$contract]));
        }

        return $mails + ['grouped.many.activation' => new ReminderMail(collect([$contract]), 'many', self::LINK)];
    }

    /**
     * @return array<string, PortalMail>
     */
    private function projectMails(): array
    {
        $approval = $this->project->approvals()->sole()->load('user');
        $gate = $this->project->gates()->firstOrFail()->forceFill(['opened_at' => now(), 'due_on' => '2027-01-06', 'decided_at' => now()]);
        $mails = ['owner.approved' => new OwnerApprovedMail($approval, null), 'owner.activation' => new OwnerApprovedMail($approval, self::LINK)];

        foreach (array_keys(__('projects.notify_body')) as $key) {
            $mails['project.'.$key] = new ProjectNoticeMail($this->project, $key, $gate);
        }

        foreach (['approved', 'second', 'mail_failed', 'company_email', 'suspended_account', 'provider_account'] as $event) {
            $mails['manager.'.$event] = new ManagerNoticeMail($approval, $event);
        }

        return $mails;
    }

    /**
     * @return array<string, PortalMail>
     */
    private function meetingMails(): array
    {
        $meeting = Meeting::firstOrCreate(['offer' => 'TESTOFFR'], [
            'manager_id' => $this->pm->id, 'organisation' => 'جهة تجريبية', 'organisation_en' => 'Sample organisation', 'project' => 'منصة تجريبية', 'project_en' => 'Sample platform',
            'contact_name' => 'سلمى التجريبية', 'contact_email' => 'guest@example.sa', 'contact_phone' => '0511111111', 'locale' => 'ar',
            'starts_at' => '2027-01-05 07:00:00', 'holder' => 'TESTOFFR', 'slot' => 'sample',
        ]);
        $mails = [];

        foreach (['booked', 'moved', 'cancelled'] as $event) {
            $mails['meeting.organisation.'.$event] = new MeetingMail($meeting, $event);
            $mails['meeting.manager.'.$event] = new MeetingMail($meeting, $event, true);
        }

        foreach (['morning', 'hour'] as $event) {
            $mails['meeting.organisation.'.$event] = new MeetingMail($meeting, $event);
            $mails['meeting.manager.'.$event] = new MeetingMail($meeting, $event, true);
        }

        $mails['meeting.invited.booked'] = new MeetingMail($meeting, 'booked', false, 'Salma');

        return $mails;
    }

    /** المستلم بكل صيغة: مذكر، ومؤنث، وغير معروف. */
    protected function reader(User $user, string $look): User
    {
        return (clone $user)->forceFill(['gender' => ['m' => 'male', 'f' => 'female', 'x' => null][$look]]);
    }
}
