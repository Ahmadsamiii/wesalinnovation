<?php

namespace Tests\Feature\Contracts;

use App\Mail\ContractMail;
use App\Models\ContractSignature;
use App\Models\User;
use App\Support\Contracts\Document;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use LogicException;

class HappyPathTest extends ContractTestCase
{
    public function test_the_contract_goes_from_details_to_a_signed_pdf(): void
    {
        $this->on($this->owner)->get($this->to('show'))->assertOk()->assertViewIs('contracts.details-form');
        $this->reach('request');
        $this->on($this->owner)->get($this->to('show'))->assertOk()->assertViewIs('contracts.details-sent');
        $this->on($this->pm)->get($this->to('show'))->assertOk()->assertViewIs('contracts.request');
        $this->reach('drafting');
        $this->on($this->lawyer)->get($this->to('show'))->assertRedirect($this->to('template'));
        $this->get($this->to('template'))->assertOk();
        $this->reach('pm_review');
        $this->on($this->pm)->get($this->to('show'))->assertOk()->assertViewIs('contracts.review')->assertViewHas('mode', 'pm');
        $this->reach('ceo_approval');
        $this->on($this->ceo)->get($this->to('show'))->assertOk()->assertViewHas('mode', 'ceo');
        $this->reach('client_review');
        $this->on($this->owner)->get($this->to('show'))->assertOk()->assertViewHas('mode', 'client');
        $this->reach('client_sign');
        $this->on($this->signer())->get($this->to('sign'))->assertOk()->assertViewHas('party', 'client');
        $this->reach('ceo_sign');
        $this->on($this->ceo)->get($this->to('sign'))->assertOk()->assertViewHas('party', 'company');
        $contract = $this->reach('done');

        $this->assertSame('WI-C-2027-0001', $contract->number);
        $this->assertSame('contract_signed', $this->project->fresh()->status);
        $this->assertSame([
            'contract_details_sent', 'contract_requested', 'contract_draft_created', 'contract_draft_sent', 'contract_pm_approved', 'contract_ceo_approved', 'contract_shared',
            'contract_client_opened', 'contract_client_approved', 'contract_client_signed', 'contract_company_signed', 'contract_signed',
        ], $this->logged());
        $pdf = Storage::disk('local')->get($contract->signed_path);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame($contract->signed_hash, hash('sha256', $pdf));
        $this->assertSame('contract', $this->project->files()->sole()->category);
        $this->on($this->owner)->get($this->to('pdf'))->assertOk()->assertDownload();
        $this->get($this->to('read'))->assertOk()->assertSee('WI-C-2027-0001');
        $this->get($this->to('show'))->assertOk()->assertViewIs('contracts.status')->assertViewHas('download', true)
            ->assertViewHas('track', fn (array $track): bool => array_column($track['steps'], 'state') === ['done', 'done', 'done', 'done', 'done', 'now'])
            ->assertViewHas('log', null);
        $this->on($this->pm)->get($this->to('show'))->assertViewHas('log', fn (array $log): bool => count($log) === 10)
            ->assertViewHas('track', fn (array $track): bool => array_column($track['steps'], 'state') === array_fill(0, 9, 'done'));
    }

    public function test_each_step_tells_the_next_person_once(): void
    {
        $this->reach('done');
        $signer = User::where('email', 'signer@example.sa')->sole();
        $expected = [
            ['request', $this->pm], ['drafting', $this->lawyer], ['pm_review', $this->pm], ['ceo_approval', $this->ceo], ['draft', $this->owner],
            ['sign', $signer], ['approved', $this->owner], ['ceo_sign', $this->ceo], ['signed', $this->owner], ['signed', $signer], ['signed', $this->pm], ['signed', $this->lawyer], ['kickoff', $signer],
            ['kickoff_sent_pm', $this->pm], ['kickoff_sent_ceo', $this->ceo],
        ];
        $sent = Mail::sent(ContractMail::class)->map(fn (ContractMail $mail): string => $mail->key.' '.$mail->recipient->email);
        $this->assertSame(array_map(fn (array $pair): string => $pair[0].' '.$pair[1]->email, $expected), $sent->values()->all());
        $kickoff = Mail::sent(ContractMail::class)->first(fn (ContractMail $mail): bool => $mail->key === 'kickoff')->url;
        $this->assertSame(route('projects.meeting', $this->project), $kickoff);
        auth()->logout();
        $this->get($kickoff)->assertRedirect(route('login'));
        $this->signedIn($signer)->get($kickoff)->assertRedirectContains('/kickoff/TESTOFFR?');
        $this->signedIn($this->lawyer)->get($kickoff)->assertNotFound();
    }

