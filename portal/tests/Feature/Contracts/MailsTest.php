<?php

namespace Tests\Feature\Contracts;

use App\Http\Middleware\SetLocale;
use App\Mail\ContractMail;
use App\Mail\InvitationMail;
use App\Mail\LoginCodeMail;
use App\Mail\ManagerNoticeMail;
use App\Mail\OwnerApprovedMail;
use App\Mail\PasswordResetMail;
use App\Mail\PortalMail;
use App\Mail\ProjectNoticeMail;
use App\Mail\ReminderMail;
use App\Mail\SignCodeMail;
use App\Support\Contracts\AmountWords;
use App\Support\Contracts\ContractMails;
use App\Support\MailText;
use App\Support\Projects\Members;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;

class MailsTest extends ContractTestCase
{
    public function test_every_mail_renders_in_both_languages(): void
    {
        $contract = $this->reach('done');
        $this->signer()->update(['name_en' => 'Khalid Sample']);

        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);

            foreach (array_keys(__('contract_mail.lines')) as $key) {
                $html = (new ContractMail($contract, $key, 'https://example.sa'))->greet($this->owner)->render();
                $this->assertStringNotContainsString('contract_mail.', $html, $key);
                $this->assertStringNotContainsString(':project', $html, $key);
                $locale === 'ar' || $this->assertNoArabic($html, $key);
            }

