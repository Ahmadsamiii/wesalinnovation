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
        $this->owner->forceFill(['status' => UserStatus::Active])->save();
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

    private function kickoff(): void
    {
        $this->asManager()->post(route('projects.advance', $this->project));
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
        Mail::assertSent(ProjectNoticeMail::class, fn (ProjectNoticeMail $mail) => $mail->key === 'gate_opened' && $mail->hasTo($this->owner->email));
        Mail::assertSent(ProjectNoticeMail::class, fn (ProjectNoticeMail $mail) => $mail->key === 'gate_changes' && $mail->hasTo($this->manager->email));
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

        $owner = ProjectMember::where('user_id', $this->owner->id)->sole();
        $this->asManager()->post(route('projects.people.stop', [$this->project, $owner->id]));

        $this->assertSame(2, ProjectMember::whereNotNull('stopped_at')->count());
        $this->assertSame(UserStatus::Suspended, $colleague->fresh()->status);
    }

    public function test_the_owner_completes_what_is_needed_with_a_file(): void
    {
        $need = $this->project->needs()->value('id');

        $this->asOwner()->post(route('projects.needs.upload', [$this->project, $need]), ['file' => UploadedFile::fake()->create('logo.png', 5)]);
        $this->post(route('projects.needs.done', [$this->project, $need]));

        $this->assertNotNull($this->project->needs()->value('done_at'));
        $this->assertSame(1, ProjectFile::where('project_need_id', $need)->count());
        Mail::assertSent(ProjectNoticeMail::class, fn (ProjectNoticeMail $mail) => $mail->key === 'need_done' && $mail->hasTo($this->manager->email));
    }
}
