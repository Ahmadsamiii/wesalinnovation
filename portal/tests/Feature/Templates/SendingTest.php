<?php

namespace Tests\Feature\Templates;

use App\Enums\AuditAction;
use App\Enums\MessageChannel;
use App\Mail\ContractMail;
use App\Mail\PortalMail;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\MessageChange;
use App\Models\MessageSwitch;
use App\Models\MessageText;
use App\Models\Notice;
use App\Models\User;
use App\Support\Templates\Catalog;
use App\Support\Templates\MessageRef;
use App\Support\Templates\Overrides;
use App\Support\Templates\PublishRefused;
use App\Support\Templates\Switches;
use Symfony\Component\Mime\Address;

/** الإيقاف والتشغيل، ونسخ الرسائل. */
class SendingTest extends TemplateTestCase
{
    private const APPROVAL = 'contract.ceo_approval';

    private Contract $contract;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->contract = $this->reach('ceo_approval');
        $this->admin = $this->admin();
        $this->realMail();
        Notice::query()->delete();
    }

    private function approval(?string $activation = null): PortalMail
    {
        return (new ContractMail($this->contract, 'ceo_approval', 'https://example.sa/contract', $activation))->greet($this->ceo);
    }

    public function test_a_stopped_mail_counts_as_sent_and_keeps_its_notice(): void
    {
        Switches::set($this->admin, MessageChannel::Mail, self::APPROVAL, false);

        $this->assertNull($this->deliver($this->approval(), 'ar', $this->ceo));
        $this->assertSame(1, Notice::count());
        $this->assertNotNull($this->deliver((new ContractMail($this->contract, 'draft', 'https://example.sa'))->greet($this->owner), 'ar'));

        Switches::set($this->admin, MessageChannel::Mail, self::APPROVAL, true);
        $this->assertNotNull($this->deliver($this->approval(), 'ar', $this->ceo));
    }

    public function test_a_stopped_notice_leaves_the_mail(): void
    {
        Switches::set($this->admin, MessageChannel::Notice, self::APPROVAL, false);

        $this->assertNotNull($this->deliver($this->approval(), 'ar', $this->ceo));
        $this->assertSame(0, Notice::count());
    }

    public function test_with_the_whole_channel_off_only_sign_in_and_security_mails_go_out(): void
    {
        Switches::set($this->admin, MessageChannel::Mail, null, false);

        foreach ($this->everyMail($this->contract) as $name => $mail) {
            $sent = $this->deliver($mail->greet($mail->recipient ?? $this->owner), 'ar');
            $isKept = ! $mail->copied() || Catalog::isLocked($mail->template());
            $this->assertSame($isKept, $sent !== null, $name);
        }
    }

    public function test_every_secret_mail_is_locked_or_carries_an_activation_link(): void
    {
        foreach ($this->everyMail($this->contract) as $name => $mail) {
            $this->assertTrue($mail->copied() || Catalog::isLocked($mail->template()) || str_ends_with($name, '.activation'), $name);
        }
    }

    public function test_a_locked_template_is_never_stopped_even_with_a_forged_row(): void
    {
        foreach (array_filter(Catalog::keys(MessageChannel::Mail), Catalog::isLocked(...)) as $template) {
            try {
                Switches::set($this->admin, MessageChannel::Mail, $template, false);
                $this->fail($template);
            } catch (PublishRefused $refused) {
                $this->assertSame(__('message_templates.errors.locked'), $refused->getMessage());
            }

            MessageSwitch::create(['channel' => MessageChannel::Mail, 'template' => $template, 'is_on' => false]);
        }

        Overrides::forget();

        foreach (['code', 'sign_code', 'reset', 'invite.client', 'invite.staff', 'invite.ceo', 'invite.provider', 'engagement_code', 'engagement.copy', 'owner.activation', 'contract.r_activate_1'] as $name) {
            $this->assertNotNull($this->deliver($this->everyMail($this->contract)[$name], 'ar'), $name);
        }
    }

    public function test_an_activation_link_is_sent_even_when_its_template_is_stopped(): void
    {
        Switches::set($this->admin, MessageChannel::Mail, self::APPROVAL, false);

        $this->assertNotNull($this->deliver($this->approval('https://example.sa/activate'), 'ar'));
    }

    public function test_a_switch_is_recorded_once(): void
    {
        Switches::set($this->admin, MessageChannel::Mail, self::APPROVAL, false);
        Switches::set($this->admin, MessageChannel::Mail, self::APPROVAL, false);
        Switches::set($this->admin, MessageChannel::Mail, null, false);

        $this->assertSame([self::APPROVAL, '*'], MessageChange::where('action', 'stop')->orderBy('id')->pluck('template')->all());
        $this->assertSame(['channel' => 'mail', 'template' => self::APPROVAL], AuditLog::where('action', AuditAction::MessagesStopped)->orderBy('id')->first()->meta);
        $this->assertFalse(Switches::isChannelOn(MessageChannel::Mail));
        $this->assertTrue(Switches::isChannelOn(MessageChannel::Notice));
    }

    public function test_copies_are_added_to_the_general_one_and_never_to_the_recipient(): void
    {
        $this->copies(self::APPROVAL, ['cc' => ['lead@example.sa', 'reader@example.sa'], 'bcc' => ['hidden@example.sa', 'lead@example.sa']]);
        $mail = $this->deliver($this->approval(), 'ar');

        $this->assertSame(['copy@example.sa', 'lead@example.sa'], $this->addresses($mail->getCc()));
        $this->assertSame(['hidden@example.sa'], $this->addresses($mail->getBcc()));
    }

    public function test_no_secret_mail_is_ever_copied(): void
    {
        foreach (Catalog::keys(MessageChannel::Mail) as $template) {
            $this->copies($template, ['cc' => ['lead@example.sa'], 'bcc' => ['hidden@example.sa']]);
        }

        foreach ($this->everyMail($this->contract) as $name => $mail) {
            $sent = $this->deliver($mail, 'ar');
            $this->assertSame($mail->copied() && ! Catalog::isLocked($mail->template()) ? 1 : 0, count($sent->getBcc()), $name);
            $mail->copied() || $this->assertSame([], $sent->getCc(), $name);
        }
    }

    /**
     * @param  array<string, list<string>>  $content
     */
    private function copies(string $template, array $content): void
    {
        MessageText::create((new MessageRef(MessageChannel::Mail, $template))->toArray() + ['content' => $content, 'version' => 1]);
        Overrides::forget();
    }

    /**
     * @param  list<Address>  $addresses
     * @return list<string>
     */
    private function addresses(array $addresses): array
    {
        return array_map(fn (Address $address): string => $address->getAddress(), $addresses);
    }
}
