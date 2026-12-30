<?php

namespace Tests\Feature\Contracts;

use App\Support\Contracts\Blanks;
use App\Support\Contracts\ContractFiles;
use App\Support\Contracts\Document;
use App\Support\Contracts\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Unit\Pdf\PdfReader;

/** الخانة الناقصة تُحفظ نقاطًا فتمنع الإرسال، ولا يرى أحد نقاطًا في المحرر ولا في الصفحة ولا في الملف. */
class BlanksTest extends ContractTestCase
{
    private const DOTS = '/\.{4,}/';

    /** @return array<string, array{string, string}> */
    public static function languages(): array
    {
        return ['عربية' => ['ar', 'تُكتب القيمة هنا'], 'إنجليزية' => ['en', 'Write the value here']];
    }

    #[DataProvider('languages')]
    public function test_no_page_shows_dots_in_place_of_a_missing_value(string $locale, string $say): void
    {
        $this->drafted($locale);

        foreach ($this->contract()->current()->document['parts'] as $part) {
            $html = $this->on($this->lawyer)->get($this->to('draft', ['part' => $part['key']]))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression(self::DOTS, strip_tags($html, '<textarea><input>'), $part['key']);
        }

        $html = $this->on($this->lawyer)->get($this->to('read'))->assertOk()->assertSee('data-say="('.$say.')"', false)->getContent();
        $this->assertDoesNotMatchRegularExpression(self::DOTS, $html);
    }

    #[DataProvider('languages')]
    public function test_the_draft_file_says_what_is_missing_and_has_no_dots(string $locale, string $say): void
    {
        $this->drafted($locale);
        $text = implode("\n", PdfReader::pages(app(ContractFiles::class)->draft($this->contract()->current())));
        $word = explode(' ', $say)[1];

        $this->assertDoesNotMatchRegularExpression(self::DOTS, $text);
        $this->assertStringContainsString($locale === 'ar' ? PdfReader::reversed($word) : $word, $text);
    }

    public function test_a_blank_cell_is_an_empty_field_and_stays_blank_when_saved_empty(): void
    {
        $this->drafted();
        [$unit, $part, $block, $row, $cell] = $this->blankCell();
        $name = "cells[$block][$row][$cell]";
        $html = $this->on($this->lawyer)->get($this->to('draft', ['part' => $part]))->getContent();
        $this->assertMatchesRegularExpression('/name="'.preg_quote($name, '/').'"[^>]*placeholder="[^"]+"[^>]*><\/textarea>/u', $html);

        $this->savePart($this->lawyer, $part, ['cells' => [$block => [$row => [$cell => '']]]])->assertOk();
        $this->assertSame(Document::BLANK, trim($this->unit($unit)));
        $this->savePart($this->lawyer, $part, ['cells' => [$block => [$row => [$cell => 'قيمة مكتوبة']]]])->assertOk();
        $this->assertSame('قيمة مكتوبة', $this->unit($unit));
    }

    public function test_a_paragraph_that_is_only_a_blank_is_an_empty_field_and_stays_blank(): void
    {
        $this->drafted();
        $this->write('a1.b1', Document::BLANK);
        $html = $this->on($this->lawyer)->get($this->to('draft', ['part' => 'a1']))->getContent();
        $this->assertSame(1, preg_match('/<textarea[^>]*name="blocks\[b1\]"[^>]*>([^<]*)</u', $html, $field));
        $this->assertSame('', $field[1]);
        $this->assertStringContainsString('placeholder="'.__('contracts.ui.draft.fill_in').'"', $field[0]);
        $this->assertStringNotContainsString(' required', $field[0]);

        $this->savePart($this->lawyer, 'a1', ['blocks' => ['b1' => '']])->assertOk();
        $this->assertSame(Document::BLANK, $this->unit('a1.b1'));
        $this->draftAndSend()->assertSessionHas('error');
        $this->assertSame('drafting', $this->contract()->step);
    }

    #[DataProvider('languages')]
    public function test_the_phrase_left_inside_a_sentence_is_saved_as_a_blank(string $locale, string $say): void
    {
        $text = 'Before '.Document::BLANK.' after';
        $shown = Blanks::say($text, $locale);
        $this->assertSame("Before ($say) after", $shown);
        $this->assertSame($text, Blanks::restore($shown));
    }

