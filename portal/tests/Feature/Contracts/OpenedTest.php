<?php

namespace Tests\Feature\Contracts;

use App\Models\ContractNote;
use App\Support\Contracts\ContractLog;
use App\Support\Projects\Overview;

/** تسجيل فتح العميل مسودة العقد: لفريق وصال وحده، مرة لكل دورة اطلاع. */
class OpenedTest extends ContractTestCase
{
    private function opens(): int
    {
        return $this->project->events()->where('type', 'contract_client_opened')->count();
    }

    public function test_the_first_open_is_logged_once_for_staff_only(): void
    {
        $this->reach('client_review');

        $this->assertSame(0, $this->opens());

        $this->on($this->owner)->get($this->to('show'))->assertOk();
        $this->on($this->owner)->get($this->to('show'))->assertOk();

        $this->assertSame(1, $this->opens());
        $this->assertSame($this->owner->id, $this->project->events()->where('type', 'contract_client_opened')->value('user_id'));

        $this->on($this->ceo)->get($this->to('show', ['view' => 'status']))->assertOk()->assertDontSee(__('contracts.server.log.client_opened', ['version' => 1]));
        $this->on($this->pm)->get($this->to('show', ['view' => 'status']))->assertOk()
            ->assertSee(__('contracts.server.log.client_opened', ['version' => 1]));
    }

    public function test_a_new_round_of_review_logs_a_new_open(): void
    {
        $this->reach('client_review');
        $this->on($this->owner)->get($this->to('show'))->assertOk();
        $this->note($this->owner)->assertCreated();
        $this->travel(2)->minutes();
        $this->sendNotes($this->owner);
        $this->on($this->lawyer)->postJson($this->to('notes.resolve', [ContractNote::sole()->id]), ['action' => 'done'])->assertOk();
        $this->travel(2)->minutes();
        $this->reach('client_review');
        $this->travel(2)->minutes();

        $this->on($this->owner)->get($this->to('show'))->assertOk();
        $this->on($this->owner)->get($this->to('show'))->assertOk();

        $this->assertSame(2, $this->opens());
    }

    public function test_staff_reviewing_in_their_own_steps_does_not_log_an_open(): void
    {
        $this->reach('drafting');
        $this->reach('pm_review');
        $this->on($this->pm)->get($this->to('show'))->assertOk()->assertViewHas('mode', 'pm');
        $this->reach('ceo_approval');
        $this->on($this->ceo)->get($this->to('show'))->assertOk()->assertViewHas('mode', 'ceo');
        $this->reach('client_review');
        $this->on($this->pm)->get($this->to('show'))->assertOk();
        $this->on($this->ceo)->get($this->to('show', ['view' => 'status']))->assertOk();

        $this->assertSame(0, $this->opens());
    }

    public function test_the_client_never_sees_it_in_the_log_or_the_project_feed(): void
    {
        $contract = $this->reach('client_review');
        $this->on($this->owner)->get($this->to('show'))->assertOk();

        $label = __('contracts.server.log.client_opened', ['version' => 1]);
        $this->assertContains($label, array_column(ContractLog::of($contract->fresh(), true), 'title'));
        $this->assertNotContains($label, array_column(ContractLog::of($contract->fresh(), false), 'title'));
        $this->assertNotContains('contract_client_opened', Overview::of($this->project, 'client')['updates']->pluck('type')->all());
        $this->assertNotContains('contract_client_opened', Overview::of($this->project, 'team')['updates']->pluck('type')->all());
        $this->on($this->owner)->get($this->to('show'))->assertDontSee(__('contracts.server.log.client_opened', ['version' => 1]));
    }
}
