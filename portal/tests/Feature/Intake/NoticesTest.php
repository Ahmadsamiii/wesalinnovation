<?php

namespace Tests\Feature\Intake;

use App\Enums\LinkPurpose;
use App\Enums\UserStatus;
use App\Models\AccountLink;
use App\Models\OfferApproval;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Support\AccountLinks;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;

/** البريد يمر بناقل الذاكرة، ويُرفض لمن في القائمة كما يرفضه خادم حقيقي. */
class NoticesTest extends IntakeTestCase
{
    /** @var list<string> */
    private array $refused = [];

    protected function setUp(): void
    {
        parent::setUp();
        Event::listen(MessageSending::class, function (MessageSending $event): void {
            $to = $event->message->getTo()[0]->getAddress();

            if (in_array($to, $this->refused, true)) {
                throw new TransportException('550 rejected '.$to);
            }
        });
    }

    /**
     * @return list<string> «المستلم: العنوان» لكل ما خرج.
     */
    private function sent(): array
    {
        return Mail::mailer()->getSymfonyTransport()->messages()
            ->map(fn ($message): string => $message->getOriginalMessage()->getTo()[0]->getAddress().': '.$message->getOriginalMessage()->getSubject())
            ->all();
    }

    private function toManager(string $key): int
    {
        $subject = 'manager@wesalinnovation.sa: '.__('projects.notice.'.$key, ['project' => 'منصة تجريبية'], 'ar');

        return count(array_keys($this->sent(), $subject, true));
    }

    private function retry(int $times = 1): void
    {
        foreach (range(1, $times) as $unused) {
            $this->travel(2)->minutes();
            $this->artisan('portal:approval-mail')->assertSuccessful();
        }
    }

    public function test_the_manager_alert_is_retried_until_it_arrives_and_sent_once(): void
    {
        $this->refused = ['manager@wesalinnovation.sa'];
        $this->deliver($this->payload())->assertCreated();
        $this->assertSame(0, $this->toManager('approved'));

        $this->refused = [];
        $this->retry(3);

        $this->assertSame(1, $this->toManager('approved'));
        $this->assertCount(2, $this->sent());
    }

    public function test_the_manager_is_told_when_the_owner_mail_never_leaves(): void
    {
        $this->refused = ['owner@example.org'];
        $this->deliver($this->payload())->assertCreated();

        $this->retry(6);

        $this->assertSame(4, OfferApproval::sole()->mail_attempts);
        $this->assertSame(1, $this->toManager('mail_failed'));
    }

    public function test_an_owner_stopped_before_the_retry_gets_no_mail(): void
    {
        $this->refused = ['owner@example.org'];
        $this->deliver($this->payload())->assertCreated();
        $this->signedIn($this->manager)->post(route('projects.people.stop', [Project::sole(), ProjectMember::sole()]));

        $this->refused = [];
        $this->retry(3);

        $this->assertSame([], preg_grep('/^owner@/', $this->sent()));
        $this->assertSame(0, AccountLink::whereNull('used_at')->count());
    }

    public function test_a_retry_while_the_first_send_is_running_sends_nothing_more(): void
    {
        $running = false;
        Event::listen(MessageSending::class, function () use (&$running): void {
            if (! $running) {
                $running = true;
                $this->travel(2)->minutes();
                $this->artisan('portal:approval-mail');
            }
        });

        $this->deliver($this->payload())->assertCreated();

        $this->assertCount(2, $this->sent());
    }

    public function test_an_unknown_company_address_gets_no_account_and_the_manager_decides(): void
    {
        $this->deliver($this->payload(['approver' => ['email' => 'newhire@wesalinnovation.sa']]))->assertCreated();

        $this->assertNull(User::where('email', 'newhire@wesalinnovation.sa')->first());
        $this->assertSame([1, 0, 'company_email'], [Project::count(), ProjectMember::count(), OfferApproval::sole()->outcome]);
        $this->assertSame(1, $this->toManager('approved'));
        $this->assertCount(1, $this->sent());
    }

