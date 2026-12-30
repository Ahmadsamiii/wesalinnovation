<?php

namespace Tests\Feature\Contracts;

use App\Models\ContractTemplate;
use Illuminate\Support\Facades\DB;

/** تصحيح النصوص المحفوظة: المسودة المفتوحة والصيغ، وما كُتبت عليه ملاحظة يبقى كما هو. */
class ArabicTextMigrationTest extends ContractTestCase
{
    private const OLD = ['parts' => [['text' => 'لمياء بن علي الشهراني', 'rows' => [['T26', 'بند']]]]];

    private const NEW = ['parts' => [['text' => 'لمياء بنت علي الشهراني', 'rows' => [['م 26', 'بند']]]]];

    public function test_open_drafts_and_templates_are_corrected(): void
    {
        $contract = $this->drafted();
        $template = ContractTemplate::create(['slug' => 'platform', 'locale' => 'ar', 'kind' => 'platform', 'name' => 'صيغة', 'document' => self::OLD, 'updated_by' => $this->lawyer->id]);
        $this->correct();

        $this->assertSame(self::NEW, json_decode(DB::table('contract_versions')->where('contract_id', $contract)->value('document'), true));
        $this->assertSame(self::NEW, json_decode(DB::table('contract_templates')->where('id', $template->id)->value('document'), true));
    }

    public function test_an_english_contract_and_a_shared_version_stay(): void
    {
        $contract = $this->drafted();
        DB::table('contracts')->where('id', $contract)->update(['locale' => 'en']);
        $this->correct();
        $this->assertSame(self::OLD, json_decode(DB::table('contract_versions')->where('contract_id', $contract)->value('document'), true));

        DB::table('contracts')->where('id', $contract)->update(['locale' => 'ar']);
        DB::table('contract_versions')->where('contract_id', $contract)->update(['shared_at' => now()]);
        $this->correct();
        $this->assertSame(self::OLD, json_decode(DB::table('contract_versions')->where('contract_id', $contract)->value('document'), true));
    }

    public function test_a_draft_with_a_note_stays(): void
    {
        $this->reach('pm_review');
        $this->note($this->pm)->assertSessionHasNoErrors();
        $contract = $this->contract()->id;
        $this->write($contract);
        $this->correct();

        $this->assertSame(self::OLD, json_decode(DB::table('contract_versions')->where('contract_id', $contract)->value('document'), true));
    }

    private function drafted(): int
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $this->write($id = $this->contract()->id);

        return $id;
    }

    private function write(int $contract): void
    {
        DB::table('contract_versions')->where('contract_id', $contract)->update(['document' => json_encode(self::OLD, JSON_UNESCAPED_UNICODE)]);
    }

    private function correct(): void
    {
        (require database_path('migrations/2026_01_15_000000_correct_arabic_contract_text.php'))->up();
    }
}
