<?php

namespace Tests\Feature\Contracts;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\ContractNote;
use App\Models\ContractVersion;
use App\Support\Contracts\Document;
use App\Support\Contracts\Templates;

/** المسودة لا تضيع منها كتابة، ولا يتغير نصها بعد إرسالها، ولا تخرج بما لا يستطيع ملف العقد حمله. */
class DraftSafetyTest extends ContractTestCase
{
    public function test_an_old_page_does_not_write_over_a_newer_article(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $old = $this->loaded('a1');
        $this->on($this->lawyer)->get($this->to('draft', ['part' => 'a1']))->assertViewHas('loaded', $old);
        $reply = $this->savePart($this->lawyer, 'a1', ['blocks' => ['b1' => 'نص المحامي']])->assertOk()->json();
        $this->assertSame($this->loaded('a1'), $reply['loaded']);

        $admin = $this->admin();
        $this->savePart($admin, 'a1', ['loaded' => $old, 'blocks' => ['b1' => 'نص من صفحة قديمة']])
            ->assertConflict()->assertJson(['message' => __('contracts.server.part_moved')]);
        $form = ['step' => 'drafting', 'part' => 'a1', 'loaded' => $old, 'blocks' => ['b1' => 'نص من صفحة قديمة']];
        $this->on($admin)->post($this->to('draft.send'), $form)
            ->assertRedirect($this->to('draft', ['part' => 'a1']))->assertSessionHas('error', __('contracts.server.part_moved'));
        $this->post($this->to('draft.save'), ['loaded' => null] + $form)->assertSessionHasErrors('loaded');
        $this->assertSame('نص المحامي', $this->unit('a1.b1'));
        // جزء آخر لم يتغير يُحفظ من الصفحة نفسها.
        $this->savePart($admin, 'a2', ['blocks' => ['b1' => 'نص آخر']])->assertOk();
    }

    public function test_an_old_page_does_not_write_over_a_newer_template(): void
    {
        $address = route('contracts.templates.update', 'platform-ar');
        $page = route('contracts.templates.edit', ['platform-ar', 'part' => 'a1']);
        $old = $this->on($this->lawyer)->get($page)->assertOk()->viewData('loaded');
        $form = ['part' => 'a1', 'loaded' => $old, 'name' => 'منصة'];
        $this->post($address, $form + ['blocks' => ['b1' => 'تعريف أول']])->assertSessionHas('notice');
        $this->post($address, $form + ['blocks' => ['b1' => 'تعريف ثانٍ']])->assertRedirect($page)->assertSessionHas('error', __('contracts.server.part_moved'));
        $this->assertSame('تعريف أول', Document::unit(Templates::find('platform-ar')['document'], 'a1.b1'));
        $saved = AuditLog::where('action', AuditAction::ContractTemplateSaved)->sole();
        $this->assertSame([$this->lawyer->id, 'platform-ar', 'a1'], [$saved->user_id, $saved->meta['template'], $saved->meta['part']]);

        $this->post(route('contracts.templates.store'), ['name' => 'صيغة جديدة', 'kind' => 'app', 'locale' => 'ar'])->assertSessionHas('notice');
        $this->assertSame(1, AuditLog::where('action', AuditAction::ContractTemplateAdded)->count());
    }

    public function test_an_emptied_clause_is_refused_not_ignored(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $before = $this->unit('a1.b1');
        $this->savePart($this->lawyer, 'a1', ['blocks' => ['b1' => '  ']])->assertUnprocessable()->assertJson(['message' => __('contracts.server.refused.empty_clause')]);
        $this->assertSame($before, $this->unit('a1.b1'));
    }

    public function test_a_sent_version_never_changes(): void
    {
        $this->reach('pm_review');
        $sent = $this->contract()->current();
        $this->on($this->owner)->post($this->to('details.change'), ['note' => 'تغيّر الجوال']);
        $this->on($this->pm)->post($this->to('details.return'), ['step' => 'pm_review', 'note' => 'تم فتح البيانات']);
        $this->on($this->owner)->post($this->to('details'), $this->details());
        $this->on($this->pm)->post($this->to('request'), ['step' => 'request']);
        $this->assertSame([2, null], [$this->contract()->current()->number, $this->contract()->current()->sent_at]);
        $this->savePart($this->lawyer, 'a1', ['blocks' => ['b1' => 'نص لم يره المراجع']])->assertOk();
        $this->draftAndSend()->assertSessionMissing('error');
        $this->approve($this->pm, ['version' => $sent->id, 'step' => 'pm_review'])->assertSessionHas('error', __('contracts.server.stale'));
        $this->assertSame($sent->document, $sent->fresh()->document);

        // ولو بقي العقد في الصياغة على نسخة مرسلة لا يُحفظ عليها.
        $this->contract()->update(['step' => 'drafting']);
        $this->savePart($this->lawyer, 'a1', ['blocks' => ['b1' => 'تعديل متأخر']])->assertConflict();
        $this->assertSame('نص لم يره المراجع', $this->unit('a1.b1'));
    }

