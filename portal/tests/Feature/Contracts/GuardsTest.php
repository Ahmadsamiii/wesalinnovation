<?php

namespace Tests\Feature\Contracts;

use App\Enums\MemberRole;
use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Models\Contract;
use App\Models\ContractSignature;
use App\Models\ContractTemplate;
use App\Models\ContractVersion;
use App\Support\Contracts\ContractFiles;
use App\Support\Contracts\Document;
use App\Support\Contracts\Templates;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class GuardsTest extends ContractTestCase
{
    public function test_a_person_outside_the_project_finds_nothing(): void
    {
        $this->reach('client_review');
        $outsiders = [$this->client('stranger@example.sa'), $this->staff('other@wesalinnovation.sa'), $this->staff('pm2@wesalinnovation.sa', PortalSystem::Projects, 'project_manager')];

        foreach ($outsiders as $user) {
            foreach (['show', 'read', 'pdf', 'file', 'authorization', 'template', 'draft', 'sign', 'code'] as $page) {
                $this->on($user)->get($this->to($page))->assertNotFound();
            }

            foreach (['details', 'details.return', 'details.change', 'request', 'create', 'draft.save', 'draft.send', 'review', 'sign.store', 'code.confirm', 'code.resend', 'notes.store'] as $action) {
                $this->on($user)->post($this->to($action), ['intent' => 'save'])->assertNotFound();
            }
        }
    }

    public function test_a_viewer_follows_the_steps_and_reads_only_the_signed_contract(): void
    {
        $viewer = $this->client('viewer@example.sa');
        $this->project->members()->create(['user_id' => $viewer->id, 'role' => MemberRole::Viewer]);
        $this->reach('client_review');
        $this->on($viewer)->get($this->to('show'))->assertOk()->assertViewIs('contracts.status')->assertViewHas('details', null);
        $this->get($this->to('read'))->assertForbidden();
        $this->get($this->to('pdf'))->assertForbidden();
        $this->get($this->to('file'))->assertForbidden();
        $this->get($this->to('authorization'))->assertForbidden();
        $this->approve($viewer)->assertForbidden();
        $this->reach('done');
        $this->on($viewer)->get($this->to('read'))->assertOk();
    }

    public function test_an_older_project_signed_outside_has_no_contract_page(): void
    {
        Contract::query()->delete();
        $this->project->update(['status' => 'in_progress']);
        $this->on($this->pm)->get($this->to('show'))->assertNotFound();
        $this->project->update(['status' => 'awaiting_contract']);
        $this->get($this->to('show'))->assertOk();
    }

    public function test_a_second_submit_and_an_old_page_change_nothing(): void
    {
        $this->reach('request');
        $this->on($this->owner)->post($this->to('details'), $this->details())->assertRedirect($this->to('show'))->assertSessionHas('error', __('contracts.server.stale'));
        $this->reach('pm_review');
        $old = $this->contract()->current()->id;
        $this->approve($this->pm);
        $this->approve($this->pm, ['step' => 'pm_review'])->assertSessionHas('error', __('contracts.server.stale'));
        $this->assertSame('ceo_approval', $this->contract()->step);

        $this->note($this->ceo);
        $this->sendNotes($this->ceo);
        $this->on($this->lawyer)->post($this->to('notes.resolve', [$this->contract()->notes()->sole()->id]), ['action' => 'done']);
        $this->draftAndSend();
        $this->approve($this->pm, ['version' => $old])->assertSessionHas('error', __('contracts.server.stale'));
        $this->note($this->pm, ['version' => $old])->assertConflict()->assertJson(['message' => __('contracts.server.stale')]);
        $this->assertSame('pm_review', $this->contract()->step);
        $this->assertCount(2, array_keys($this->logged(), 'contract_draft_sent', true));
    }

    public function test_the_details_are_saved_unfinished_and_sent_complete(): void
    {
        $this->on($this->owner)->post($this->to('details'), ['intent' => 'save', 'license' => '99'])->assertSessionHasNoErrors();
        $this->assertSame(['details', '99', 'draft'], [$this->contract()->step, $this->contract()->details->license, $this->contract()->details->status]);
        $this->post($this->to('details'), ['intent' => 'send'])->assertSessionHasErrors(['entity_name', 'signatory_email', 'auth_type', 'authorization']);
        $this->post($this->to('details'), $this->details(['authorization' => UploadedFile::fake()->create('x.exe', 10)]))->assertSessionHasErrors('authorization');
        $this->post($this->to('details'), $this->details(['authorization' => UploadedFile::fake()->create('x.pdf', 21000, 'application/pdf')]))->assertSessionHasErrors('authorization');

        foreach (['someone@wesalinnovation.sa', $this->lawyer->email] as $email) {
            $this->post($this->to('details'), $this->details(['signatory_email' => $email]))->assertSessionHasErrors('signatory_email');
        }

        $this->post($this->to('details'), $this->details())->assertSessionHasNoErrors();
        $this->assertSame('request', $this->contract()->step);
        $this->assertSame('signer@example.sa', $this->contract()->details->signatory_email);
    }

    public function test_the_authorization_is_private_and_a_new_file_replaces_the_old(): void
    {
        $this->on($this->owner)->post($this->to('details'), $this->details(['intent' => 'save']));
        $first = $this->contract()->details->auth_path;
        $this->post($this->to('details'), $this->details());
        $path = $this->contract()->details->auth_path;
        Storage::disk('local')->assertMissing($first)->assertExists($path);
        $this->assertStringNotContainsString('authorization', $path);

        foreach ([$this->owner, $this->pm, $this->lawyer, $this->ceo, $this->admin()] as $user) {
            $this->on($user)->get($this->to('authorization'))->assertOk()->assertDownload('authorization.pdf');
        }

        $second = $this->client('second@example.sa');
        $this->project->members()->create(['user_id' => $second->id, 'role' => MemberRole::Owner]);
        $this->on($second)->get($this->to('authorization'))->assertForbidden();
    }

    public function test_the_details_go_back_with_a_note_and_the_client_can_ask_for_a_change(): void
    {
        $this->reach('request');
        $this->on($this->pm)->post($this->to('details.return'), ['step' => 'request', 'note' => 'السند غير واضح'])->assertSessionHas('notice');
        $this->on($this->owner)->get($this->to('show'))->assertViewHas('returnedNote', 'السند غير واضح')->assertSee('السند غير واضح');
        $this->reach('drafting');
        $this->on($this->pm)->post($this->to('details.return'), ['note' => 'x'])->assertSessionHas('error');
        $this->on($this->owner)->post($this->to('details.change'), ['note' => 'تغيّر العنوان'])->assertSessionHas('notice');
        $this->on($this->pm)->get($this->to('show'))->assertViewHas('canReturn', true)->assertViewHas('changeNote', 'تغيّر العنوان');
        $this->on($this->lawyer)->get($this->to('show', ['view' => 'status']))->assertViewHas('canReturn', false);
        $this->on($this->pm)->post($this->to('details.return'), ['note' => 'تم فتح البيانات'])->assertSessionHas('notice');
        $this->assertSame('details', $this->contract()->step);
    }

    public function test_a_draft_with_blanks_is_not_sent_and_values_of_the_offer_stay(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer, 'ar', ['amount' => '1 ريال سعودي', 'review' => '4 أيام عمل']);
        $text = implode("\n", Document::units($this->contract()->current()->document));
        $this->assertStringContainsString("24,000\u{A0}\u{20C1}", $text);
        $this->assertStringNotContainsString('1 ريال سعودي (', $text);
        $this->assertStringContainsString('4 أيام عمل', $text);
        $this->on($this->lawyer)->post($this->to('draft.send'), ['step' => 'drafting'])->assertSessionHas('error', fn (string $error): bool => str_contains($error, 'الملحق 4'));
        $this->assertSame('drafting', $this->contract()->step);
    }

    public function test_an_article_is_edited_with_clauses_added_and_removed(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $before = Document::part($this->contract()->current()->document, 'a9');
        $data = ['part' => 'a9', 'loaded' => $this->loaded('a9'), 'title' => 'عنوان جديد', 'blocks' => ['b1' => "نص معدل\x07"], 'add' => 'بند مضاف', 'remove' => ['b2'], 'step' => 'drafting'];
        $this->on($this->lawyer)->post($this->to('draft.save'), $data)->assertRedirect($this->to('draft', ['part' => 'a9']));
        $after = Document::part($this->contract()->current()->document, 'a9');
        $this->assertSame(['عنوان جديد', 'نص معدل', 'بند مضاف'], [$after['title'], $after['blocks'][0]['text'], end($after['blocks'])['text']]);
        $this->assertCount(count($before['blocks']), $after['blocks']);
        $this->assertSame(array_map(fn (int $n): string => '9.'.$n, range(1, count($after['blocks']))), array_column($after['blocks'], 'number'));

        $this->savePart($this->lawyer, 'a9', ['blocks' => ['b1' => 'حفظ تلقائي']])->assertOk()->assertJson(['saved' => true]);
        $this->savePart($this->lawyer, 'a99', ['loaded' => 'x'])->assertUnprocessable()->assertJson(['message' => __('contracts.server.refused.part')]);
        $this->savePart($this->lawyer, 'a9', ['remove' => array_column($after['blocks'], 'key')])->assertUnprocessable();
        // جدول المبالغ مقفل ولو أُرسلت خلاياه.
        $this->savePart($this->lawyer, 'x1', ['cells' => ['b1' => [1 => [3 => '1']]]])->assertOk();
        $this->assertSame('24,000', Document::unit($this->contract()->current()->document, 'x1.b1.r1.c3'));
    }

    public function test_a_template_change_reaches_new_contracts_only(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $address = route('contracts.templates.update', 'platform-ar');
        $loaded = fn (string $part): string => Document::fingerprint(Document::part(Templates::find('platform-ar')['document'], $part));
        $this->on($this->lawyer)->post($address, ['part' => 'a1', 'loaded' => $loaded('a1'), 'name' => 'منصة', 'blocks' => ['b1' => 'تعريف جديد']])->assertSessionHas('notice');
        $this->assertStringNotContainsString('تعريف جديد', implode(Document::units($this->contract()->current()->document)));
        $this->draft($this->lawyer);
        $this->assertSame('تعريف جديد', Document::unit($this->contract()->current()->document, 'a1.b1'));
        $this->post($address, ['part' => 'parties', 'loaded' => $loaded('parties'), 'name' => 'منصة', 'blocks' => ['b3' => 'بلا خانات', 'b2' => 'بلا خانات']])->assertSessionHas('error', __('contracts.server.refused.slots'));
        $this->post(route('contracts.templates.store'), ['name' => 'Maintenance', 'kind' => 'app', 'locale' => 'en'])->assertSessionHas('notice');
        $added = ContractTemplate::where('name', 'Maintenance')->sole();
        $this->get(route('contracts.templates.edit', $added->slug.'-en'))->assertOk()->assertSee('Maintenance');
        $this->get(route('contracts.templates.edit', '..-ar'))->assertNotFound();
    }

    public function test_a_signature_needs_a_drawing_consent_and_the_right_version(): void
    {
        $contract = $this->reach('client_sign');
        $signer = $this->signer();
        $good = ['step' => 'client_sign', 'version' => $contract->shared_version_id, 'consent' => '1', 'strokes' => $this->strokes()];
        $dot = json_encode(['w' => 420, 'h' => 170, 'width' => 4, 'lines' => [[[10, 10]]]]);
        $many = json_encode(['w' => 420, 'h' => 170, 'width' => 4, 'lines' => array_fill(0, 61, [[0, 0], [300, 100]])]);

        foreach ([['strokes' => ''], ['strokes' => $dot], ['strokes' => $many], ['strokes' => '{"w":420}'], ['strokes' => '[]']] as $bad) {
            $this->on($signer)->post($this->to('sign.store'), $bad + $good)->assertSessionHasErrors('strokes');
        }

        $this->post($this->to('sign.store'), ['consent' => null] + $good)->assertSessionHasErrors('consent');
        $this->post($this->to('sign.store'), ['version' => 999] + $good)->assertSessionHas('error', __('contracts.server.stale'));
        $this->get($this->to('code'))->assertRedirect($this->to('sign'));
        $this->post($this->to('code.confirm'), $this->boxes('123456'))->assertRedirect($this->to('sign'));
        $this->assertSame(0, ContractSignature::count());
        $this->drawn($this->owner)->assertForbidden();
    }

    public function test_a_wrong_code_signs_nothing_and_five_lock(): void
    {
        $this->reach('client_sign');
        $signer = $this->signer();
        $this->drawn($signer)->assertRedirect($this->to('code'));
        $this->get($this->to('code'))->assertOk();
        $wrong = $this->boxes($this->wrongCode($this->sentCode()));

        foreach (range(1, 5) as $try) {
            $this->post($this->to('code.confirm'), $wrong)->assertSessionHasErrors('code');
        }

        $this->post($this->to('code.confirm'), $this->boxes($this->sentCode()))->assertSessionHasErrors(['code' => __('contracts.server.code.locked')]);
        $this->assertSame([0, 'client_sign'], [ContractSignature::count(), $this->contract()->step]);
        $this->travel(16)->minutes();
        $this->sign($signer);
        $this->assertSame('ceo_sign', $this->contract()->step);
    }

    public function test_a_failed_pdf_leaves_the_contract_unsigned(): void
    {
        $this->reach('ceo_sign');
        $this->app->bind(ContractFiles::class, fn () => new class extends ContractFiles
        {
            protected function render(array $document, array $options): string
            {
                throw new RuntimeException('no pdf');
            }
        });
        $files = Storage::disk('local')->allFiles();
        $this->sign($this->ceo)->assertServerError();
        $this->assertSame(['ceo_sign', 1, null], [$this->contract()->step, ContractSignature::count(), $this->contract()->signed_path]);
        $this->assertSame('awaiting_contract', $this->project->fresh()->status);
        $this->assertSame($files, Storage::disk('local')->allFiles());
    }

    public function test_a_suspended_account_cannot_be_named_as_signatory(): void
    {
        $blocked = $this->client('blocked@example.sa');
        $blocked->forceFill(['status' => UserStatus::Suspended])->save();
        $this->on($this->owner)->post($this->to('details'), $this->details(['signatory_email' => 'blocked@example.sa']))->assertSessionHasErrors('signatory_email');
        $this->assertSame(UserStatus::Suspended, $blocked->fresh()->status);
    }

    public function test_every_template_builds_in_both_languages(): void
    {
        $this->reach('drafting');

        foreach (['platform', 'app', 'design', 'consult', 'training', 'event'] as $kind) {
            foreach (['ar', 'en'] as $locale) {
                $this->on($this->lawyer)->get($this->to('template', ['locale' => $locale]))->assertOk();
                $this->post($this->to('create'), ['kind' => $kind, 'locale' => $locale])->assertSessionMissing('error');
                $document = ContractVersion::orderByDesc('number')->first()->document;
                $this->assertStringNotContainsString('{{', json_encode($document), "$kind.$locale");
                $this->assertSame($locale === 'en' ? 0 : 1, preg_match('/\p{Arabic}/u', implode(Document::units($document))), "$kind.$locale");
            }
        }
    }
}