            foreach (['many', 'assigned', 'late', 'mixed'] as $key) {
                $html = (new ReminderMail(collect([$contract]), $key, null, collect([$contract])))->greet($this->pm)->render();
                $this->assertStringNotContainsString('contract_mail.', $html, $key);
                $locale === 'ar' || $this->assertNoArabic($html, $key);
            }
        }
    }

    public function test_no_mail_repeats_its_subject_after_the_greeting(): void
    {
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);

            foreach ($this->everyMail() as $name => $mail) {
                $data = $mail->content()->with;
                $body = implode(' ', $data['lines']);
                $this->assertNotSame([], $data['lines'], $name);
                $this->assertStringNotContainsString(rtrim($data['title'], '.'), $body, $name);
                $this->assertDoesNotMatchRegularExpression('/:[a-z]+|\w+\.\w+\.\w+/', $body, $name);
                $locale === 'ar' || $this->assertNoArabic($data['title'].$body, $name);
            }
        }
    }

    /**
     * @return array<string, PortalMail>
     */
    private function everyMail(): array
    {
        $contract = $this->project->contract;
        $approval = $this->project->approvals()->sole()->load('user');
        $gate = $this->project->gates()->firstOrFail();
        $mails = [
            'owner' => new OwnerApprovedMail($approval, null), 'invite' => new InvitationMail($this->owner, 'https://example.sa'),
            'staff' => new InvitationMail($this->pm, 'https://example.sa'), 'code' => new LoginCodeMail('123456'),
            'sign_code' => new SignCodeMail('123456', $contract), 'reset' => new PasswordResetMail('https://example.sa'),
        ];

        foreach (array_keys(__('contract_mail.lines')) as $key) {
            $mails['contract.'.$key] = new ContractMail($contract, $key, 'https://example.sa');
        }

        foreach (array_keys(__('projects.notify_body')) as $key) {
            $mails['project.'.$key] = new ProjectNoticeMail($this->project, $key, $gate);
        }

        foreach (array_keys(__('contract_mail.grouped.about')) as $key) {
            $mails['grouped.'.$key] = new ReminderMail(collect([$contract]), $key, null, collect([$contract]));
        }

        foreach (['approved', 'second', 'mail_failed', 'company_email', 'suspended_account'] as $event) {
            $mails['manager.'.$event] = new ManagerNoticeMail($approval, $event);
        }

        return $mails;
    }

    public function test_the_owner_is_asked_for_the_details_after_activation(): void
    {
        $this->owner->forceFill(['status' => 'invited', 'password' => null])->save();
        $link = ContractMails::activation($this->owner);
        $this->post($link, $this->activation())->assertRedirect(route('home'));
        $mail = Mail::sent(ContractMail::class)->sole();
        $this->assertSame(['data', 'owner@example.sa'], [$mail->key, $mail->recipient->email]);
        // من له مشروع واحد تفتح له صفحته، وفيها ما ينتظره.
        $this->followingRedirects()->get(route('home'))->assertOk()->assertSee(__('guide.mine.contract.details.title'));
    }

    public function test_an_active_owner_added_by_the_manager_is_asked_at_once(): void
    {
        $active = $this->client('active@example.sa');
        Members::own($this->project, 'active@example.sa', ['name' => 'سلمى'], $this->pm);
        Members::own($this->project, 'invited@example.sa', ['name' => 'خالد'], $this->pm);
        $this->get(route('login'));
        $this->assertSame([$active->email], Mail::sent(ContractMail::class)->map(fn (ContractMail $mail): string => $mail->recipient->email)->values()->all());
    }

    public function test_the_approval_mail_lists_the_three_next_steps(): void
    {
        $html = (new OwnerApprovedMail($this->project->approvals()->sole()->load('user'), null))->render();

        foreach (__('contract_mail.steps') as $line) {
            $this->assertStringContainsString((string) MailText::html($line), $html);
        }
    }

    public function test_the_gmail_app_is_told_to_keep_the_light_colours(): void
    {
        $html = (new OwnerApprovedMail($this->project->approvals()->sole()->load('user'), null))->render();
        $head = strstr($html, '</head>', true);

        $this->assertStringContainsString('<meta name="color-scheme" content="light only">', $head);
        $this->assertStringNotContainsString('content="light dark"', $head);
    }

    public function test_the_texts_match_in_both_languages(): void
    {
        foreach (['contracts/server', 'contract_mail'] as $file) {
            $texts = array_map(fn (string $locale): array => Arr::dot(require lang_path("$locale/$file.php")), ['ar', 'en']);
            $this->assertSame(array_keys($texts[0]), array_keys($texts[1]), $file);
            $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', implode($texts[1]));
            $this->assertDoesNotMatchRegularExpression('/[—–]/u', implode($texts[0]).implode($texts[1]));
        }
    }

    public function test_the_overview_names_the_contract_updates(): void
    {
        $this->reach('done');

        foreach ([$this->owner, $this->pm] as $user) {
            $this->on($user)->get(route('projects.show', $this->project))->assertOk()
                ->assertSee(__('projects.event.contract_client_signed'))->assertDontSee('projects.event.');
        }
    }

    public function test_the_english_pages_have_no_arabic(): void
    {
        $this->withUnencryptedCookie(SetLocale::COOKIE, 'en');
        $this->owner->update(['name' => 'Salma Sample']);
        $this->on($this->owner)->post($this->to('details'), $this->details([
            'entity_name' => 'Sample organisation', 'address' => '1 Sample Street, Abha 62521', 'signatory_name' => 'Khalid Sample',
            'signatory_title' => 'Board chairman', 'rep_name' => 'Salma Sample',
        ]));
        $this->reach('drafting');
        $this->pages('drafting', ['template']);
        $this->draft($this->lawyer, 'en');
        $this->complete('None');

        foreach (['drafting', 'pm_review', 'ceo_approval', 'client_review', 'client_sign', 'ceo_sign', 'done'] as $step) {
            $this->reach($step);
            $this->pages($step, ['show', 'draft', 'read', 'sign']);
        }

        $this->on($this->lawyer)->get(route('contracts.index', ['tab' => 'all']))->assertOk();
    }

    /**
     * @param  list<string>  $pages
     */
    private function pages(string $step, array $pages): void
    {
        foreach ([$this->owner, $this->pm, $this->lawyer, $this->ceo] as $user) {
            foreach ($pages as $page) {
                $response = $this->on($user)->get($this->to($page, $page === 'template' ? ['locale' => 'en'] : []));
                $response->isOk() && $this->assertNoArabic(preg_replace('~<script.*?</script>~s', '', $response->getContent()), "$step $page {$user->email}");
                $response->assertDontSee('contracts.server.')->assertDontSee('contracts.ui.');
            }
        }
    }

    /**
     * @return list<array{int, string, string}>
     */
    public static function amounts(): array
    {
        return [
            [100, 'ريال سعودي واحد', 'one Saudi riyal'],
            [500, 'خمسة ريالات سعودية', 'five Saudi riyals'],
            [2400000, 'أربعة وعشرون ألف ريال سعودي', 'twenty-four thousand Saudi riyals'],
            [200000, 'ألفا ريال سعودي', 'two thousand Saudi riyals'],
            [20000, 'مئتا ريال سعودي', 'two hundred Saudi riyals'],
            [1234550, 'اثنا عشر ألفًا وثلاثمئة وخمسة وأربعون ريالًا سعوديًا و50 هللة', 'twelve thousand three hundred and forty-five Saudi riyals and 50 halalas'],
            [850000000, 'ثمانية ملايين وخمسمئة ألف ريال سعودي', 'eight million five hundred thousand Saudi riyals'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_the_value_is_written_in_words(int $halalas, string $arabic, string $english): void
    {
        $this->assertSame([$arabic, $english], [AmountWords::of($halalas, 'ar'), AmountWords::of($halalas, 'en')]);
    }
}
