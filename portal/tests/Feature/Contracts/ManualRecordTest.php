<?php

namespace Tests\Feature\Contracts;

use App\Models\User;
use Illuminate\Testing\TestResponse;

/** تسجيل عقد وُقّع خارج البوابة: تأكيد قبله، وتراجع بعده لمدير النظام وحده. */
class ManualRecordTest extends ContractTestCase
{
    public function test_the_record_asks_for_a_confirmation(): void
    {
        $page = $this->on($this->root())->get(route('projects.show', $this->project))->assertOk();
        $page->assertSee(__('projects.manage.outside.warning'))->assertSee(__('projects.manage.outside.confirm'));
        $this->on($this->pm)->get(route('projects.show', $this->project))->assertDontSee('id="manage-title"', false);
    }

    public function test_the_admin_undoes_a_record_and_the_contract_returns_to_its_step(): void
    {
        $this->reach('drafting');
        $this->record();
        $this->get(route('projects.show', $this->project))->assertSee(__('projects.event.contract_signed'))->assertSee(__('projects.manage.outside.undo'));

        $this->undo()->assertRedirect(route('projects.show', $this->project))->assertSessionMissing('error');
        $this->assertSame(['awaiting_contract', 'drafting', null], [$this->project->fresh()->status, $this->contract()->step, $this->contract()->effective_at]);
        $this->get(route('projects.show', $this->project))->assertDontSee(__('projects.event.contract_signed'))->assertDontSee(__('projects.manage.outside.undo'));
        // السجل الداخلي يُبقي الحدثين، والعميل لا يراهما.
        $this->on($this->pm)->get($this->to('show', ['view' => 'status']))->assertSee(__('contracts.server.log.manual_undone'));
        $this->on($this->owner)->get($this->to('show', ['view' => 'status']))->assertDontSee(__('contracts.server.log.manual_undone'));
    }

    public function test_a_second_record_after_an_undo_is_shown_again(): void
    {
        $this->record();
        $this->undo();
        $this->record();
        $this->get(route('projects.show', $this->project))->assertSee(__('projects.event.contract_signed'));
        $this->assertSame('details', $this->project->events()->where('type', 'contract_manual')->latest('id')->first()->meta['from']);
    }

    public function test_only_the_admin_undoes_it_and_only_before_the_kickoff(): void
    {
        $this->record();

        foreach ([$this->pm, $this->owner] as $user) {
            $this->on($user);
            $this->undo()->assertForbidden();
        }

        $this->project->update(['kickoff_date' => '2027-01-10', 'status' => 'in_progress']);
        $this->on($this->root());
        $this->undo()->assertSessionHas('error');
        $this->assertSame('done', $this->contract()->step);
    }

    public function test_a_contract_signed_in_the_portal_is_never_undone(): void
    {
        $this->reach('done');
        $this->on($this->root())->get(route('projects.show', $this->project))->assertDontSee(__('projects.manage.outside.undo'));
        $this->undo()->assertConflict();
        $this->assertSame(['contract_signed', 'done'], [$this->project->fresh()->status, $this->contract()->step]);
    }

    /** تسجيل سبق حفظ الخطوة: لا زر يفتح خطأ. */
    public function test_a_record_without_its_step_offers_no_undo(): void
    {
        $this->record();
        $this->project->events()->where('type', 'contract_manual')->delete();
        $this->get(route('projects.show', $this->project))->assertOk()->assertDontSee(__('projects.manage.outside.undo'));
    }

    /** الحساب نفسه في كل طلب. */
    private function root(): User
    {
        return User::where('email', 'admin@wesalinnovation.sa')->first() ?? $this->admin();
    }

    private function record(): void
    {
        $this->on($this->root())->post(route('projects.advance', $this->project), ['from' => 'awaiting_contract'])->assertRedirect();
    }

    private function undo(): TestResponse
    {
        return $this->post(route('projects.contract.undo', $this->project));
    }
}
