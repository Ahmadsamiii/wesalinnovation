<?php

namespace Tests\Feature\Contracts;

use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Models\Project;
use App\Models\RoleAssignment;
use App\Support\Contracts\Flow;
use App\Support\Projects\NextStep;
use Illuminate\Support\Facades\Lang;
use PHPUnit\Framework\Attributes\DataProvider;

/** بطاقة الخطوة الحالية: لكل صفة ما عليها الآن أو من تنتظره. */
class NextStepTest extends ContractTestCase
{
    public function test_the_first_step_belongs_to_the_owner_and_the_manager_waits(): void
    {
        $this->on($this->owner)->get(route('projects.show', $this->project))->assertOk()
            ->assertSee(__('guide.now'))->assertSee(__('guide.mine.contract.details.title'))->assertSee($this->to('show'), false);
        $this->on($this->pm)->get(route('projects.show', $this->project))->assertOk()
            ->assertSee(__('guide.waiting'))->assertSee(__('guide.wait.contract.staff.details.title'));
        $this->get(route('home'))->assertSee(__('guide.wait.contract.staff.details.title'));
    }

    public function test_the_manager_requests_the_contract_once_the_details_arrive(): void
    {
        $this->reach('request');
        $this->assertStep($this->step($this->pm, 'manager'), true, 'guide.mine.contract.request.title', $this->to('show'));
        $this->assertStep($this->step($this->owner, 'owner'), false, 'guide.wait.contract.client.request.title', $this->to('show'));
    }

    public function test_the_manager_drafts_the_contract_when_legal_affairs_is_vacant(): void
    {
        $this->vacate(PortalSystem::Legal);
        $this->reach('request');
        $this->assertStep($this->step($this->pm, 'manager'), true, 'guide.mine.contract.request_self.title', $this->to('show'));
        $this->on($this->pm)->post($this->to('request'), ['step' => 'request', 'reason' => 'سبب'])->assertSessionHas('notice', __('contracts.server.notice.started'));

        // مدير نظام آخر يرى من يصوغ فعلًا، والسجل يذكر مدير المشروع بصفته.
        $this->assertStep($this->step($this->admin(), 'manager'), false, 'guide.wait.contract.staff.drafting_self.title', $this->to('show'));
        $this->draftAndSend($this->pm);
        $this->assertSame('pm', $this->project->events()->where('type', 'contract_draft_sent')->sole()->meta['role']);
    }

    public function test_the_admin_prepares_the_contract_when_no_one_else_can(): void
    {
        $this->vacate(PortalSystem::Legal);
        $this->reach('request');
        $this->pm->forceFill(['status' => UserStatus::Suspended])->save();
        $this->assertStep($this->step($this->admin(), 'manager'), true, 'guide.mine.contract.request_self.title', $this->to('show'));
    }

    public function test_the_manager_starts_with_the_owner_when_there_is_none(): void
    {
        $this->owner->forceFill(['status' => UserStatus::Invited])->save();
        $this->assertStep($this->step($this->pm, 'manager'), false, 'guide.wait.activation.title', route('projects.people', $this->project));
        $this->project->members()->update(['stopped_at' => now()]);
        $this->assertStep($this->step($this->pm, 'manager'), true, 'guide.mine.owner.title', route('projects.people', $this->project));
    }

    public function test_the_kickoff_date_comes_after_the_contract(): void
    {
        $this->reach('done');
        $this->assertStep($this->step($this->pm, 'manager'), true, 'guide.mine.kickoff.title', '#manage-title');
        $this->assertStep($this->step($this->owner, 'owner'), false, 'guide.wait.kickoff.title', $this->to('show'));
        $this->on($this->pm)->get(route('projects.show', $this->project))->assertSee('id="manage-title"', false);
    }

