<?php

namespace Tests\Feature\Intake;

use App\Enums\UserStatus;
use App\Mail\InvitationMail;
use App\Mail\ProjectNoticeMail;
use App\Models\Holiday;
use App\Models\Project;
use App\Models\ProjectEvent;
use App\Models\ProjectFile;
use App\Models\ProjectGate;
use App\Models\ProjectMember;
use App\Models\ProjectTask;
use App\Models\User;
use App\Support\Projects\WorkingDays;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class ProjectWorkTest extends IntakeTestCase
{
    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        // الأحد، فتُحسب المهل بلا التباس.
        $this->travelTo(Carbon::parse('2027-01-03 10:00', 'Asia/Riyadh'));
        Storage::fake('local');
        Mail::fake();
        $gate = fn (string $code, int $day, ?int $phase): array => ['code' => $code, 'name' => 'نقطة '.$code, 'name_en' => 'Point '.$code, 'day' => $day, 'phase' => $phase, 'criteria' => 'معيار', 'criteria_en' => 'Criteria'];
        $this->offer([
            'gates' => [$gate('G1', 1, null), $gate('G2', 5, 1)],
            'payments' => [['amount_sar' => 300, 'condition' => 'بعد G2', 'condition_en' => 'After G2', 'gate' => 'G2']],
        ]);
        $this->deliver($this->payload())->assertCreated();
        $this->project = Project::sole();
        $this->owner = User::where('email', 'owner@example.org')->sole();
        $this->owner->forceFill(['status' => UserStatus::Active, 'password' => 'a-test-password'])->save();
    }

    private function asManager(): static
    {
        return $this->signedIn($this->manager);
    }

    private function asOwner(): static
    {
        return $this->signedIn($this->owner);
    }

    private function gate(string $code): ProjectGate
    {
        return $this->project->gates()->where('code', $code)->sole();
    }

    private function open(string $code): void
    {
        $this->asManager()->post(route('projects.gates.open', [$this->project, $this->gate($code)->id]))->assertRedirect();
    }

    private function decide(string $code, string $decision, ?string $note = null): void
    {
        $this->asOwner()->post(route('projects.gates.decide', [$this->project, $this->gate($code)->id]), ['decision' => $decision, 'note' => $note]);
    }

    private function upload(string $name = 'design.pdf'): void
    {
        $item = $this->project->deliverables()->orderBy('id')->first();
        $this->asManager()->post(route('projects.deliverables.upload', [$this->project, $item->id]), ['file' => UploadedFile::fake()->create($name, 10)]);
    }

    /** توقيع العقد نفسه في اختبارات العقود. هنا ما بعده. */
    private function contractSigned(): void
    {
        $this->project->update(['status' => 'contract_signed']);
    }

    private function kickoff(): void
    {
        $this->contractSigned();
        $this->asManager()->post(route('projects.kickoff', $this->project), ['date' => '2027-01-03']);
    }

    private function startG2(): void
    {
        $this->kickoff();
        $this->open('G1');
        $this->decide('G1', 'approved');
        $this->upload();
        $this->open('G2');
    }

    public function test_the_owner_approves_or_asks_for_changes_and_both_are_recorded_by_name(): void
    {
        $this->startG2();
        $this->assertSame(['open', 'awaiting_approval'], [$this->gate('G2')->status, $this->project->fresh()->status]);

        $this->decide('G2', 'changes');
        $this->assertSame('open', $this->gate('G2')->status, 'a change request needs a note');
        $this->decide('G2', 'changes', 'عدّلوا الشاشة الأولى');
        $this->assertSame('changes', $this->gate('G2')->status);
        $this->open('G2');
        $this->assertSame('changes', $this->gate('G2')->status, 'no new version yet');

        $this->travel(1)->minutes();
        $this->upload('design-v2.pdf');
        $this->open('G2');
        $this->decide('G2', 'approved');

        $this->assertSame('approved', $this->gate('G2')->status);
        $this->assertSame([1, 2], ProjectFile::orderBy('id')->pluck('version')->all());
        $this->assertSame('due', $this->project->payments()->value('status'));
        $this->assertSame('delivered', $this->project->fresh()->status);
        $this->assertSame([$this->owner->id], ProjectEvent::where('type', 'gate_changes')->pluck('user_id')->all());
        $this->asOwner()->get(route('projects.approvals', $this->project))->assertOk()->assertSee('عدّلوا الشاشة الأولى')->assertSee($this->owner->name);
        Mail::assertSent(ProjectNoticeMail::class, fn (ProjectNoticeMail $mail) => $mail->key === 'gate_opened' && $mail->hasTo($this->owner->inbox()));
        Mail::assertSent(ProjectNoticeMail::class, fn (ProjectNoticeMail $mail) => $mail->key === 'gate_changes' && $mail->hasTo($this->manager->inbox()));
    }

    public function test_only_the_owner_decides_and_only_the_manager_opens(): void
    {
        $this->kickoff();
        $this->asOwner()->post(route('projects.gates.open', [$this->project, $this->gate('G1')->id]))->assertForbidden();
        $this->open('G1');

        $this->asManager()->post(route('projects.gates.decide', [$this->project, $this->gate('G1')->id]), ['decision' => 'approved'])->assertForbidden();
        $this->decide('G1', 'approved');
        $this->asOwner()->post(route('projects.gates.decide', [$this->project, $this->gate('G1')->id]), ['decision' => 'changes', 'note' => 'x'])
            ->assertSessionHas('error', __('projects.approvals.already'));

        $this->assertSame('approved', $this->gate('G1')->status);
    }

    public function test_a_point_waits_for_the_one_before_it_and_for_its_deliverables(): void
    {
        $this->open('G1');
        $this->assertSame('pending', $this->gate('G1')->status, 'no kickoff yet');
        $this->kickoff();
        $this->open('G2');
        $this->assertSame('pending', $this->gate('G2')->status);

        $this->open('G1');
        $this->decide('G1', 'approved');
        $this->open('G2');

        $this->assertSame('pending', $this->gate('G2')->status, 'no file for the phase yet');
    }

    public function test_a_later_phase_cannot_start_before_the_earlier_one_is_approved(): void
    {
        $task = ProjectTask::where('code', 'T03')->sole();
        $address = route('projects.tasks.update', [$this->project, $task->id]);

        $this->asManager()->post($address, ['status' => 'doing'])->assertSessionHas('error');
        $this->assertSame('todo', $task->fresh()->status);

        $this->startG2();
        $this->decide('G2', 'approved');
        $this->asManager()->post($address, ['status' => 'doing']);
        $this->assertSame('doing', $task->fresh()->status);
    }

    public function test_silence_approves_after_three_working_days_skipping_weekends_and_holidays(): void
    {
        $this->travelTo(Carbon::parse('2027-01-07 10:00', 'Asia/Riyadh'));
        Holiday::create(['date' => '2027-01-11', 'name' => 'x']);
        $this->kickoff();
        $this->open('G1');
        $this->assertSame('2027-01-13', $this->gate('G1')->due_on->toDateString());

        foreach (['2027-01-10', '2027-01-12', '2027-01-12', '2027-01-13'] as $day) {
            $this->travelTo(Carbon::parse($day.' 09:00', 'Asia/Riyadh'));
            $this->artisan('portal:gates')->assertSuccessful();
        }

        $this->assertSame('open', $this->gate('G1')->status, 'the last day is still the owner’s');
        $this->assertCount(1, Mail::sent(ProjectNoticeMail::class, fn (ProjectNoticeMail $mail) => $mail->key === 'gate_reminder'));

        $this->travelTo(Carbon::parse('2027-01-14 00:30', 'Asia/Riyadh'));
        $this->artisan('portal:gates');

        $this->assertSame('approved', $this->gate('G1')->status);
        $this->assertSame([null], ProjectEvent::where('type', 'gate_implicit')->pluck('user_id')->all());
    }

    public function test_the_countdown_counts_the_working_days_after_today(): void
    {
        $this->kickoff();
        $this->open('G1');
        $page = route('projects.approvals', $this->project);

        $this->asOwner()->get($page)->assertSee(trans_choice('projects.window.left', 3, ['days' => 3]));
        $this->travelTo(Carbon::parse('2027-01-06 09:00', 'Asia/Riyadh'));
        $this->asOwner()->get($page)->assertSee(__('projects.window.last'));
        $this->asManager()->post(route('projects.kickoff', $this->project), ['date' => '2027-01-07'])->assertConflict();
    }

    public function test_working_days_skip_friday_saturday_and_holidays(): void
    {
        Holiday::create(['date' => '2027-01-05', 'name' => 'x']);

        $this->assertSame(4, WorkingDays::count(Carbon::parse('2027-01-03'), Carbon::parse('2027-01-09')));
        $this->assertSame('2027-01-10', WorkingDays::add(Carbon::parse('2027-01-06'), 2)->toDateString());
    }

    public function test_internal_comments_never_reach_the_client(): void
    {
        $item = $this->project->deliverables()->orderBy('id')->first();
        $store = route('projects.comments.store', $this->project);
        $this->asManager()->post($store, ['deliverable' => $item->id, 'body' => 'ملاحظة داخلية للفريق']);
        $this->asManager()->post($store, ['deliverable' => $item->id, 'body' => 'رد ظاهر للجهة', 'visible' => '1']);
        $task = ProjectTask::where('code', 'T01')->sole();
        $this->asManager()->post($store, ['task' => $task->id, 'body' => 'سر المهمة']);

        $this->asOwner()->get(route('projects.deliverables', $this->project))->assertSee('رد ظاهر للجهة')->assertDontSee('ملاحظة داخلية للفريق');
        $this->get(route('projects.roadmap', $this->project))->assertDontSee('سر المهمة');
        $this->asManager()->get(route('projects.deliverables', $this->project))->assertSee('ملاحظة داخلية للفريق');
    }

    public function test_files_stay_inside_their_project_and_scripts_are_refused(): void
    {
        $this->upload('run.php');
        $this->assertSame(0, ProjectFile::count());
        $this->upload();
        $file = ProjectFile::sole();
        $this->offer(code: 'OTHEROFR');
        $this->deliver($this->payload(['ref' => 'AP-TEST0009', 'offer' => 'OTHEROFR', 'approver' => ['email' => 'else@example.org']]))->assertCreated();
        $theirs = Project::latest('id')->first();
        $other = User::where('email', 'else@example.org')->sole();
        $other->forceFill(['status' => UserStatus::Active])->save();

        $this->asOwner()->get(route('projects.download', [$this->project, $file->id]))->assertOk()->assertDownload('design.pdf');
        $this->signedIn($other)->get(route('projects.download', [$this->project, $file->id]))->assertNotFound();
        $this->get(route('projects.download', [$theirs, $file->id]))->assertNotFound();
    }

    public function test_an_invited_colleague_only_reads_and_leaves_with_the_one_who_invited_them(): void
    {
        $this->kickoff();
        $this->open('G1');
        $this->asOwner()->post(route('projects.people.invite', $this->project), ['name' => 'زميل', 'email' => 'colleague@example.org']);
        $colleague = User::where('email', 'colleague@example.org')->sole();
        $colleague->forceFill(['status' => UserStatus::Active])->save();
        Mail::assertSent(InvitationMail::class, 1);

        $this->signedIn($colleague)->get(route('projects.approvals', $this->project))->assertOk()->assertDontSee(__('projects.approvals.approve').'</button>', false);
        $this->get(route('projects.people', $this->project))->assertForbidden();
        $this->post(route('projects.gates.decide', [$this->project, $this->gate('G1')->id]), ['decision' => 'approved'])->assertForbidden();
        $this->post(route('projects.people.invite', $this->project), ['name' => 'x', 'email' => 'y@example.org'])->assertForbidden();
        $this->post(route('projects.needs.done', [$this->project, $this->project->needs()->value('id')]))->assertForbidden();
        $this->post(route('projects.comments.store', $this->project), ['task' => ProjectTask::value('id'), 'body' => 'x'])->assertForbidden();

        $owner = ProjectMember::where('user_id', $this->owner->id)->sole();
        $this->asManager()->post(route('projects.people.stop', [$this->project, $owner->id]));

        $this->assertSame(2, ProjectMember::whereNotNull('stopped_at')->count());
        $this->assertSame(UserStatus::Suspended, $colleague->fresh()->status);
    }

    public function test_silence_never_approves_without_an_owner_who_can_reply(): void
    {
        $this->owner->forceFill(['status' => UserStatus::Invited])->save();
        $this->kickoff();
        $this->open('G1');
        $this->assertSame('pending', $this->gate('G1')->status, 'the owner has not activated');

        $this->owner->forceFill(['status' => UserStatus::Active])->save();
        $this->open('G1');
        $owner = ProjectMember::where('user_id', $this->owner->id)->sole();
        $this->asManager()->post(route('projects.people.stop', [$this->project, $owner->id]));
        $this->travel(30)->days();
        $this->artisan('portal:gates');
        $this->assertSame('open', $this->gate('G1')->status);

        // بعد إعادته تبدأ المهلة كاملة من جديد.
        $this->asManager()->post(route('projects.people.restore', [$this->project, $owner->id]));
        $this->assertSame(UserStatus::Active, $this->owner->fresh()->status);
        $this->artisan('portal:gates');
        $this->assertSame('open', $this->gate('G1')->status);
        $this->travel(10)->days();
        $this->artisan('portal:gates');
        $this->assertSame('approved', $this->gate('G1')->status);
    }

    public function test_a_new_owner_is_told_before_silence_counts_against_them(): void
    {
        $this->kickoff();
        $this->open('G1');
        $this->asManager()->post(route('projects.people.owner', $this->project), ['name' => 'ممثل', 'email' => 'rep@example.org']);
        User::where('email', 'rep@example.org')->sole()->forceFill(['status' => UserStatus::Active])->save();
        $owner = ProjectMember::where('user_id', $this->owner->id)->sole();
        $this->asManager()->post(route('projects.people.stop', [$this->project, $owner->id]));

        $this->travel(30)->days();
        $this->artisan('portal:gates');
        $this->assertSame('open', $this->gate('G1')->status, 'the new owner had no notice');
        Mail::assertSent(ProjectNoticeMail::class, fn (ProjectNoticeMail $mail) => $mail->key === 'gate_opened' && $mail->hasTo('rep@example.org'));

        $this->travel(10)->days();
        $this->artisan('portal:gates');
        $this->assertSame('approved', $this->gate('G1')->status);
    }

    public function test_an_owner_cannot_add_company_staff_as_readers(): void
    {
        $this->asOwner()->post(route('projects.people.invite', $this->project), ['name' => 'موظف', 'email' => $this->manager->email]);

        $this->assertSame(0, ProjectMember::where('invited_by', $this->owner->id)->count());
    }

    public function test_the_reply_window_starts_only_when_the_notice_arrives(): void
    {
        $this->kickoff();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        Mail::swap(new MailManager($this->app));
        $this->open('G1');
        $this->travel(30)->days();
        $this->artisan('portal:gates');
        $this->assertSame(['open', null], [$this->gate('G1')->status, $this->gate('G1')->notified_at]);

        Mail::fake();
        $this->artisan('portal:gates');
        $this->assertNotNull($this->gate('G1')->notified_at);
        $this->assertSame(WorkingDays::add(WorkingDays::today(), 3)->toDateString(), $this->gate('G1')->due_on->toDateString());
    }

    public function test_no_point_opens_before_kickoff_and_kickoff_is_a_working_day(): void
    {
        $this->contractSigned();
        $address = route('projects.kickoff', $this->project);
        $this->asManager()->post($address, ['date' => '2027-01-08'])->assertSessionHasErrors('date');
        $this->assertNull($this->project->fresh()->kickoff_date);

        $this->asManager()->post($address, ['date' => '2027-01-24']);
        $this->open('G1');
        $this->assertSame('pending', $this->gate('G1')->status);
    }

    public function test_a_second_submit_does_not_move_the_project_twice(): void
    {
        $this->project->update(['status' => 'delivered']);
        $this->asManager()->post(route('projects.advance', $this->project), ['from' => 'delivered']);
        $this->post(route('projects.advance', $this->project), ['from' => 'delivered'])->assertSessionHas('error');

        $this->assertSame('support', $this->project->fresh()->status);
    }

    public function test_the_point_before_is_required_even_when_the_files_are_ready(): void
    {
        $this->kickoff();
        $this->upload();
        $this->open('G2');

        $this->assertSame('pending', $this->gate('G2')->status);
    }

    public function test_the_manager_work_is_closed_to_the_owner(): void
    {
        $this->kickoff();
        $item = $this->project->deliverables()->orderBy('id')->value('id');
        $this->asOwner()->post(route('projects.advance', $this->project), ['from' => 'delivered'])->assertForbidden();
        $this->post(route('projects.kickoff', $this->project), ['date' => '2027-01-04'])->assertForbidden();
        $this->post(route('projects.tasks.update', [$this->project, ProjectTask::where('code', 'T01')->value('id')]), ['status' => 'done'])->assertForbidden();
        $this->post(route('projects.payments.paid', [$this->project, $this->project->payments()->value('id')]))->assertForbidden();
        $this->post(route('projects.deliverables.upload', [$this->project, $item]), ['file' => UploadedFile::fake()->create('a.pdf', 1)])->assertForbidden();
        $this->post(route('projects.people.owner', $this->project), ['name' => 'x', 'email' => 'x@example.org'])->assertForbidden();
        $this->assertSame(0, ProjectFile::count());
    }

    public function test_delivery_payment_support_and_closing_follow_in_order(): void
    {
        $this->startG2();
        $this->decide('G2', 'approved');
        $payment = $this->project->payments()->value('id');
        $this->asManager()->post(route('projects.payments.paid', [$this->project, $payment]));
        $this->post(route('projects.advance', $this->project), ['from' => 'delivered']);
        $this->post(route('projects.advance', $this->project), ['from' => 'support']);

        $this->assertSame(['paid', 'closed'], [$this->project->payments()->value('status'), $this->project->fresh()->status]);
    }

    public function test_an_owner_who_invites_again_gets_the_colleague_back_and_never_learns_names(): void
    {
        User::factory()->create(['email' => 'known@example.org', 'name' => 'اسم مسجل']);
        $invite = fn (string $email) => $this->asOwner()->post(route('projects.people.invite', $this->project), ['name' => 'زميلي', 'email' => $email]);
        $invite('known@example.org');
        $this->get(route('projects.people', $this->project))->assertSee('زميلي')->assertDontSee('اسم مسجل');

        $member = ProjectMember::where('invited_by', $this->owner->id)->sole();
        $this->asOwner()->post(route('projects.people.stop', [$this->project, $member->id]));
        $invite('known@example.org');
        $this->assertNull($member->fresh()->stopped_at);

        foreach (range(1, 9) as $n) {
            $invite('p'.$n.'@example.org');
        }
        $invite('p10@example.org')->assertSessionHas('error');
        $this->assertSame(0, User::where('email', 'p10@example.org')->count());
    }

    public function test_the_manager_adds_an_owner_but_never_a_company_address(): void
    {
        $address = route('projects.people.owner', $this->project);
        $this->asManager()->post($address, ['name' => 'ممثل', 'email' => 'rep@example.org']);
        $this->post($address, ['name' => 'موظف', 'email' => $this->manager->email])->assertSessionHas('error');

        $this->assertSame(2, ProjectMember::where('role', 'owner')->count());
        Mail::assertSent(InvitationMail::class, fn (InvitationMail $mail) => $mail->hasTo('rep@example.org'));
    }

    public function test_project_notices_render_in_both_languages(): void
    {
        $items = [$this->gate('G1'), $this->project->phases()->first(), ProjectTask::first(), null];
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach (['deliverable', 'gate_opened', 'gate_reminder', 'gate_last', 'gate_approved', 'gate_changes', 'gate_implicit', 'phase_started', 'invoice', 'need_done', 'comment', 'added'] as $key) {
                $html = (new ProjectNoticeMail($this->project, $key, $items[0]))->render();
                $this->assertStringNotContainsString('projects.notify', $html);
            }
        }
        $this->assertStringContainsString('roadmap', (new ProjectNoticeMail($this->project, 'comment', $items[2]))->render());
    }

    public function test_a_template_with_a_broken_link_is_refused(): void
    {
        $this->offer(['payments' => [['amount_sar' => 300, 'condition' => 'x', 'gate' => 'G9']]], 'BADLINKS');
        $this->deliver($this->payload(['ref' => 'AP-TEST0008', 'offer' => 'BADLINKS']))
            ->assertStatus(422)->assertJsonPath('error', 'offer_template:payments.0.gate');
    }

    public function test_the_owner_completes_what_is_needed_with_a_file(): void
    {
        $need = $this->project->needs()->value('id');

        $this->asOwner()->post(route('projects.needs.upload', [$this->project, $need]), ['file' => UploadedFile::fake()->create('logo.png', 5)]);
        $this->post(route('projects.needs.done', [$this->project, $need]));

        $this->assertNotNull($this->project->needs()->value('done_at'));
        $this->assertSame(1, ProjectFile::where('project_need_id', $need)->count());
        Mail::assertSent(ProjectNoticeMail::class, fn (ProjectNoticeMail $mail) => $mail->key === 'need_done' && $mail->hasTo($this->manager->inbox()));
    }
}
