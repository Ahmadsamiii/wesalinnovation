<?php

namespace Tests\Feature\Contracts;

use App\Models\Contract;
use App\Models\DocumentVerification;
use App\Support\Contracts\ContractFiles;
use App\Support\QrCode;
use App\Support\Verification\Mark;
use Carbon\Carbon;

/** رمز QR ورقم الوثيقة وتاريخها في رأس كل عقد، وصفحة التحقق التي يفتحها الرمز. */
class VerificationTest extends ContractTestCase
{
    public function test_every_file_of_a_contract_carries_the_same_code(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $contract = Contract::where('project_id', $this->project->id)->firstOrFail();
        $files = app(ContractFiles::class);

        $files->draft($contract->current());
        $files->draft($contract->current());

        $this->assertSame(1, DocumentVerification::count());
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{5}-[A-Z2-9]{5}$/', DocumentVerification::codeFor($contract));
    }

    public function test_the_page_of_a_draft_says_it_is_not_binding_and_shows_no_party_data(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $contract = Contract::where('project_id', $this->project->id)->firstOrFail();
        $code = DocumentVerification::codeFor($contract);

        $page = $this->get(route('verify', $code))->assertOk()->assertSee(__('verify.state.draft'))->assertSee(__('verify.about.draft'))->assertSee($code);
        $page->assertDontSee($this->project->name)->assertDontSee(__('verify.fact.number'));
        $page->assertDontSee('WI-C-');
    }

    public function test_the_page_of_a_signed_contract_shows_its_number_date_and_fingerprint(): void
    {
        $this->reach('done');
        $contract = Contract::where('project_id', $this->project->id)->firstOrFail();
        $this->assertNotNull($contract->signed_hash);
        $code = DocumentVerification::codeFor($contract);

        $this->get(route('verify', strtolower($code)))->assertOk()
            ->assertSee(__('verify.state.signed'))
            ->assertSee($contract->number)
            ->assertSee($contract->signed_hash)
            ->assertSee(Mark::date($contract->effective_at, 'ar'));
    }

    public function test_the_page_opens_without_an_account_and_in_english(): void
    {
        $this->reach('done');
        $code = DocumentVerification::codeFor(Contract::where('project_id', $this->project->id)->firstOrFail());

        auth()->logout();
        $this->withUnencryptedCookie('portal_locale', 'en')->get(route('verify', $code))->assertOk()->assertSee('Signed document')->assertSee('Project contract');
    }

    public function test_an_unknown_code_finds_nothing(): void
    {
        $this->get(route('verify', 'AAAAA-AAAAA'))->assertNotFound()->assertSee(__('verify.missing'));
        $this->get('/verify/x')->assertNotFound();
    }

    public function test_the_date_is_gregorian_in_both_languages(): void
    {
        $day = Carbon::parse('2026-12-27 10:00', 'Asia/Riyadh');

        $this->assertSame('27 ديسمبر، 2026م', Mark::date($day, 'ar'));
        $this->assertSame('27 December, 2026', Mark::date($day, 'en'));
    }

    public function test_the_code_reaches_the_qr_and_it_has_a_scannable_size(): void
    {
        $rows = QrCode::matrix('https://portal.wesalinnovation.sa/verify/ABCDE-FGHJK');

        $this->assertGreaterThanOrEqual(25, count($rows));
        $this->assertCount(count($rows), $rows[0]);
        $this->assertTrue($rows[0][0]);
    }

    public function test_the_reading_page_shows_the_qr_the_number_and_the_date_in_the_header(): void
    {
        $this->travelTo(now('Asia/Riyadh')->setTime(12, 0));
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $contract = Contract::where('project_id', $this->project->id)->firstOrFail();

        $page = $this->on($this->lawyer)->get($this->to('read'))->assertOk()->assertSee('dh-mark', false)->assertSee(DocumentVerification::codeFor($contract));
        $page->assertSee(route('verify', DocumentVerification::codeFor($contract)), false)->assertSee(Mark::date(now(), 'ar'));
    }

