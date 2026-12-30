<?php

namespace Tests\Feature\Contracts;

use App\Mail\ContractMail;
use App\Models\User;
use App\Support\DayFormat;
use App\Support\MailText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;

/** الكلمات المهمة في الرسائل بخط عريض، وملخص المشروع لمن يعمل على عقده من الشركة. */
class MailBriefTest extends ContractTestCase
{
    public function test_who_works_on_the_contract_reads_the_entity_and_a_summary_of_the_project(): void
    {
        $this->reach('ceo_approval');
        $phases = $this->project->phases()->orderBy('position')->pluck('name');

        foreach (['drafting', 'pm_review', 'ceo_approval', 'r_ceo_approval', 'ceo_sign', 'r_ceo_sign'] as $key) {
            $html = $this->mail($key, 'ar', $this->ceo);

            foreach (['ملخص المشروع', 'مدة التنفيذ', e($this->project->client->name), e($this->project->displayName()), ...$phases->map(fn (string $name): string => e($name))] as $text) {
                $this->assertStringContainsString($text, $html, $key);
            }
        }

        $this->assertStringNotContainsString('ملخص المشروع', $this->mail('draft', 'ar', $this->owner));
    }

    public function test_the_important_words_are_bold_in_the_mail_and_plain_elsewhere(): void
    {
        $this->reach('ceo_approval');
        $strong = '<strong style="font-weight:700">';

        foreach (['ar', 'en'] as $locale) {
            $mail = (new ContractMail($this->contract(), 'ceo_approval', 'https://example.sa'))->greet($this->ceo)->locale($locale);
            $mail->assertSeeInHtml($strong, false)->assertSeeInHtml($locale === 'ar' ? 'رقم نسخة' : 'Project summary', false);
            $mail->assertDontSeeInHtml('&lt;b&gt;', false)->assertDontSeeInText('<b>');
        }
    }

    public function test_only_the_bold_pair_passes_and_everything_else_is_escaped(): void
    {
        $this->assertSame('أ <strong style="font-weight:700">ب</strong> &lt;script&gt;', (string) MailText::html('أ <b>ب</b> <script>'));
        $this->assertSame('&lt;b&gt;بلا إغلاق', (string) MailText::html('<b>بلا إغلاق'));
        $this->assertSame('أ ب', MailText::plain('أ <b>ب</b>'));
    }

    public function test_every_bold_word_in_the_texts_is_closed_and_no_title_carries_one(): void
    {
        foreach (['ar', 'en'] as $locale) {
            foreach (['contract_mail', 'projects', 'meetings', 'portal'] as $file) {
                foreach (Arr::dot(require lang_path("$locale/$file.php")) as $key => $text) {
                    $this->assertSame(substr_count((string) $text, '<b>'), preg_match_all('/<b>[^<]+<\/b>/u', (string) $text), "$locale $file $key");
                    $this->assertFalse(preg_match('/^lines\..*\.0$|title|subject|notify\./', $key) === 1 && str_contains((string) $text, '<b>'), "$locale $file $key");
                }
            }
        }
    }

    public function test_the_day_name_is_followed_by_a_comma_and_the_arabic_year_by_its_letter(): void
    {
        $day = CarbonImmutable::parse('2026-12-30');
        $this->assertSame('الأربعاء، 30 ديسمبر 2026م', $day->locale('ar')->isoFormat(DayFormat::full()));
        app()->setLocale('en');
        $this->assertSame('Wednesday, 30 December 2026', $day->locale('en')->isoFormat(DayFormat::full()));
    }

    public function test_the_arabic_time_has_no_space_before_its_letter(): void
    {
        $at = CarbonImmutable::parse('2026-12-30 13:20:08');
        $this->assertSame('1:20:08م', $at->locale('ar')->isoFormat(DayFormat::time(true)));
        $this->assertSame('30 ديسمبر 2026، 1:20م', $at->locale('ar')->isoFormat(DayFormat::moment()));
        $this->assertSame('30 December 2026, 1:20 PM', $at->locale('en')->isoFormat(DayFormat::moment('en')));
        app()->setLocale('en');
        $this->assertSame('1:20 PM', $at->locale('en')->isoFormat(DayFormat::time()));
    }

    private function mail(string $key, string $locale, User $to): string
    {
        return (new ContractMail($this->contract(), $key, 'https://example.sa'))->greet($to)->locale($locale)->render();
    }
}