    public function test_an_approval_cannot_replace_a_staff_invitation(): void
    {
        $staff = User::factory()->create(['email' => 'new@wesalinnovation.sa', 'status' => UserStatus::Invited, 'password' => null]);
        $token = AccountLinks::issue($staff, LinkPurpose::Invite, now()->addHours(72));

        $this->deliver($this->payload(['approver' => ['email' => $staff->email]]))->assertCreated();

        $this->assertSame(1, AccountLink::count());
        $this->get(route('activate', $token))->assertOk()->assertDontSee(__('portal.link.title'));
    }

    public function test_a_stopped_account_is_not_linked_again(): void
    {
        $stopped = User::factory()->create(['email' => 'stopped@example.org', 'kind' => 'client', 'status' => UserStatus::Suspended]);

        $this->deliver($this->payload(['approver' => ['email' => $stopped->email]]))->assertCreated();

        $this->assertSame([0, 'suspended_account'], [ProjectMember::count(), OfferApproval::sole()->outcome]);
        $this->assertCount(1, $this->sent());
    }

    public function test_a_refused_login_code_leaves_no_address_in_the_log(): void
    {
        $this->refused = ['manager@wesalinnovation.sa'];
        Log::spy();

        $this->passwordStep($this->manager);
        $this->get(route('two-factor'))->assertOk()->assertSee(__('portal.two_factor.mail_failed'));

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => ! str_contains($message.json_encode($context), '@'));
        Log::shouldNotHaveReceived('error');
    }

    public function test_stopping_an_owner_ends_their_sessions_and_links_and_needs_their_project(): void
    {
        $this->deliver($this->payload())->assertCreated();
        $owner = User::where('email', 'owner@example.org')->sole();
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        $other = User::factory()->create(['email' => 'second@wesalinnovation.sa']);
        $this->offer(['manager' => ['email' => $other->email, 'name' => 'x', 'phone' => '1']], 'OTHEROFR');
        $this->deliver($this->payload(['ref' => 'AP-TEST0009', 'offer' => 'OTHEROFR', 'approver' => ['email' => 'else@example.org']]))->assertCreated();
        [$mine, $theirs] = Project::orderBy('id')->get();
        $member = ProjectMember::where('project_id', $mine->id)->sole();

        $this->signedIn($other)->post(route('projects.people.stop', [$theirs, $member]))->assertNotFound();
        $this->assertNull($member->fresh()->stopped_at);
        $this->signedIn($this->manager)->post(route('projects.people.stop', [$mine, $member]))->assertRedirect();

        $this->assertDatabaseMissing('sessions', ['user_id' => $owner->id]);
        $this->assertSame(0, AccountLink::where('user_id', $owner->id)->whereNull('used_at')->count());
    }

    public function test_a_template_whose_tasks_do_not_add_up_is_refused(): void
    {
        $task = ['code' => 'T01', 'name' => 'م', 'description' => 'و', 'amount_sar' => 100];
        $this->offer(['phases' => [['name' => 'م', 'schedule' => 'أ', 'amount_sar' => 300, 'tasks' => [$task], 'deliverables' => []]]]);

        $this->deliver($this->payload())->assertStatus(422)->assertJsonPath('error', 'offer_template:phases.0.amount_sar');
    }

    public function test_a_second_approval_can_be_admitted_by_the_manager_only(): void
    {
        $this->deliver($this->payload())->assertCreated();
        $this->deliver($this->payload(['ref' => 'AP-TEST0002', 'approver' => ['email' => 'second@example.org']]))->assertOk();
        $owner = User::where('email', 'owner@example.org')->sole();
        $owner->forceFill(['status' => UserStatus::Active])->save();
        $record = OfferApproval::where('outcome', 'second')->sole();
        $address = route('projects.people.admit', [Project::sole(), $record->id]);

        $this->signedIn($owner)->post($address)->assertForbidden();
        $this->signedIn($this->manager)->post($address)->assertRedirect();

        $this->assertSame(2, ProjectMember::where('role', 'owner')->count());
    }
}