    public function test_a_draft_file_still_says_draft_after_the_contract_is_signed(): void
    {
        $this->reach('done');
        $contract = Contract::where('project_id', $this->project->id)->firstOrFail();
        $code = DocumentVerification::codeFor($contract);

        $this->get(route('verify', ['code' => $code, 'd' => 1]))->assertOk()
            ->assertSee(__('verify.state.draft'))->assertSee($code)
            ->assertSee(__('verify.about.copy', ['number' => $contract->number]));
    }

    public function test_the_code_works_without_the_hyphen_and_the_link_sets_the_language(): void
    {
        $this->reach('done');
        $code = DocumentVerification::codeFor(Contract::where('project_id', $this->project->id)->firstOrFail());

        $this->get('/verify/'.strtolower(str_replace('-', '', $code)).'?l=en')->assertOk()->assertSee('Signed document');
    }

    public function test_a_signed_contract_keeps_its_signing_date_in_the_header_on_later_days(): void
    {
        $this->reach('done');
        $contract = Contract::where('project_id', $this->project->id)->firstOrFail();
        $signed = Mark::date($contract->effective_at, 'ar');

        $this->travelTo(now()->addMonths(3));
        $mark = Mark::of($contract->fresh(), 'ar', $contract->number);

        $this->assertSame($signed, $mark['date']);
        $this->assertSame(DocumentVerification::codeFor($contract), $mark['number']);
        $this->assertStringContainsString('l=ar', $mark['url']);
        $this->assertStringNotContainsString('d=1', $mark['url']);
    }

    public function test_the_link_of_a_draft_file_is_marked_as_a_draft(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $contract = Contract::where('project_id', $this->project->id)->firstOrFail();

        $this->assertStringContainsString('d=1', Mark::of($contract, 'en')['url']);
    }

    public function test_the_lookup_page_sends_a_typed_or_pasted_code_to_its_document(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $code = DocumentVerification::codeFor(Contract::where('project_id', $this->project->id)->firstOrFail());

        $this->get(route('verify.lookup'))->assertOk()->assertSee('name="code"', false);
        $this->get(route('verify.lookup', ['code' => strtolower(str_replace('-', ' ', $code))]))->assertRedirect(route('verify', ['code' => str_replace('-', '', $code)]));
        $this->get(route('verify.lookup', ['code' => 'https://portal.wesalinnovation.sa/verify/'.$code.'?l=en']))->assertRedirect(route('verify', ['code' => str_replace('-', '', $code)]));
        $this->get(route('verify', ['code' => str_replace('-', '', $code)]))->assertOk()->assertSee($code);
    }

    public function test_the_lookup_keeps_the_language_and_the_draft_mark_and_survives_odd_input(): void
    {
        $this->get('/verify?code[]=a')->assertOk();
        $this->get(route('verify.lookup', ['code' => 'WI-D-ABCDE-12345', 'l' => 'en']))->assertRedirect(route('verify', ['code' => 'ABCDE12345', 'l' => 'en']));
        $this->get(route('verify.lookup', ['code' => 'ABCDE12345', 'l' => ['x']]))->assertRedirect(route('verify', ['code' => 'ABCDE12345']));
        $this->get(route('verify.lookup', ['code' => 'https://x.test/verify/ABCDE-12345?l=en&d=1']))->assertRedirect(route('verify', ['code' => 'ABCDE12345', 'd' => 1]));
    }

    public function test_a_wrong_code_shows_the_missing_page_with_the_form_and_the_entered_text(): void
    {
        $this->get(route('verify.lookup', ['code' => 'xx']))->assertNotFound()->assertSee('value="xx"', false);
        $this->get(route('verify', ['code' => 'AAAAA-AAAAA']))->assertNotFound()->assertSee('value="AAAAA-AAAAA"', false)->assertSee('name="code"', false);
    }
}
