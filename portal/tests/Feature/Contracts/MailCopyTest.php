<?php

namespace Tests\Feature\Contracts;

use App\Mail\ContractMail;
use App\Mail\InvitationMail;
use App\Mail\LoginCodeMail;
use App\Mail\OwnerApprovedMail;
use App\Mail\PasswordResetMail;
use App\Mail\ProjectNoticeMail;
use App\Mail\ReminderMail;
use App\Mail\SignCodeMail;
use App\Support\SafeMail;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class MailCopyTest extends ContractTestCase
{
    private const COPY = 'copy@wesalinnovation.sa';

    protected function setUp(): void
    {
        parent::setUp();
        config(['portal.copy_to' => self::COPY]);
    }

    public function test_work_messages_are_copied(): void
    {
        foreach ($this->work() as $mail) {
            $this->assertTrue(SafeMail::send('owner@example.sa', $mail, 'ar'));
            Mail::assertSent($mail::class, fn (Mailable $sent): bool => $sent->hasTo('owner@example.sa') && $sent->hasCc(self::COPY));
        }
    }

    public function test_codes_passwords_and_account_links_reach_their_owner_only(): void
    {
        $contract = $this->contract();
        $link = 'https://example.sa/activate';
        $private = [
            new LoginCodeMail('123456'), new SignCodeMail('123456', $contract), new PasswordResetMail($link), new InvitationMail($this->owner, $link),
            new OwnerApprovedMail($this->project->approvals()->first(), $link), new ContractMail($contract, 'draft', $link, $link),
            new ReminderMail(collect([$contract]), 'many', $link),
        ];

        foreach ($private as $mail) {
            $this->assertTrue(SafeMail::send('owner@example.sa', $mail, 'ar'));
            Mail::assertSent($mail::class, fn (Mailable $sent): bool => $sent->hasTo('owner@example.sa') && $sent->cc === []);
        }
    }

    public function test_the_follower_gets_no_second_copy_of_his_own_message(): void
    {
        $this->staff(self::COPY)->forceFill(['personal_email' => 'follower@example.sa'])->save();

        foreach (['Follower@example.sa', self::COPY] as $to) {
            SafeMail::send($to, new ProjectNoticeMail($this->project, 'gate_approved', $this->project->gates()->first()), 'ar');
            Mail::assertSent(ProjectNoticeMail::class, fn (Mailable $sent): bool => $sent->hasTo($to) && $sent->cc === []);
        }
    }

    public function test_a_refused_copy_does_not_stop_the_message(): void
    {
        Mail::swap(new MailManager($this->app));
        $tried = [];
        Event::listen(MessageSending::class, function (MessageSending $event) use (&$tried): void {
            $tried[] = count($event->message->getCc());
            throw_if($event->message->getCc() !== [], new RuntimeException('refused'));
        });

        $this->assertTrue(SafeMail::send('owner@example.sa', $this->work()[3], 'ar'));
        $this->assertSame([1, 0], $tried);
    }

    public function test_nothing_is_copied_when_no_address_is_set(): void
    {
        config(['portal.copy_to' => null]);
        SafeMail::send('owner@example.sa', $this->work()[0], 'ar');

        Mail::assertSent(ContractMail::class, fn (Mailable $sent): bool => $sent->cc === []);
    }

    /**
     * @return list<Mailable>
     */
    private function work(): array
    {
        $contract = $this->contract();

        return [
            new ContractMail($contract, 'draft', 'https://example.sa/contract'),
            new ReminderMail(collect([$contract]), 'many'),
            new OwnerApprovedMail($this->project->approvals()->first(), null),
            new ProjectNoticeMail($this->project, 'gate_approved', $this->project->gates()->first()),
        ];
    }
}