    public function test_the_draft_and_the_signed_contract_travel_with_their_mails(): void
    {
        $this->reach('client_review');
        $draft = Mail::sent(ContractMail::class)->last();
        $this->assertSame('مسودة العقد، النسخة 1.pdf', $draft->attachments()[0]->as);
        $this->reach('done');
        $signed = Mail::sent(ContractMail::class)->first(fn (ContractMail $mail): bool => $mail->key === 'signed');
        $this->assertSame('العقد الموقّع WI-C-2027-0001.pdf', $signed->attachments()[0]->as);
        $signed->assertSeeInHtml('WI-C-2027-0001');
    }

    public function test_the_document_is_filled_from_the_plan_and_the_details(): void
    {
        $document = $this->reach('pm_review')->current()->document;
        $units = Document::units($document);
        $text = implode("\n", $units);

        foreach (['خالد التجريبي', 'رئيس مجلس الإدارة', 'قرار مجلس الإدارة رقم 7 بتاريخ 1 نوفمبر 2026', "24,000\u{A0}\u{20C1}", 'أربعة وعشرون ألف ريال سعودي', '30 يوم عمل', 'المرحلة 1: التصميم', 'مجانًا', 'ملف التصميم', 'اعتماد النطاق', 'بعد التسليم', 'تعيين ممثل', 'TESTOFFR'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }

        $this->assertStringNotContainsString('{{', json_encode($document));
        $this->assertSame([], Document::blanks($document));
    }

    public function test_the_signatures_hold_the_same_text_and_never_change(): void
    {
        $contract = $this->reach('done');
        $hashes = $contract->signatures()->pluck('document_hash')->unique();
        $this->assertSame([Document::hash($contract->shared()->document)], $hashes->all());
        $signature = ContractSignature::where('party', 'client')->sole();
        $this->assertSame(['خالد التجريبي', 'رئيس مجلس الإدارة', 'جهة تجريبية'], [$signature->name, $signature->title, $signature->entity]);
        $this->assertStringNotContainsString('lines', (string) $signature->getRawOriginal('strokes'));

        $this->expectException(LogicException::class);
        $signature->update(['name' => 'x']);
    }

    public function test_the_next_contract_of_the_year_takes_the_next_number(): void
    {
        $this->reach('done');
        $this->project = $this->newProject('TESTOFF2');
        $this->assertSame('WI-C-2027-0002', $this->reach('done')->number);
    }

    public function test_an_owner_who_signs_goes_straight_to_the_signing_page(): void
    {
        $this->on($this->owner)->post($this->to('details'), $this->details(['same_person' => '1']))->assertSessionHasNoErrors();
        $this->reach('client_review');
        $this->on($this->owner)->get($this->to('show'))->assertViewHas('approveLabel', __('contracts.server.approve.and_sign'));
        $this->approve($this->owner);
        $this->assertSame($this->owner->id, $this->contract()->signatory_id);
        $this->get($this->to('show'))->assertRedirect($this->to('sign'));
        $this->sign($this->owner);
        $this->assertSame('ceo_sign', $this->contract()->step);
        $this->assertSame(1, $this->project->members()->count());
    }

    public function test_an_english_contract_has_no_arabic_letter(): void
    {
        $this->on($this->owner)->post($this->to('details'), $this->details([
            'license' => '1234', 'address' => '1 Sample Street, Abha 62521', 'signatory_name' => 'Khalid Sample', 'signatory_title' => 'Board chairman', 'rep_name' => 'Salma Sample',
        ]));
        $this->reach('drafting');
        $this->draft($this->lawyer, 'en');
        $this->complete('None');
        $this->draftAndSend()->assertSessionMissing('error');
        $contract = $this->reach('done');
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', json_encode($contract->shared()->document, JSON_UNESCAPED_UNICODE));
        $this->assertSame('Sample organisation', $contract->signatureOf('client')->entity);
        $this->assertStringContainsString('twenty-four thousand Saudi riyals', implode("\n", Document::units($contract->shared()->document)));
    }

    public function test_an_english_contract_with_arabic_details_is_not_sent(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer, 'en', ['csign' => 'خالد'])->assertSessionHasErrors('values.csign');
        $this->draft($this->lawyer, 'en', ['caddr' => '1 Sample Street', 'csign' => 'Khalid Sample', 'ctitle' => 'Board chairman', 'crep' => 'Salma Sample']);
        $this->complete('None');
        $this->savePart($this->lawyer, 'a1', ['blocks' => ['b1' => 'نص عربي']])->assertOk();
        $this->draftAndSend()->assertSessionHas('error', fn (string $error): bool => str_contains($error, 'نص عربي'));
        $this->assertSame('drafting', $this->contract()->step);
    }
}