    public function test_symbols_the_pdf_cannot_draw_are_refused_everywhere(): void
    {
        $this->on($this->owner)->post($this->to('details'), $this->details(['address' => "عنوان \u{1F600}"]))->assertSessionHasErrors(['address' => __('contracts.server.invalid.characters')]);
        $this->reach('drafting');
        $this->draft($this->lawyer, 'ar', ['support' => "12 شهرًا \u{1F600}"])->assertSessionHasErrors(['values.support' => __('contracts.server.invalid.characters')]);
        $this->draft($this->lawyer);
        $this->complete();
        // نص وصل إلى المسودة من غير الشاشة يوقفه الإرسال.
        $version = $this->contract()->current();
        $version->update(['document' => Document::write($version->document, 'a1.b1', "نص \u{1F600}")]);
        $this->draftAndSend()->assertSessionHas('error', fn (string $error): bool => str_contains($error, 'رموز لا يمكن كتابتها') && str_contains($error, 'المادة'));
        $this->savePart($this->lawyer, 'a1', ['blocks' => ['b1' => "نص \u{1F600}"]])->assertUnprocessable()
            ->assertJson(['message' => __('contracts.server.refused.characters', ['characters' => "\u{1F600}"])]);
        $this->draft($this->lawyer);
        $this->complete();
        $this->project->update(['name' => "منصة \u{1F600}"]);
        $this->draft($this->lawyer);
        $this->complete();
        $this->draftAndSend()->assertSessionHas('error', fn (string $error): bool => str_contains($error, 'بيانات العقد'));
        $this->on($this->lawyer)->get($this->to('pdf'))->assertRedirect()->assertSessionHas('error');
    }

    public function test_an_applied_edit_is_cleaned_and_limited_like_any_text(): void
    {
        $this->reach('client_review');
        $this->note($this->owner, ['kind' => 'edit', 'body' => "نص\n\n\n\nجديد\u{0007}\u{202E}هنا"])->assertCreated();
        $this->note($this->owner, ['kind' => 'edit', 'body' => str_repeat('ك', 2000), 'segments' => [['u' => 'a2.b1', 'a' => 0, 'b' => 2]]])->assertCreated();
        $this->note($this->owner, ['kind' => 'edit', 'body' => "\u{1F600}", 'segments' => [['u' => 'a3.b1', 'a' => 0, 'b' => 2]]])->assertCreated();
        $this->sendNotes($this->owner);
        $version = $this->contract()->current();
        $version->update(['document' => Document::write($version->document, 'a2.b1', $this->unit('a2.b1').str_repeat('ن', 5000))]);
        [$first, $long, $odd] = ContractNote::orderBy('id')->pluck('id')->all();
        $apply = fn (int $note) => $this->on($this->lawyer)->postJson($this->to('notes.resolve', [$note]), ['action' => 'apply']);

        $apply($first)->assertOk();
        $this->assertStringStartsWith("نص\n\nجديد هنا", $this->unit('a1.b1'));
        $apply($long)->assertUnprocessable()->assertJson(['message' => __('contracts.server.refused.too_long', ['max' => 6000])]);
        $apply($odd)->assertUnprocessable()->assertJson(['message' => __('contracts.server.refused.characters', ['characters' => "\u{1F600}"])]);
    }

    public function test_the_date_line_keeps_exactly_one_blank(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $this->complete();
        $good = $this->unit('parties.b1');

        foreach (['أُبرم هذا العقد بين كل من:', $good.' رقم ........'] as $text) {
            $this->savePart($this->lawyer, 'parties', ['blocks' => ['b1' => $text]])->assertOk();
            $this->draftAndSend()->assertSessionHas('error', __('contracts.server.refused.undated'));
        }

        $this->savePart($this->lawyer, 'parties', ['blocks' => ['b1' => $good]])->assertOk();
        $this->draftAndSend()->assertSessionMissing('error');
    }

    public function test_the_log_keeps_the_drafting_steps_and_hides_them_from_the_client(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $this->draft($this->lawyer);
        $this->complete();
        $this->reach('pm_review');
        $this->note($this->pm)->assertCreated();
        $this->note($this->pm, ['kind' => 'edit', 'body' => 'تعديل', 'segments' => [['u' => 'a2.b1', 'a' => 0, 'b' => 2]]])->assertCreated();
        $this->sendNotes($this->pm);

        foreach (['done', 'apply'] as $at => $action) {
            $note = ContractNote::orderBy('id')->skip($at)->first();
            $this->on($this->lawyer)->postJson($this->to('notes.resolve', [$note->id]), ['action' => $action])->assertOk();
        }

        $internal = ['draft_created', 'draft_replaced', 'note_done', 'note_applied'];
        $this->assertSame([], array_diff(array_map(fn (string $type): string => 'contract_'.$type, $internal), $this->logged()));
        $this->reach('client_sign');
        $log = $this->on($this->pm)->get($this->to('show', ['view' => 'status']))->viewData('log');
        $client = $this->on($this->owner)->get($this->to('show'))->viewData('log');

        foreach ($internal as $type) {
            $title = __('contracts.server.log.'.$type, ['version' => $type === 'draft_replaced' ? 2 : 1]);
            $this->assertContains($title, array_column($log, 'title'));
            $this->assertNotContains($title, array_column($client, 'title'));
        }

        $this->assertSame(3, ContractVersion::count());
    }
}
