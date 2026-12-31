<?php

namespace Tests\Feature\Duties;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Models\MessageText;
use App\Models\Notice;
use App\Support\Templates\MessageRef;
use App\Support\Templates\Overrides;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Templates\TemplateTestCase;

/** رسائل الالتزامات كما تصل: نصها بلغتين، وتعديلها من «قوالب الرسائل»، ونسختها، وإشعارها. */
class DutyMailTest extends TemplateTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->realMail();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function keys(): array
    {
        return array_combine(['before', 'last', 'late', 'late_ceo'], array_map(fn (string $key): array => [$key], ['before', 'last', 'late', 'late_ceo']));
    }

    #[DataProvider('keys')]
    public function test_each_mail_names_the_duty_in_both_languages_with_no_leftovers(string $key): void
    {
        $mail = $this->dutyMails()['duty.'.$key];
        $to = $key === 'late_ceo' ? $this->ceo : $this->pm;

        foreach (['ar' => 'الإقرار الزكوي', 'en' => 'Zakat return'] as $locale => $name) {
            $email = $this->deliver($mail, $locale, $to);
            $text = $email->getSubject().' '.strip_tags((string) preg_replace('/<style.*?<\/style>|<head.*?<\/head>/s', '', $email->getHtmlBody()), '<a>');

            $this->assertStringContainsString($name, $email->getSubject());
            $this->assertStringContainsString('/duties/', $text);
            $this->assertDoesNotMatchRegularExpression('/:duty|:due|:left|\{[a-z_]+\}|[\x{2013}\x{2014}]/u', $text);
            $locale === 'en' && $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', strip_tags(preg_replace('/<img[^>]*>/', '', $email->getHtmlBody())));
        }
    }

    public function test_the_wording_follows_the_days(): void
    {
        $mails = $this->dutyMails();
        $arabic = fn (string $key): string => $this->deliver($mails['duty.'.$key], 'ar', $this->pm)->getHtmlBody();

        $this->assertStringContainsString('بعد 7 أيام', $arabic('before'));
        $this->assertStringContainsString('غدًا', $arabic('last'));
        $this->assertStringContainsString('منذ 3 أيام', $arabic('late'));
        $this->assertStringContainsString('المحاسب', $this->deliver($mails['duty.late_ceo'], 'ar', $this->ceo)->getHtmlBody());
        $this->assertStringContainsString('in 7 days', $this->deliver($mails['duty.before'], 'en', $this->pm)->getHtmlBody());
    }

    public function test_the_specialist_review_note_is_in_every_mail(): void
    {
        foreach ($this->dutyMails() as $mail) {
            $this->assertStringContainsString(__('duty_mail.review'), $this->deliver($mail, 'ar', $this->pm)->getHtmlBody());
        }
    }

    public function test_the_mail_is_copied_like_the_rest_and_never_to_a_hardcoded_address(): void
    {
        $email = $this->deliver($this->dutyMails()['duty.before'], 'ar', $this->pm);

        $this->assertSame(['copy@example.sa'], array_map(fn ($address) => $address->getAddress(), $email->getCc()));
        $this->assertStringNotContainsString('gmail', json_encode(config('portal')));

        config(['portal.copy_to' => '']);
        Overrides::forget();
        $this->assertSame([], $this->deliver($this->dutyMails()['duty.before'], 'ar', $this->pm)->getCc());
    }

    public function test_the_system_admin_can_edit_the_text_with_the_duty_variables(): void
    {
        MessageText::updateOrCreate((new MessageRef(MessageChannel::Mail, 'duty.before', MessageVariant::ArabicMale))->toArray(), [
            'content' => ['subject' => 'تنبيه: {duty}', 'lines' => 'الموعد {due}، أي {left}. الجهة {authority}. المسؤول {duty_owner}.'], 'version' => 1,
        ]);
        Overrides::forget();
        $email = $this->deliver($this->dutyMails()['duty.before'], 'ar', $this->reader($this->pm, 'm'));

        $this->assertSame('تنبيه: الإقرار الزكوي (2026م)', $email->getSubject());
        $this->assertStringContainsString('هيئة الزكاة والضريبة والجمارك', $email->getHtmlBody());
        $this->assertStringContainsString('بعد 7 أيام', $email->getHtmlBody());
    }

    public function test_the_notice_is_kept_in_both_languages_once_per_stage(): void
    {
        $mail = $this->dutyMails()['duty.before'];
        $this->deliver($mail, 'ar', $this->pm);
        $this->deliver($mail, 'ar', $this->pm);

        $notice = Notice::where('user_id', $this->pm->id)->sole();
        $this->assertSame('duty', $notice->kind);
        $this->assertSame('/duties/901', $notice->path);
        $this->assertSame('duty-901-d7', $notice->once);
        $this->assertStringContainsString('الإقرار الزكوي', $notice->title);
        $this->assertSame('The due date of Zakat return (2026) is approaching', $notice->title_en);
    }
}
