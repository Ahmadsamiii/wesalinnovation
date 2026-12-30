<?php

namespace Tests\Feature\Intake;

use App\Enums\AccountKind;
use App\Mail\ManagerNoticeMail;
use App\Mail\OwnerApprovedMail;
use App\Models\OfferApproval;
use App\Models\Project;
use App\Models\ProjectEvent;
use App\Models\ProjectNeed;
use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class OfferApprovalTest extends IntakeTestCase
{
    public function test_a_signed_approval_creates_the_project_and_owner_once(): void
    {
        Mail::fake();

        $first = $this->deliver($this->payload())->assertCreated()->assertJsonPath('ok', true);
        $again = $this->deliver($this->payload())->assertOk();

        $this->assertSame($first->json('project_id'), $again->json('project_id'));
        $project = Project::sole();
        $this->assertSame([2, 3, 1, 1, 1, 2], [
            $project->phases()->count(), $project->tasks()->count(), $project->gates()->count(),
            $project->payments()->count(), $project->needs()->count(), $project->deliverables()->count(),
        ]);
        $this->assertSame(30000, $project->total_halalas);
        $this->assertSame($this->manager->id, $project->manager_id);
        $owner = User::where('email', 'owner@example.org')->sole();
        $this->assertSame(AccountKind::Client, $owner->kind);
        $this->assertSame([], Access::rolesFor($owner));
        Mail::assertSent(OwnerApprovedMail::class, 1);
        Mail::assertSent(ManagerNoticeMail::class, 1);
    }

    public function test_the_owner_mail_has_the_username_and_activation_link_and_no_password(): void
    {
        Mail::fake();
        $this->deliver($this->payload(['document_url' => 'https://bina.wesalinnovation.sa/doc/1']))->assertCreated();

        // لا كلمة مرور للحساب أصلًا، فلا يحمل البريد واحدة: يعيّنها صاحبه من رابط التفعيل.
        $this->assertNull(User::where('email', 'owner@example.org')->sole()->password);
        Mail::assertSent(OwnerApprovedMail::class, function (OwnerApprovedMail $mail): bool {
            $html = $mail->locale('ar')->render();
            $this->assertStringContainsString('images/mail/riyal.png', $html);
            $this->assertStringNotContainsString("\u{20C1}", $html);
            $mail->assertSeeInText('ريال سعودي');

            return $mail->hasTo('owner@example.org') && str_contains($html, 'owner@example.org')
                && str_contains($html, '/activate/') && str_contains($html, 'https://bina.wesalinnovation.sa/doc/1')
                && str_contains($html, 'AP-TEST0001');
        });
    }

    public function test_a_wrong_or_old_signature_is_refused_and_creates_nothing(): void
    {
        $this->deliver($this->payload(), signature: 'sha256=0000')->assertUnauthorized()->assertExactJson(['ok' => false]);
        $this->deliver($this->payload(), time: now()->getTimestamp() - 301)->assertUnauthorized();
        config(['intake.secret' => null]);
        $this->deliver($this->payload(), signature: 'sha256='.hash_hmac('sha256', now()->getTimestamp().'.', ''))->assertUnauthorized();

        $this->assertSame(0, Project::count());
        $this->assertSame(1, User::count());
    }

    public function test_bad_fields_are_refused_without_echoing_their_values(): void
    {
        foreach ([
            ['approval.ref', ['ref' => 'AP-1']],
            ['approval.offer', ['offer' => '../../etc']],
            ['approval.approver.email', ['approver' => ['email' => 'not an email']]],
            ['approval.approver.name', ['approver' => ['name' => 'visit https://evil.example']]],
            ['approval.document_url', ['document_url' => 'https://wesalinnovation.sa.evil.example/x']],
            ['unknown_offer', ['offer' => 'NOPE0000']],
            ['total_mismatch', ['total_sar' => 301]],
        ] as [$error, $change]) {
            $this->deliver($this->payload($change))->assertStatus(422)->assertExactJson(['ok' => false, 'error' => $error]);
        }

        $payload = $this->payload();
        $payload['approval']['accepted'] = ['scope'];
        $this->deliver($payload)->assertStatus(422)->assertJsonPath('error', 'approval.accepted');
        $this->assertSame(0, Project::count());
    }

    public function test_a_failure_part_way_leaves_nothing_behind(): void
    {
        // مهمتان برمز واحد تمر من فحص المرحلة الواحدة، فيرفضها القالب قبل أي إنشاء.
        $this->offer(['payments' => [['amount_sar' => 299, 'condition' => 'x', 'gate' => 'G1']]]);
        $this->deliver($this->payload())->assertStatus(422)->assertJsonPath('error', 'offer_template:payments');

        $this->offer(['manager' => ['email' => 'nobody@wesalinnovation.sa', 'name' => 'x', 'phone' => '1']]);
        $this->deliver($this->payload())->assertStatus(422)->assertJsonPath('error', 'manager_account_missing');

        $this->assertSame(0, Project::count());
        $this->assertSame(1, User::count());
        $this->assertSame(0, OfferApproval::count());
    }

    public function test_a_database_failure_rolls_back_and_logs_no_personal_data(): void
    {
        Log::spy();
        ProjectNeed::creating(fn () => throw new RuntimeException('failed for owner@example.org'));

        $this->deliver($this->payload())->assertStatus(500)->assertExactJson(['ok' => false]);

        $this->assertSame([0, 1, 0], [Project::count(), User::count(), OfferApproval::count()]);
        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => ! str_contains($message.json_encode($context), 'owner@example.org'));
    }

    public function test_a_second_approval_of_the_same_offer_adds_no_project_or_account(): void
    {
        Mail::fake();
        $this->deliver($this->payload())->assertCreated();

        $this->deliver($this->payload(['ref' => 'AP-TEST0002', 'approver' => ['email' => 'other@example.org']]))->assertOk();

        $this->assertSame(1, Project::count());
        $this->assertNull(User::where('email', 'other@example.org')->first());
        $this->assertSame(1, ProjectEvent::where('type', 'second_approval')->count());
        Mail::assertSent(OwnerApprovedMail::class, 1);
        Mail::assertSent(ManagerNoticeMail::class, fn (ManagerNoticeMail $mail) => $mail->event === 'second');
    }

    public function test_an_existing_staff_account_is_linked_and_left_unchanged(): void
    {
        Mail::fake();
        $staff = User::factory()->create(['email' => 'staff@wesalinnovation.sa']);

        $this->deliver($this->payload(['approver' => ['email' => 'Staff@wesalinnovation.sa']]))->assertCreated();

        $this->assertSame(AccountKind::Staff, $staff->fresh()->kind);
        $this->assertSame($staff->password, $staff->fresh()->password);
        Mail::assertSent(OwnerApprovedMail::class, fn (OwnerApprovedMail $mail) => $mail->activationUrl === null);
    }

    public function test_failed_owner_mail_is_retried_three_times_then_the_manager_is_told(): void
    {
        config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1]]);
        $this->deliver($this->payload())->assertCreated();
        $approval = OfferApproval::sole();
        $this->assertSame([1, null], [$approval->mail_attempts, $approval->mail_sent_at]);

        $this->travel(2)->minutes();

        foreach (range(1, 5) as $unused) {
            $this->artisan('portal:approval-mail')->assertSuccessful();
        }

        $this->assertSame(4, $approval->fresh()->mail_attempts);
    }

    public function test_the_retry_sends_once_after_the_mail_server_returns(): void
    {
        config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1]]);
        $this->deliver($this->payload())->assertCreated();
        Mail::fake();
        $this->travel(2)->minutes();

        $this->artisan('portal:approval-mail');
        $this->artisan('portal:approval-mail');

        Mail::assertSent(OwnerApprovedMail::class, 1);
    }
}
