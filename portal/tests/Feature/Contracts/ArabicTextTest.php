<?php

namespace Tests\Feature\Contracts;

use App\Enums\Gender;
use App\Mail\ContractMail;
use App\Models\ContractVersion;
use App\Support\Contracts\Blanks;
use App\Support\Contracts\ContractFacts;
use App\Support\Contracts\Document;
use Illuminate\Database\Migrations\Migration;
use PHPUnit\Framework\Attributes\DataProvider;

/** العقد العربي عربي كله، والرسالة بصيغة من تُكتب له ومن تُكتب عنه. */
class ArabicTextTest extends ContractTestCase
{
    public function test_task_codes_follow_the_contract_language(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $this->assertContains('م 1', Document::units($this->contract()->versions()->sole()->document));
        $this->assertNotContains('T01', Document::units($this->contract()->versions()->sole()->document));
    }

    public function test_english_contracts_keep_their_codes(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer, 'en');
        $this->assertContains('T01', Document::units($this->contract()->versions()->sole()->document));
    }

    public function test_the_open_draft_is_corrected_and_nothing_else(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $right = $this->contract()->versions()->sole()->document;
        $this->age();
        $this->migration()->up();
        $this->assertSame($right, $this->contract()->versions()->sole()->document);

        // ما وصل إلى العميل يبقى كما قرأه.
        $this->age();
        $this->contract()->versions()->update(['shared_at' => now()]);
        $this->migration()->up();
        $this->assertStringContainsString('لمياء بن علي', Document::unit($this->contract()->versions()->sole()->document, 'parties.b2'));
    }

    public function test_the_drafter_knows_who_fills_the_date(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $say = __('contracts.server.text.auto_date');
        $this->on($this->lawyer)->get($this->to('draft', ['part' => 'parties']))->assertSee('data-say="'.$say.'"', false)
            ->assertDontSee('<textarea class="input area grow" name="blocks[b1]"', false);
        $this->on($this->lawyer)->get($this->to('draft', ['part' => 'a1']))->assertDontSee($say);
        // السطر يُحفظ كما هو، ويبقى جاهزًا لتاريخ التوقيع.
        $document = $this->contract()->versions()->sole()->document;
        $this->savePart($this->lawyer, 'parties', [])->assertSessionHasNoErrors();
        $this->assertTrue(Document::datable($this->contract()->versions()->sole()->document));
        $this->assertStringContainsString($say, Document::unit(Blanks::shown($document), 'parties.b1'));
    }

    /** @return array<string, array{?Gender, string, string}> */
    public static function managers(): array
    {
        return ['رجل' => [Gender::Male, 'مدير المشروع', 'مديرة المشروع'], 'امرأة' => [Gender::Female, 'مديرة المشروع', 'مدير المشروع'],
            'غير مسجل' => [null, 'مدير المشروع', 'مديرة المشروع']];
    }

    #[DataProvider('managers')]
    public function test_mails_name_the_project_manager_by_gender(?Gender $gender, string $right, string $wrong): void
    {
        $this->pm->forceFill(['gender' => $gender])->save();
        $this->reach('pm_review');
        $html = (new ContractMail($this->contract(), 'returned', 'https://portal.example/x'))->greet($this->owner)->locale('ar')->render();
        $this->assertStringContainsString($right, $html);
        $this->assertStringNotContainsString($wrong, $html);
        $this->assertStringContainsString($right, ContractFacts::waiting($this->contract()));
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_01_15_000000_correct_arabic_contract_text.php');
    }

    /** يعيد المسودة إلى نصها قبل التصحيح. */
    private function age(): void
    {
        $version = ContractVersion::sole();
        $document = $version->document;
        array_walk_recursive($document, function (mixed &$text): void {
            $text = is_string($text) ? preg_replace('/^م (\d)$/u', 'T0$1', str_replace('لمياء بنت علي', 'لمياء بن علي', $text)) : $text;
        });
        $version->update(['document' => $document]);
    }
}