    public function test_the_work_steps_follow_the_kickoff_needs_and_gates(): void
    {
        $this->project->update(['status' => 'in_progress', 'kickoff_date' => now()->addWeeks(2)->toDateString()]);
        $this->assertFalse($this->step($this->pm, 'manager')['mine']);
        $this->assertSame('now', NextStep::stages($this->project->fresh())[2]['state']);

        if ($this->project->needs()->exists()) {
            $this->assertSame(route('projects.needs', $this->project), $this->step($this->owner, 'owner')['url']);
        }

        $this->project->needs()->update(['done_at' => now()]);
        $this->project->update(['kickoff_date' => now()->subWeek()->toDateString()]);
        $this->assertFalse($this->step($this->owner, 'owner')['mine']);
        $this->assertTrue($this->step($this->pm, 'manager')['mine']);

        $gate = $this->project->gates()->orderBy('working_day')->first();
        $gate->update(['status' => 'open', 'opened_at' => now(), 'due_on' => now()->addDays(3)]);
        $this->project->update(['status' => 'awaiting_approval']);
        $this->assertSame([true, false], [$this->step($this->owner, 'owner')['mine'], $this->step($this->pm, 'manager')['mine']]);
        $this->on($this->owner)->get(route('projects.show', $this->project))->assertOk()->assertSee($gate->text('name'));
    }

    public function test_a_step_nobody_can_do_is_shown_to_the_manager(): void
    {
        $this->reach('client_review');
        $this->project->members()->update(['stopped_at' => now()]);
        $this->assertStep($this->step($this->pm, 'manager'), true, 'guide.mine.nobody.title', $this->to('show'));
    }

    public function test_a_vacant_ceo_role_goes_to_the_admin(): void
    {
        $this->reach('ceo_sign');
        RoleAssignment::where('user_id', $this->ceo->id)->delete();
        $this->assertStep($this->step($this->admin(), 'manager'), true, 'guide.mine.vacant.title', route('admin.roles'));
        $this->assertStep($this->step($this->pm, 'manager'), false, 'guide.wait.vacant.title', $this->to('show'));
        $this->assertStep($this->step($this->owner, 'owner'), false, 'guide.wait.contract.client.ceo_sign.title', $this->to('show'));
    }

    public function test_a_closed_project_has_no_next_step(): void
    {
        $this->project->update(['status' => 'closed']);
        $this->assertNull($this->step($this->pm, 'manager'));
        $this->on($this->pm)->get(route('projects.show', $this->project))->assertOk()->assertDontSee('next-title', false);
    }

    /** نص ناقص يظهر مفتاحه للمستخدم. */
    #[DataProvider('locales')]
    public function test_every_step_has_its_words(string $locale): void
    {
        foreach (array_diff(Flow::STEPS, ['done']) as $step) {
            foreach (['mine.contract.', 'wait.contract.staff.', 'wait.contract.client.'] as $group) {
                $this->assertTrue(Lang::hasForLocale('guide.'.$group.$step.'.title', $locale), $group.$step);
                $this->assertTrue(Lang::hasForLocale('guide.'.$group.$step.'.about', $locale), $group.$step);
            }
        }
        foreach (['guide.mine.contract.request_self', 'guide.wait.contract.staff.drafting_self'] as $key) {
            $this->assertTrue(Lang::hasForLocale($key.'.title', $locale) && Lang::hasForLocale($key.'.about', $locale), $key);
        }
    }

    /** @return array<string, array{string}> */
    public static function locales(): array
    {
        return ['ar' => ['ar'], 'en' => ['en']];
    }

    /** @return array<string, mixed>|null */
    private function step(mixed $user, string $role): ?array
    {
        return NextStep::of(Project::find($this->project->id), $user, $role);
    }

    /** @param array<string, mixed>|null $step */
    private function assertStep(?array $step, bool $mine, string $title, string $url): void
    {
        $this->assertSame([$mine, __($title), $url], [$step['mine'], $step['title'], $step['url']]);
    }
}
