<?php

namespace Tests\Feature\Contracts;

use App\Mail\ContractMail;
use App\Models\ContractNote;
use App\Support\Contracts\Document;
use App\Support\Contracts\Notes;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

class NotesTest extends ContractTestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function reviews(): array
    {
        return ['project manager' => ['pm_review'], 'ceo' => ['ceo_approval'], 'client' => ['client_review']];
    }

    #[DataProvider('reviews')]
    public function test_notes_from_each_reviewer_return_the_contract_to_drafting(string $step): void
    {
        $this->reach($step);
        $reviewer = ['pm_review' => $this->pm, 'ceo_approval' => $this->ceo, 'client_review' => $this->owner][$step];
        $this->note($reviewer)->assertCreated();
        $this->approve($reviewer)->assertSessionHas('error', __('contracts.server.refused.notes_unsent'));
        $this->sendNotes($reviewer);

        $contract = $this->contract();
        $this->assertSame(['drafting', 2], [$contract->step, $contract->current()->number]);
        $this->assertSame('notes '.$this->lawyer->email, Mail::sent(ContractMail::class)->map(fn (ContractMail $mail): string => $mail->key.' '.$mail->recipient->email)->last());
        $this->on($this->lawyer)->get($this->to('show'))->assertOk()->assertViewHas('mode', 'legal');
        $this->draftAndSend()->assertSessionHas('error', __('contracts.server.refused.notes_open'));

        $this->resolve('done')->assertOk()->assertJsonPath('notes.0.resolved', 'done');
        $this->draftAndSend()->assertSessionMissing('error');
        $this->assertSame('pm_review', $this->contract()->step);
        $this->reach('client_review');
        $this->assertSame($step === 'client_review' ? 2 : 1, $this->contract()->shared()->sharedNumber());
    }

    public function test_an_edit_is_applied_and_other_notes_follow_their_text(): void
    {
        $this->reach('pm_review');
        $text = Document::unit($this->contract()->current()->document, 'a1.b1');
        $end = mb_strlen($text);
        $this->note($this->pm, ['kind' => 'edit', 'body' => 'نص أطول من الأصل', 'segments' => [['u' => 'a1.b1', 'a' => 0, 'b' => 4]]])->assertCreated();
        $this->note($this->pm, ['segments' => [['u' => 'a1.b1', 'a' => $end - 5, 'b' => $end]]])->assertCreated();
        $this->sendNotes($this->pm);
        $reply = $this->resolve('apply')->assertOk()->json();

        $new = 'نص أطول من الأصل'.mb_substr($text, 4);
        $this->assertSame($new, $reply['units']['a1.b1']);
        $segment = $reply['notes'][1]['segments'][0];
        $this->assertSame([mb_strlen($new) - 5, mb_strlen($new)], [$segment['a'], $segment['b']]);
        $this->assertSame($segment['q'], mb_substr($new, $segment['a'], 5));
    }

    public function test_a_note_whose_text_is_gone_keeps_its_quote_without_a_place(): void
    {
        $segment = ['u' => 'a1.b1', 'a' => 4, 'b' => 8, 'q' => 'كلمة'];
        $this->assertSame(['u' => 'a1.b1', 'a' => 0, 'b' => 0, 'q' => 'كلمة'], Notes::follow($segment, 'هذه كلمة', 'نص جديد'));
        $this->assertSame(9, Notes::follow($segment, 'هذه كلمة هنا', 'هذه هنا، كلمة')['a']);
        $this->assertSame($segment, Notes::follow($segment, 'هذه كلمة هنا', 'هذه كلمة هناك كلمة'));
        // من فقد موضعه يعود إليه إن عاد نصه.
        $this->assertSame(4, Notes::follow(['a' => 0, 'b' => 0] + $segment, 'نص جديد', 'هذه كلمة')['a']);
    }

    public function test_the_quote_is_taken_from_the_saved_text_and_bad_places_are_refused(): void
    {
        $this->reach('pm_review');
        $this->note($this->pm, ['segments' => [['u' => 'a1.b1', 'a' => 0, 'b' => 3, 'q' => 'نص مزور']]])->assertCreated();
        $text = Document::unit($this->contract()->current()->document, 'a1.b1');
        $this->assertSame(mb_substr($text, 0, 3), ContractNote::sole()->segments[0]['q']);

        foreach ([['u' => 'a99.b1', 'a' => 0, 'b' => 3], ['u' => 'a1.b1', 'a' => 0, 'b' => 99999], ['u' => 'a1.b1', 'a' => 3, 'b' => 3], ['u' => '../x', 'a' => 0, 'b' => 1]] as $segment) {
            $this->note($this->pm, ['segments' => [$segment]])->assertUnprocessable()->assertJsonStructure(['message']);
        }
    }

    public function test_a_table_from_the_offer_cannot_be_edited_by_a_note(): void
    {
        $this->reach('pm_review');
        $this->note($this->pm, ['kind' => 'edit', 'body' => '1', 'segments' => [['u' => 'x1.b1.r1.c3', 'a' => 0, 'b' => 2]]])->assertCreated();
        $this->sendNotes($this->pm);
        $this->resolve('apply')->assertUnprocessable();
    }

    public function test_only_the_author_changes_an_unsent_note(): void
    {
        $this->reach('client_review');
        $this->note($this->owner)->assertCreated();
        $note = ContractNote::sole();
        $body = ['version' => $this->contract()->current()->id, 'kind' => 'edit', 'body' => 'نص معدل', 'segments' => [['u' => 'a2.b1', 'a' => 0, 'b' => 2]]];
        $address = $this->to('notes.update', [$note->id]);
        $this->on($this->pm)->patchJson($address, $body)->assertNotFound();
        $this->on($this->owner)->patchJson($address, $body)->assertOk()->assertJsonPath('note.body', 'نص معدل');
        $this->sendNotes($this->owner);
        $this->on($this->owner)->patchJson($address, $body)->assertConflict();
        $this->deleteJson($address)->assertConflict();
        $this->assertNotNull($note->fresh());
    }

    public function test_the_client_never_receives_internal_notes_or_unshared_versions(): void
    {
        $this->reach('pm_review');
        $this->note($this->pm, ['body' => 'سر داخلي من المدير']);
        $this->sendNotes($this->pm);
        $this->resolve('done');
        $this->draftAndSend();
        $this->on($this->owner)->get($this->to('read'))->assertNotFound();
        $this->get($this->to('pdf'))->assertNotFound();
        $this->get($this->to('show'))->assertOk()->assertDontSee('سر داخلي')->assertDontSee(__('contracts.server.roles.legal'));

        $this->reach('client_review');
        $this->on($this->owner)->get($this->to('show'))->assertOk()->assertDontSee('سر داخلي')->assertViewHas('notes', [])
            ->assertViewHas('version', fn (array $version): bool => $version['number'] === 1);
        $this->note($this->owner, ['body' => 'مسودة ملاحظة العميل']);
        $this->on($this->pm)->get($this->to('show'))->assertDontSee('مسودة ملاحظة العميل');
        $this->sendNotes($this->owner);

        // بعد إرسالها يقرأ العميل نسخته، لا نسخة العمل الجديدة.
        $version = $this->contract()->current();
        $version->update(['document' => Document::write($version->document, 'a1.b1', 'نص قيد العمل')]);
        $this->on($this->owner)->get($this->to('read'))->assertOk()->assertDontSee('نص قيد العمل');
        $this->on($this->lawyer)->get($this->to('read'))->assertOk()->assertSee('نص قيد العمل');
        $this->on($this->owner)->get($this->to('draft'))->assertRedirect($this->to('show'));
    }

    private function resolve(string $action): TestResponse
    {
        $note = ContractNote::whereNull('resolved_at')->whereNotNull('sent_at')->orderBy('id')->first();

        return $this->on($this->lawyer)->postJson($this->to('notes.resolve', [$note->id]), ['action' => $action]);
    }
}