    /** @return array<string, array{string}> */
    public static function halfEdited(): array
    {
        return [
            'بلا القوس الأول' => ['قبل تُكتب القيمة هنا) بعد'],
            'بلا القوس الأخير' => ['قبل (تُكتب القيمة هنا بعد'],
            'بلا قوسين ولا تشكيل' => ['قبل تكتب القيمة هنا بعد'],
            'على سطرين' => ["قبل (تُكتب\nالقيمة هنا) بعد"],
            'بمسافات داخل القوسين' => ['قبل ( تُكتب  القيمة هنا ) بعد'],
            'منسوخة من صفحة العقد' => ['قبل '.str_repeat("\u{2060}", 32).' بعد'],
            'بالإنجليزية' => ['قبل (write the Value here بعد'],
        ];
    }

    #[DataProvider('halfEdited')]
    public function test_a_phrase_that_was_half_edited_is_still_a_blank(string $written): void
    {
        $this->assertSame('قبل '.Document::BLANK.' بعد', Blanks::restore($written));
        $this->reach('drafting');
        $this->draft($this->lawyer, 'ar');
        $this->complete();
        $this->savePart($this->lawyer, 'a1', ['blocks' => ['b1' => $written]])->assertOk();
        $this->draftAndSend()->assertSessionHas('error');
        $this->assertSame('drafting', $this->contract()->step);
    }

    /** @return array<string, array{string}> */
    public static function leftovers(): array
    {
        return [
            'قيمة بين كلمات العبارة' => ['(تُكتب القيمة 500 ريال)'],
            'كلمة محذوفة من آخرها' => ['(تُكتب القيمة)'],
            'حرف محذوف من أولها' => ['(ُكتب القيمة هنا)'],
            'القيمة بعد باقي العبارة' => ['(القيمة هنا) 500'],
            'كلمة واحدة بقوسها' => ['(تُكتب 500 ريال'],
            'علامة خفية بين الكلمات' => ["(تُكتب القيمة\u{200F} هنا)"],
            'بالإنجليزية' => ['(rite the value here)'],
        ];
    }

