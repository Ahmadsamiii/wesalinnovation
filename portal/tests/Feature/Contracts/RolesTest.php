<?php

namespace Tests\Feature\Contracts;

use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Events\RolesChanged;
use App\Mail\ContractMail;
use App\Mail\ReminderMail;
use App\Models\Contract;
use App\Models\RoleBackup;
use App\Models\User;
use App\Support\Contracts\Tasks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class RolesTest extends ContractTestCase
{
    public function test_one_person_with_two_roles_approves_once_and_the_log_says_so(): void
    {
        $this->grant($this->pm, PortalSystem::Legal, 'lawyer');
        $this->grant($this->pm, PortalSystem::Management, 'ceo');
        $this->reach('drafting');
        $this->draft($this->pm);
        $this->complete();
        $this->on($this->pm)->get($this->to('draft'))->assertViewHas('sendLabel', __('contracts.server.send.client_review'));
        $this->draftAndSend($this->pm);

        $this->assertSame('client_review', $this->contract()->step);
        $approvals = $this->project->events()->whereIn('type', ['contract_pm_approved', 'contract_ceo_approved'])->get();
        $this->assertSame([true, true], $approvals->pluck('meta.self')->all());
        $this->assertSame(['pm', 'ceo'], $approvals->pluck('meta.role')->all());
    }

    public function test_the_button_names_where_the_draft_lands(): void
    {
        $this->grant($this->pm, PortalSystem::Management, 'ceo');
        $this->reach('pm_review');
        $this->on($this->pm)->get($this->to('show'))->assertViewHas('approveLabel', 'اعتماد وإرسال إلى العميل');
        $this->approve($this->pm);
        $this->assertSame('client_review', $this->contract()->step);
    }

    public function test_a_backup_approves_once_for_both_steps_but_never_signs(): void
    {
        $this->vacate(PortalSystem::Management);
        RoleBackup::create(['system' => PortalSystem::Management, 'role' => 'ceo', 'user_id' => $this->pm->id]);
        $this->reach('pm_review');
        $this->on($this->pm)->get($this->to('show'))->assertViewHas('approveLabel', __('contracts.server.approve.client_review'))->assertViewHas('ceoVacant', false);
        $this->approve($this->pm);
        $this->assertSame('client_review', $this->contract()->step);
        $this->assertContains('contract_ceo_approved', $this->logged());

        $this->approve($this->owner);
        $this->sign($this->signer());
        $this->drawn($this->pm)->assertForbidden();
        $this->assertSame('ceo_sign', $this->contract()->step);
    }

    public function test_the_backup_of_the_manager_drafts_and_reviews_in_one_step(): void
    {
        $this->pm->forceFill(['status' => UserStatus::Suspended])->save();
        RoleBackup::create(['system' => PortalSystem::Projects, 'role' => 'project_manager', 'user_id' => $this->lawyer->id]);
        $this->on($this->owner)->post($this->to('details'), $this->details());
        $this->on($this->lawyer)->post($this->to('request'), ['step' => 'request']);
        $this->draftAndSend();
        $this->assertSame('ceo_approval', $this->contract()->step);
    }

    public function test_a_vacant_lawyer_needs_a_reason_and_the_manager_drafts(): void
    {
        $this->vacate(PortalSystem::Legal);
        $this->reach('request');
        $this->on($this->pm)->get($this->to('show'))->assertViewHas('legalVacant', true);
        $this->post($this->to('request'), ['step' => 'request'])->assertSessionHas('error', __('contracts.server.refused.reason'));
        $this->on($this->pm)->post($this->to('request'), ['step' => 'request', 'reason' => 'سبب التجاوز'])->assertSessionHas('notice');
        $this->draftAndSend($this->pm);

        // من صاغ العقد وهو مدير المشروع لا يراجعه مرة ثانية.
        $this->assertSame('ceo_approval', $this->contract()->step);
        $this->assertSame('سبب التجاوز', $this->project->events()->where('type', 'contract_requested')->sole()->meta['reason']);
    }

    public function test_a_vacant_ceo_is_passed_with_a_reason_the_client_never_sees(): void
    {
        $this->vacate(PortalSystem::Management);
        $this->reach('pm_review');
        $this->on($this->pm)->get($this->to('show'))->assertViewHas('ceoVacant', true);
        $this->approve($this->pm)->assertSessionHas('error', __('contracts.server.refused.reason'));
        $this->approve($this->pm, ['reason' => 'المنصب شاغر الآن']);
        $this->assertSame('client_review', $this->contract()->step);
        $this->assertContains('contract_ceo_skipped', $this->logged());

        $this->approve($this->owner);
        $this->on($this->owner)->get($this->to('show'))->assertOk()->assertDontSee('المنصب شاغر الآن')->assertDontSee('تجاوز');
        $this->on($this->pm)->get($this->to('show', ['view' => 'status']))->assertSee('المنصب شاغر الآن');
    }

    public function test_signing_stops_when_no_one_holds_the_ceo_role(): void
    {
        $this->reach('client_sign');
        $this->vacate(PortalSystem::Management);
        $admin = $this->admin();
        // البديل يعتمد المسودة، ولا يوقّع العقد.
        RoleBackup::create(['system' => PortalSystem::Management, 'role' => 'ceo', 'user_id' => $this->lawyer->id]);
        $this->sign($this->signer());
        $this->assertSame('vacant '.$admin->email, Mail::sent(ContractMail::class)->map(fn (ContractMail $mail): string => $mail->key.' '.$mail->recipient->email)->last());

        foreach ([$admin, $this->lawyer, $this->pm] as $user) {
            $this->drawn($user)->assertForbidden();
            $this->get($this->to('show'))->assertOk()->assertSee(__('contracts.server.next.blocked'));
        }

        $this->assertSame('ceo_sign', $this->contract()->step);
    }

    public function test_an_invited_ceo_is_waited_for_and_opens_the_draft_after_activation(): void
    {
        $this->invited($this->ceo);
        $this->reach('pm_review');
        $this->on($this->pm)->get($this->to('show'))->assertViewHas('ceoVacant', false);
        $this->approve($this->pm)->assertSessionMissing('error');
        $this->assertSame('ceo_approval', $this->contract()->step);

        // الرسالة تحمل رابط التفعيل، فلا تُنسخ إلى أحد.
        $mail = Mail::sent(ContractMail::class)->last();
        $this->assertSame([$this->ceo->email, false], [$mail->recipient->email, $mail->copied()]);
        $this->assertStringContainsString('/activate/', (string) $mail->activation);
        $this->on($this->pm)->get($this->to('show', ['view' => 'status']))->assertSee($this->ceo->displayName());

        $this->ceo->forceFill(['status' => UserStatus::Active])->save();
        $this->on($this->ceo)->get('/')->assertOk()->assertSee($this->project->displayName());
        $this->approve($this->ceo);
        $this->assertSame('client_review', $this->contract()->step);
    }

    public function test_the_admin_acts_in_every_company_step_but_never_signs(): void
    {
        $admin = $this->admin();
        $this->reach('request');
        $this->on($admin)->post($this->to('request'), ['step' => 'request'])->assertSessionMissing('error');
        $this->draftAndSend($admin);
        $this->assertSame('pm_review', $this->contract()->step);
        $this->approve($admin);
        $this->approve($admin);
        $this->assertSame('client_review', $this->contract()->step);
        $roles = $this->project->events()->whereIn('type', ['contract_requested', 'contract_draft_sent', 'contract_pm_approved', 'contract_ceo_approved'])->get()->pluck('meta.role');
        $this->assertSame(['admin', 'admin', 'admin', 'admin'], $roles->all());

        $this->approve($admin)->assertForbidden();
        $this->note($admin)->assertForbidden();
        $this->reach('client_sign');
        $this->drawn($admin)->assertForbidden();
        $this->reach('ceo_sign');
        $this->drawn($admin)->assertForbidden();
        $this->assertSame('ceo_sign', $this->contract()->step);
    }

    public function test_a_step_belongs_to_its_role_alone(): void
    {
        $this->reach('pm_review');
        $this->approve($this->lawyer)->assertForbidden();
        $this->approve($this->ceo)->assertForbidden();
        $this->approve($this->owner)->assertForbidden();
        $this->on($this->owner)->post($this->to('request'))->assertForbidden();
        $this->post($this->to('create'))->assertForbidden();
        $this->post($this->to('draft.send'))->assertForbidden();
        $this->on($this->pm)->post($this->to('details'), $this->details())->assertForbidden();
        $this->assertSame('pm_review', $this->contract()->step);
    }

    public function test_the_lists_are_for_the_contract_staff_only(): void
    {
        $this->reach('drafting');

        foreach ([$this->lawyer, $this->ceo, $this->admin()] as $user) {
            $this->on($user)->get(route('contracts.index'))->assertOk()->assertSee('منصة تجريبية');
            $this->get(route('contracts.templates'))->assertOk();
        }

        foreach ([$this->pm, $this->owner, $this->staff('other@wesalinnovation.sa')] as $user) {
            $this->on($user)->get(route('contracts.index'))->assertNotFound();
            $this->get(route('contracts.templates'))->assertNotFound();
            $this->get(route('contracts.templates.edit', 'platform-ar'))->assertNotFound();
        }
    }

    public function test_the_tasks_are_what_waits_for_this_person(): void
    {
        $this->reach('drafting');
        $this->assertSame([$this->contract()->id], Tasks::for($this->lawyer)->pluck('contract_id')->all());
        $this->assertSame([[], [], []], [Tasks::for($this->pm)->all(), Tasks::for($this->owner)->all(), Tasks::for($this->admin())->all()]);
        $this->on($this->lawyer)->get(route('home'))->assertOk()->assertSee(__('contracts.server.task.drafting'));
    }

    public function test_a_new_holder_and_a_backup_hear_about_open_steps(): void
    {
        $this->reach('drafting');
        $new = $this->staff('new@wesalinnovation.sa', PortalSystem::Legal, 'lawyer');
        RolesChanged::dispatch($new, [['legal', 'lawyer']], []);
        $this->get(route('home'));
        $this->assertSame([$new->email], $this->assigned());

        $this->vacate(PortalSystem::Legal);
        RoleBackup::create(['system' => PortalSystem::Legal, 'role' => 'lawyer', 'user_id' => $this->ceo->id]);
        RolesChanged::dispatch($new, [], [['legal', 'lawyer']]);
        $this->get(route('home'));
        $this->assertSame([$new->email, $this->ceo->email], $this->assigned());
        $this->on($this->ceo)->get($this->to('template'))->assertOk();
    }

    public function test_a_new_ceo_who_has_not_activated_gets_the_link_with_the_waiting_contract(): void
    {
        $this->reach('ceo_approval');
        $this->vacate(PortalSystem::Management);
        $new = $this->staff('new@wesalinnovation.sa', PortalSystem::Management, 'ceo');
        $this->invited($new);
        RolesChanged::dispatch($new, [['management', 'ceo']], []);
        $this->get(route('home'));

        $mail = Mail::sent(ReminderMail::class)->last();
        $this->assertSame($new->email, $mail->recipient->email);
        $this->assertSame(1, preg_match('~https?://[^"]+/activate/[^"]+~', $mail->render(), $link));
        $this->post(route('logout'));
        $this->get(html_entity_decode($link[0]))->assertOk()->assertSee($new->displayName());
    }

    public function test_a_woman_in_the_ceo_role_is_named_so_on_every_page(): void
    {
        $this->ceo->forceFill(['gender' => 'female'])->save();
        $this->reach('ceo_sign');

        foreach ([route('home'), $this->to('show'), $this->to('show', ['view' => 'status']), route('projects.show', $this->project)] as $page) {
            $this->on($this->pm)->get($page)->assertOk()->assertDontSee('المدير التنفيذي');
        }

        $this->get($this->to('show', ['view' => 'status']))->assertSee('توقيع المديرة التنفيذية');
        $this->on($this->ceo)->get(route('home'))->assertOk()->assertDontSee('المدير التنفيذي');
        $this->on($this->owner)->get($this->to('show'))->assertOk()->assertDontSee('المدير التنفيذي');
    }

    public function test_the_button_and_the_log_follow_the_person_in_the_role(): void
    {
        $this->ceo->forceFill(['gender' => 'female'])->save();
        $this->reach('pm_review');
        $this->on($this->pm)->get($this->to('show'))->assertSee('اعتماد وإرسال إلى المديرة التنفيذية');
        $this->reach('client_review');

        // السجل باسم من نفّذ، ولو انتقل الدور بعده إلى رجل.
        $this->vacate(PortalSystem::Management);
        $this->staff('new@wesalinnovation.sa', PortalSystem::Management, 'ceo')->forceFill(['gender' => 'male'])->save();
        $this->on($this->pm)->get($this->to('show', ['view' => 'status']))
            ->assertSee('تم اعتماد المسودة من المديرة التنفيذية')->assertSee('توقيع المدير التنفيذي');
    }

    public function test_only_the_admin_records_a_contract_signed_outside(): void
    {
        $address = route('projects.advance', $this->project);
        $this->on($this->pm)->post($address, ['from' => 'awaiting_contract'])->assertForbidden();
        $this->on($this->admin())->post($address, ['from' => 'awaiting_contract'])->assertRedirect();
        $this->assertSame(['contract_signed', 'done'], [$this->project->fresh()->status, $this->contract()->step]);
        $this->on($this->owner)->get($this->to('show'))->assertOk()->assertViewHas('download', false);
        $this->get($this->to('read'))->assertNotFound();
        $this->get($this->to('show'))->assertViewHas('outside', true);
        $this->assertSame(0, Contract::whereNotNull('number')->count());
    }

    public function test_a_draft_is_not_shown_as_the_contract_signed_outside(): void
    {
        $this->reach('client_sign');
        $this->on($this->owner)->get($this->to('read'))->assertOk();
        $this->on($this->admin())->post(route('projects.advance', $this->project), ['from' => 'awaiting_contract']);

        foreach ([$this->owner, $this->pm] as $user) {
            $this->on($user)->get($this->to('read'))->assertNotFound();
            $this->get($this->to('pdf'))->assertNotFound();
            $this->get($this->to('show'))->assertOk()->assertViewHas('outside', true)->assertViewHas('download', false);
        }
    }

    public function test_the_task_list_asks_the_same_questions_for_any_number_of_contracts(): void
    {
        $count = function (User $user): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Tasks::for($user);

            return count(DB::getQueryLog());
        };
        $admin = $this->admin();
        $people = [$this->pm, $this->lawyer, $admin];
        $this->reach('drafting');
        $this->project = $this->newProject('TESTOFF1');
        $this->reach('client_review');
        $before = array_map($count, $people);

        foreach (['TESTOFF2', 'TESTOFF3', 'TESTOFF4'] as $at => $code) {
            $this->project = $this->newProject($code);
            $this->reach(['request', 'drafting', 'client_review'][$at]);
        }

        $this->assertSame($before, array_map($count, $people));
    }

    public function test_a_stopped_person_loses_the_contract(): void
    {
        $this->reach('client_review');
        $this->project->members()->update(['stopped_at' => now()]);
        $this->on($this->owner)->get($this->to('show'))->assertNotFound();
        $this->approve($this->owner)->assertNotFound();
    }

    /**
     * @return list<string>
     */
    private function assigned(): array
    {
        return Mail::sent(ReminderMail::class)->map(fn (ReminderMail $mail): string => $mail->recipient->email)->values()->all();
    }
}
