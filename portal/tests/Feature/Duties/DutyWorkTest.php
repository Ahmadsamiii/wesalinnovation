<?php

namespace Tests\Feature\Duties;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\DutyProof;
use App\Support\Duties\DutyWork;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** خطوات الموعد وإثباته وإنجازه، وتسجيل الأحداث ومراجعة المستمر. */
class DutyWorkTest extends DutiesTestCase
{
    public function test_progress_and_the_note_are_saved_and_unknown_steps_are_dropped(): void
    {
        $this->companyFacts();
        $duty = $this->duty('zakat');

        $this->signedIn($this->people()['accountant'])->post(route('duties.save', $duty->id), ['steps' => ['0', '2', '9'], 'note' => '  تجهيز الإقرار  '])
            ->assertRedirect(route('duties.show', $duty->id));

        $this->assertSame([0, 2], $duty->fresh()->steps_done);
        $this->assertSame('تجهيز الإقرار', $duty->fresh()->note);
    }

    public function test_completion_needs_a_proof_and_is_recorded_with_who_and_when(): void
    {
        $this->companyFacts();
        $accountant = $this->people()['accountant'];
        $duty = $this->duty('zakat');
        $this->signedIn($accountant);

        $this->post(route('duties.done', $duty->id))->assertRedirect()->assertSessionHas('error', __('duties.show.finish_need'));
        $this->assertFalse($duty->fresh()->isDone());

        $file = UploadedFile::fake()->create('receipt.pdf', 120, 'application/pdf');
        $this->post(route('duties.proof', $duty->id), ['file' => $file])->assertRedirect();
        $proof = DutyProof::sole();
        Storage::disk('local')->assertExists($proof->path);
        $this->assertStringNotContainsString('.pdf', $proof->path);
        $this->assertSame('receipt.pdf', $proof->original_name);

        $this->post(route('duties.done', $duty->id))->assertRedirect()->assertSessionHas('notice');
        $done = $duty->fresh();
        $this->assertTrue($done->isDone());
        $this->assertSame($accountant->id, $done->done_by);
        $this->assertSame('2027-01-03 07:00:00', $done->done_at->toDateTimeString());
        $this->assertSame(['duty' => $duty->id, 'rule' => 'zakat'], AuditLog::where('action', AuditAction::DutyDone)->sole()->meta);
    }

    public function test_a_done_duty_is_closed_until_it_is_reopened(): void
    {
        $this->companyFacts();
        $accountant = $this->people()['accountant'];
        $duty = $this->duty('zakat');
        $this->signedIn($accountant)->post(route('duties.proof', $duty->id), ['file' => UploadedFile::fake()->create('r.pdf', 10)]);
        $this->post(route('duties.done', $duty->id));

        $this->post(route('duties.save', $duty->id), ['note' => 'تعديل'])->assertStatus(409);
        $this->post(route('duties.proof', $duty->id), ['file' => UploadedFile::fake()->create('s.pdf', 10)])->assertStatus(409);
        $this->assertSame(1, DutyProof::count());

        $this->post(route('duties.reopen', $duty->id))->assertRedirect();
        $this->assertFalse($duty->fresh()->isDone());
        $this->assertNull($duty->fresh()->done_by);
        $this->assertSame(1, AuditLog::where('action', AuditAction::DutyReopened)->count());
    }

    public function test_only_the_accepted_file_types_and_sizes_are_stored(): void
    {
        $this->companyFacts();
        $duty = $this->duty('zakat');
        $this->signedIn($this->people()['accountant']);

        foreach (['x.php', 'x.exe', 'x.html', 'x.svg'] as $name) {
            $this->post(route('duties.proof', $duty->id), ['file' => UploadedFile::fake()->create($name, 5)])->assertSessionHasErrors('file');
        }

        $this->post(route('duties.proof', $duty->id), ['file' => UploadedFile::fake()->create('big.pdf', 25000, 'application/pdf')])->assertSessionHasErrors('file');
        $this->post(route('duties.proof', $duty->id), [])->assertSessionHasErrors('file');
        $this->assertSame(0, DutyProof::count());
    }