    #[DataProvider('leftovers')]
    public function test_the_rest_of_an_edited_phrase_keeps_the_blank(string $written): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer, 'ar');
        $this->complete();
        $this->write('a1.b1', 'المبلغ '.Document::BLANK);
        $this->savePart($this->lawyer, 'a1', ['blocks' => ['b1' => 'المبلغ '.$written]])->assertOk();
        $this->assertStringContainsString(Document::BLANK, $this->unit('a1.b1'));
        $this->draftAndSend()->assertSessionHas('error');

        $this->savePart($this->lawyer, 'a1', ['blocks' => ['b1' => 'المبلغ 500 ريال']])->assertOk();
        $this->assertSame('المبلغ 500 ريال', $this->unit('a1.b1'));
    }

    /** @return array<string, array{string}> */
    public static function clauses(): array
    {
        return [
            'كلمات أطول' => ['وتكتب القيمة هناك بالأرقام والحروف'],
            'التاريخ بلا قوس' => ['ويُعبأ تلقائيًا عند التوقيع'],
            'بالإنجليزية' => ['The Parties shall write the value herein in words, and the date is filled in automatically at signing.'],
            'أول العبارة بلا قوس' => ['تُكتب القيمة بالأرقام والحروف'],
            'آخرها بلا قوس' => ['The Client shall write the invoice number, and the request form is filled in by the Client.'],
            'كلمات من التاريخ بقوس' => ['(يُعبأ من الطرف الثاني) (filled in by hand)'],
            'كلمة أخيرة بقوس' => ['(كما ورد هنا) (terms as set out here)'],
        ];
    }

    #[DataProvider('clauses')]
    public function test_a_clause_that_resembles_the_phrase_is_not_changed(string $text): void
    {
        $this->assertSame($text, Blanks::restore($text));
        $this->assertSame($text, Blanks::keep(Document::BLANK, $text));
    }

    public function test_every_half_edited_blank_comes_back_and_no_more(): void
    {
        $blank = Document::BLANK;
        $this->assertSame(
            "Fee $blank SAR 500) and term (30 days $blank.",
            Blanks::keep("Fee $blank and term $blank.", 'Fee (Write SAR 500) and term (30 days value here).'),
        );
        $this->assertSame("المبلغ $blank 500 القيمة هنا)", Blanks::keep("المبلغ $blank", 'المبلغ (تُكتب 500 القيمة هنا)'));
    }

    /** @return array<string, array{string, string}> */
    public static function filled(): array
    {
        $blank = Document::BLANK;

        return [
            'شرح بقوس بعد القيمة' => ["The fee is $blank.", 'The fee is SAR 5,000 (the value of milestone 1).'],
            'القيمة بالحروف' => ["المبلغ $blank.", 'المبلغ 500 ريال (تكتب بالحروف: خمسمائة ريال).'],
            'كلمة بقوس من غير العبارة' => ["The fee is $blank.", 'The fee is SAR 500 (write-off allowed).'],
            'خانة من خانتين' => ["Name $blank and date $blank.", "Name Ali and date $blank."],
            'حقل كله خانة' => [$blank, '(write-off allowed)'],
            'حقل كله خانة بالعربية' => [$blank, '(تكتب بالحروف)'],
            'قوس كامل قبل القيمة' => ["The fee is $blank.", 'The fee is (the value of milestone 1) SAR 5,000.'],
            'قوس فيه كلمتان من العبارة' => ["The penalty is $blank.", 'The penalty is 10% (of the value).'],
            'قوس مكان قوس' => ["المبلغ $blank ريال (فقط لا غير).", 'المبلغ 500 ريال (تكتب بالحروف).'],
            'تعديل في غير الخانة' => ["(the value stated in Annex 1) is $blank.", '(the value stated in Annex 2) is SAR 500.'],
        ];
    }

    #[DataProvider('filled')]
    public function test_words_typed_after_the_value_stay_as_written(string $before, string $after): void
    {
        $this->assertSame($after, Blanks::keep($before, $after));
    }

    /** @return array<string, array{string, string, string}> */
    public static function halfFilled(): array
    {
        $blank = Document::BLANK;

        return [
            'كلمة قبل البقية' => ["The fee is $blank.", 'The fee is SAR (Write 500.', "The fee is SAR $blank 500."],
            'قيمة ثم بقية' => ["المبلغ $blank.", 'المبلغ 500 ريال (تُكتب القيمة.', "المبلغ 500 ريال $blank القيمة."],
            'قيمة داخل العبارة' => ["The fee is $blank.", 'The fee is SAR (Write 500 here).', "The fee is SAR $blank 500 here)."],
            'قيمة داخل العبارة بالعربية' => ["المبلغ $blank.", 'المبلغ هو (تُكتب 500 ريال).', "المبلغ هو $blank 500 ريال)."],
            'خانتان متجاورتان' => ["Fee $blank $blank end", 'Fee 5 (Write 6 end', "Fee 5 $blank 6 end"],
            'قوس الختام وحده' => ["Fee: $blank.", 'Fee: Write the value) 500.', "Fee: Write $blank 500."],
            'قوس ليس فيه إلا العبارة' => ["المبلغ $blank.", 'المبلغ 500 ريال (تُكتب القيمة).', "المبلغ 500 ريال $blank."],
            'الكلمات نفسها قبلها' => [
                "The fee (the value stated in Annex 1) is $blank.",
                'The fee (the value stated in Annex 1) is (the value here 500.',
                "The fee (the value stated in Annex 1) is $blank here 500.",
            ],
            'الجملة نفسها قبلها' => [
                "First Party pays (the value stated in Annex 1). Second Party pays $blank.",
                'First Party pays (the value stated in Annex 1). Second Party pays (the value 500.',
                "First Party pays (the value stated in Annex 1). Second Party pays $blank 500.",
            ],
        ];
    }

    #[DataProvider('halfFilled')]
    public function test_only_the_rest_of_the_phrase_becomes_a_blank_again(string $before, string $after, string $kept): void
    {
        $this->assertSame($kept, Blanks::keep($before, $after));
    }

    public function test_no_template_text_is_mistaken_for_a_half_edited_phrase(): void
    {
        $files = glob(resource_path('contracts/*.json'));
        $this->assertNotSame([], $files);

        foreach ($files as $file) {
            $text = (string) file_get_contents($file);
            $this->assertSame($text, Blanks::keep(Document::BLANK.$text, $text), $file);
        }
    }

    public function test_the_phrase_copied_to_a_value_field_is_not_a_value(): void
    {
        $this->reach('drafting');
        $values = Values::resolve($this->contract(), 'ar', ['hosting' => '(تُكتب القيمة هنا)']);
        $this->assertNotSame('written', $values['hosting']['source']);
        $this->assertStringNotContainsString('تُكتب القيمة', (string) $values['hosting']['value']);
    }

    public function test_the_full_stop_after_a_blank_is_kept(): void
    {
        $text = 'Second Party: '.Document::BLANK.'.';
        $shown = Blanks::say($text, 'en');
        $this->assertSame('Second Party: (Write the value here).', $shown);
        $this->assertSame($text, Blanks::restore($shown));
        $this->assertSame('(Write the value here)', Blanks::say(str_repeat('.', 40), 'en'));
        $this->assertSame(mb_strlen($text), mb_strlen(strip_tags((string) Blanks::html($text, 'en'))));
    }

    public function test_the_page_keeps_the_length_of_the_text_so_notes_stay_in_place(): void
    {
        $text = 'قبل <b> '.Document::BLANK.' بعد';
        $html = (string) Blanks::html($text, 'ar');
        $this->assertSame(mb_strlen($text), mb_strlen(html_entity_decode(strip_tags($html))));
        $this->assertStringContainsString('&lt;b&gt;', $html);
    }

    public function test_a_missing_value_still_stops_the_sending(): void
    {
        $this->drafted();
        $this->on($this->lawyer)->post($this->to('draft.send'), ['step' => 'drafting'])->assertSessionHas('error');
        $this->assertSame('drafting', $this->contract()->step);
        $this->complete();
        $this->draftAndSend()->assertSessionMissing('error');
        $this->assertSame('pm_review', $this->contract()->step);
    }

    public function test_a_missing_value_in_the_details_table_stops_the_sending_and_says_where_to_write_it(): void
    {
        $this->drafted();
        $this->complete();
        $version = $this->contract()->current();
        $document = $version->document;
        $document['summary'][0][1] = Document::BLANK;
        $version->update(['document' => $document]);

        $page = $this->on($this->lawyer)->get($this->to('draft'))->assertSee(__('contracts.ui.draft.head_blank'));
        $page->assertSee($this->to('template', ['locale' => 'ar']));
        $this->draftAndSend()->assertSessionHas('error');
        $this->assertSame('drafting', $this->contract()->step);
        $this->assertDoesNotMatchRegularExpression(self::DOTS, implode(array_column(Blanks::shown($document)['summary'], 1)));
    }

    public function test_a_note_on_a_missing_value_quotes_the_phrase(): void
    {
        $this->reach('pm_review');
        $this->write('a1.b1', 'قبل '.Document::BLANK.' بعد');
        $this->note($this->pm, ['segments' => [['u' => 'a1.b1', 'a' => 0, 'b' => 40]]])->assertCreated()
            ->assertJsonPath('note.segments.0.q', 'قبل (تُكتب القيمة هنا) بعد');
        $this->on($this->pm)->get($this->to('show'))->assertOk()->assertSee('data-say="(تُكتب القيمة هنا)"', false)->assertDontSee('........');
    }

    private function drafted(string $locale = 'ar'): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer, $locale)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertNotSame([], Document::blanks($this->contract()->current()->document));
    }

    private function write(string $unit, string $text): void
    {
        $version = $this->contract()->current();
        $version->update(['document' => Document::write($version->document, $unit, $text)]);
    }

    /** @return array{string, string, string, string, string} */
    private function blankCell(): array
    {
        foreach (Document::units($this->contract()->current()->document) as $unit => $text) {
            if (Blanks::isWhole($text) && preg_match('/^(\w+)\.(b\d+)\.r(\d+)\.c(\d+)$/', $unit, $found) === 1) {
                return $found;
            }
        }

        $this->fail('No blank cell in the draft.');
    }
}
