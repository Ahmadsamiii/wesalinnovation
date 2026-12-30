<?php

namespace Tests\Feature\Contracts;

use App\Enums\Gender;
use App\Mail\ContractMail;
use App\Mail\ManagerNoticeMail;
use App\Mail\OwnerApprovedMail;
use App\Mail\PortalMail;
use App\Mail\ProjectNoticeMail;
use App\Mail\ReminderMail;
use App\Mail\SignCodeMail;
use App\Models\Project;
use App\Support\Contracts\ContractFacts;
use App\Support\MailText;
use PHPUnit\Framework\Attributes\DataProvider;

/** ما ليس له اسم إنجليزي لا يظهر عربيًا في رسالة إنجليزية، والرسائل العربية كما هي. */
class MailNamesTest extends ContractTestCase
{
    public function test_an_english_mail_never_shows_the_arabic_name_of_the_project(): void
    {
        $this->reach('client_review');
        $this->nameless();

        foreach ($this->mails() as $name => $mail) {
            app()->setLocale('en');
            $html = $mail->render();
            $this->assertNoArabic($mail->envelope()->subject.$html, $name);
            $this->assertStringNotContainsStringIgnoringCase('the the project', strip_tags($html), $name);
            $this->assertStringContainsStringIgnoringCase('the project', strip_tags($html), $name);
        }
    }

    public function test_the_arabic_mails_keep_the_name(): void
    {
        $this->reach('client_review');
        $this->nameless();

        foreach ($this->mails() as $name => $mail) {
            $this->assertStringContainsString('منصة تجريبية', $mail->envelope()->subject.strip_tags($mail->render()), $name);
        }
    }

    public function test_a_phase_without_an_english_name_is_left_out_of_the_english_summary(): void
    {
        $this->reach('ceo_approval');
        $this->project->phases()->update(['name_en' => null]);
        app()->setLocale('en');
        $this->assertNoArabic((new ContractMail($this->contract(), 'ceo_approval', 'https://example.sa'))->greet($this->ceo)->render(), 'phase');
    }

    public function test_the_name_is_tidied_inside_the_sentence(): void
    {
        $this->assertSame('عقد مشروع تجريبي', Project::tidy('عقد مشروع مشروع تجريبي'));
        $this->assertSame('عقد <b>مشروع تجريبي</b>', Project::tidy('عقد مشروع <b>مشروع تجريبي</b>'));
        $this->assertSame('The project has been approved', Project::tidy('the project has been approved'));
        $this->assertSame('Open <b>the project</b>', Project::tidy('Open the <b>the project</b>'));
    }

    /** @return array<string, array{?Gender, string}> */
    public static function signers(): array
    {
        return ['امرأة' => [Gender::Female, 'ويلزم توقيعك كمديرة تنفيذية'], 'رجل' => [Gender::Male, 'ويلزم توقيعك كمدير تنفيذي']];
    }

    #[DataProvider('signers')]
    public function test_the_ceo_reads_the_agreed_sentence(?Gender $gender, string $asked): void
    {
        $this->ceo->forceFill(['gender' => $gender])->save();
        $mail = (new ContractMail($this->reach('ceo_sign'), 'ceo_sign', 'https://example.sa'))->greet($this->ceo);
        $body = implode(' ', array_map(MailText::plain(...), $mail->content()->with['lines']));
        $this->assertStringContainsString('تم توقيع العقد من قبل جهة تجريبية على عقد مشروع منصة تجريبية، '.$asked, $body);
    }

    public function test_the_signing_page_leaves_out_a_name_that_is_not_english(): void
    {
        $contract = $this->reach('ceo_sign');
        $this->nameless();
        $line = ContractFacts::signing($contract->fresh(), $this->ceo);
        $this->assertSame('منصة تجريبية', $line[':project']);
        app()->setLocale('en');
        $this->assertSame('the project', ContractFacts::signing($contract->fresh(), $this->ceo)[':project']);
    }

    private function nameless(): void
    {
        $this->project->update(['name_en' => null]);
        $this->project->refresh();
    }

    /** @return array<string, PortalMail> */
    private function mails(): array
    {
        $contract = $this->contract();
        $approval = $this->project->approvals()->sole()->load('user');
        $gate = $this->project->gates()->firstOrFail();
        $mails = ['owner' => new OwnerApprovedMail($approval, null), 'manager' => new ManagerNoticeMail($approval, 'approved'),
            'sign_code' => new SignCodeMail('123456', $contract), 'grouped' => new ReminderMail(collect([$contract]), 'late', null, collect([$contract]))];

        foreach (array_keys(__('contract_mail.lines')) as $key) {
            $mails['contract.'.$key] = (new ContractMail($contract, $key, 'https://example.sa'))->greet($this->owner);
        }

        foreach (array_diff(array_keys(__('projects.notify_body')), ['added']) as $key) {
            $mails['project.'.$key] = new ProjectNoticeMail($this->project, $key, $gate);
        }

        return $mails;
    }
}