    public function test_the_number_of_proofs_is_limited(): void
    {
        $this->companyFacts();
        $duty = $this->duty('zakat');
        $this->signedIn($this->people()['accountant']);

        foreach (range(1, (int) config('duties.max_proofs') + 1) as $number) {
            $this->post(route('duties.proof', $duty->id), ['file' => UploadedFile::fake()->create($number.'.pdf', 5)]);
        }

        $this->assertSame((int) config('duties.max_proofs'), DutyProof::count());
    }

    public function test_a_proof_is_downloaded_by_those_with_a_role_only(): void
    {
        $this->companyFacts();
        $people = $this->people();
        $duty = $this->duty('zakat');
        $this->signedIn($people['accountant'])->post(route('duties.proof', $duty->id), ['file' => UploadedFile::fake()->createWithContent('r.pdf', '%PDF-1.4 sample')]);
        $link = route('duties.download', [$duty->id, DutyProof::sole()->id]);

        $this->get($link)->assertOk()->assertDownload('r.pdf');
        $this->signedIn($this->admin)->get($link)->assertOk();
        $this->signedIn($people['hr'])->get($link)->assertNotFound();
        $this->signedIn($this->client())->get($link)->assertNotFound();
        $this->get(route('duties.download', [$this->duty('insurance')->id, DutyProof::sole()->id]))->assertNotFound();
    }

    public function test_an_event_is_recorded_with_its_due_date_and_cannot_be_in_the_future(): void
    {
        $this->companyFacts();
        $legal = $this->people()['legal'];
        $rule = $this->rule('registry_change');
        $this->signedIn($legal);

        $this->post(route('duties.event', $rule->id), ['day' => '2027-01-20'])->assertSessionHasErrors('day');
        $this->post(route('duties.event', $rule->id), ['day' => 'غد'])->assertSessionHasErrors('day');
        $this->assertSame(0, $rule->occurrences()->count());

        $this->post(route('duties.event', $rule->id), ['day' => '2027-01-01'])->assertRedirect();
        $event = $rule->occurrences()->sole();
        $this->assertSame('2027-01-01', $event->event_on->toDateString());
        $this->assertSame('2027-01-16', $event->due_on->toDateString());
        $this->get(route('duties.show', $event->id))->assertOk();

        // قاعدة بلا مدة: يُسجَّل حدثها بلا موعد.
        $this->post(route('duties.event', $this->rule('partners_minutes')->id), ['day' => '2027-01-01'])->assertRedirect();
        $this->assertNull($this->rule('partners_minutes')->occurrences()->sole()->due_on);
    }

    public function test_an_event_belongs_to_its_owner_alone_and_only_event_rules_take_events(): void
    {
        $this->companyFacts();
        $people = $this->people();

        $this->signedIn($people['accountant'])->post(route('duties.event', $this->rule('registry_change')->id), ['day' => '2027-01-01'])->assertNotFound();
        $this->signedIn($people['legal'])->post(route('duties.event', $this->rule('zakat')->id), ['day' => '2027-01-01'])->assertNotFound();
        $this->assertSame(0, $this->rule('registry_change')->occurrences()->count());
    }

    public function test_an_ongoing_duty_review_is_recorded_and_gets_stale(): void
    {
        $this->companyFacts();
        $rule = $this->rule('privacy_policy');
        $this->signedIn($this->people()['legal'])->post(route('duties.check', $rule->id))->assertRedirect();

        $this->assertSame('2027-01-03', $rule->fresh()->checked_on->toDateString());
        $this->assertSame(1, AuditLog::where('action', AuditAction::DutyChecked)->count());
        $this->assertFalse(DutyWork::stale($rule->fresh()));
        $this->travel(366)->days();
        $this->assertTrue(DutyWork::stale($rule->fresh()));
    }

    public function test_the_archive_lists_what_was_done_to_its_owner_and_the_ceo(): void
    {
        $this->companyFacts();
        $people = $this->people();
        $duty = $this->duty('zakat');
        $this->signedIn($people['accountant'])->post(route('duties.proof', $duty->id), ['file' => UploadedFile::fake()->create('r.pdf', 10)]);
        $this->post(route('duties.done', $duty->id));

        $this->get(route('duties.archive'))->assertOk()->assertSee(route('duties.show', $duty->id), false);
        $this->signedIn($people['ceo'])->get(route('duties.archive'))->assertSee(route('duties.show', $duty->id), false);
        $this->signedIn($people['hr'])->get(route('duties.archive'))->assertOk()->assertDontSee(route('duties.show', $duty->id), false);
    }
}
