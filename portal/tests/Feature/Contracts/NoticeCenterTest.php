<?php

namespace Tests\Feature\Contracts;

use App\Enums\MemberRole;
use App\Enums\PortalSystem;
use App\Http\Middleware\SetLocale;
use App\Mail\ContractMail;
use App\Mail\InvitationMail;
use App\Mail\ProjectNoticeMail;
use App\Mail\ReminderMail;
use App\Models\Notice;
use App\Models\User;
use App\Support\Contracts\NextStep;
use App\Support\Notices\Notices;
use App\Support\Projects\Members;
use App\Support\Roles\RoleChanges;
use App\Support\SafeMail;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class NoticeCenterTest extends ContractTestCase
{
    private function tell(User $user, string $key = 'gate_opened'): Notice
    {
        $gate = $key === 'gate_opened' ? tap($this->project->gates()->firstOrFail(), fn ($gate) => $gate->update(['opened_at' => now()])) : null;
        SafeMail::send($user->inbox(), (new ProjectNoticeMail($this->project, $key, $gate))->greet($user), 'ar', $user->id);

        return Notices::of($user)->latest('id')->firstOrFail();
    }

    public function test_a_work_mail_is_kept_in_both_languages_even_when_the_mail_fails(): void
    {
        Notice::query()->delete();
        Mail::shouldReceive('to')->andThrow(new RuntimeException('down'));
        $notice = $this->tell($this->owner);

        $this->assertStringContainsString('نقطة اعتماد', $notice->title);
        $this->assertStringContainsString('approval point', $notice->title_en);
        $this->assertSame('/projects/'.$this->project->id.'/approvals', $notice->path);
        $this->assertSame('منصة تجريبية', $notice->place);
        $this->assertSame('ar', app()->getLocale());
    }

    public function test_a_repeated_mail_is_one_notice_for_each_person_and_event(): void
    {
        Notice::query()->delete();
        $this->tell($this->owner);
        Notice::query()->update(['read_at' => now()]);
        $gate = $this->project->gates()->firstOrFail();
        $mail = fn (User $user): ProjectNoticeMail => (new ProjectNoticeMail($this->project, 'gate_opened', $gate))->greet($user);
        SafeMail::send($this->owner->inbox(), $mail($this->owner), 'ar', $this->owner->id);
        SafeMail::send($this->pm->inbox(), $mail($this->pm), 'ar', $this->pm->id);
        $this->assertSame([1, 1], [Notices::of($this->owner)->count(), Notices::of($this->pm)->count()]);

        // الفتح من جديد حدث آخر.
        $this->travel(1)->days();
        $this->tell($this->owner);
        $this->assertSame(2, Notices::of($this->owner)->count());
    }

    public function test_account_mails_and_activation_links_are_never_kept(): void
    {
        Notice::query()->delete();
        $link = 'https://portal.example/activate/secret-token';
        SafeMail::send('a@example.sa', new InvitationMail($this->owner, $link), 'ar', $this->owner->id);
        $this->assertSame(0, Notice::count());

        $contract = $this->project->contract;
        SafeMail::send('a@example.sa', (new ContractMail($contract, 'sign', $link, $link))->greet($this->owner), 'ar', $this->owner->id);
        SafeMail::send('a@example.sa', (new ReminderMail(collect([$contract]), 'many', $link))->greet($this->owner), 'ar', $this->owner->id);
        $this->assertSame(['/projects/'.$this->project->id.'/contract/sign', '/'], Notice::orderBy('id')->pluck('path')->all());
        $this->assertStringNotContainsString('secret-token', Notice::all()->toJson());
    }

    public function test_every_contract_step_reads_in_both_languages(): void
    {
        // تذكير التفعيل لا يُحفظ إشعارًا.
        $keys = array_filter(array_keys(__('contract_mail.lines')), fn (string $key): bool => ! str_starts_with($key, 'r_activate_'));

        foreach ($keys as $key) {
            SafeMail::send('a@example.sa', (new ContractMail($this->project->contract, $key, 'https://example.sa'))->greet($this->pm), 'ar', $this->pm->id);
            $notice = Notices::of($this->pm)->latest('id')->firstOrFail();
            $this->assertNoArabic($notice->title_en.$notice->place_en.$notice->action_en, $key);
            $this->assertStringNotContainsString('contract_mail.', $notice->title.$notice->action, $key);
            $this->assertStringEndsNotWith('.', $notice->title, $key);
        }
    }

    public function test_the_bell_and_the_page_show_the_unread_ones_in_the_page_language(): void
    {
        Notice::query()->delete();
        $this->tell($this->owner);
        $this->signedIn($this->owner)->get(route('projects.show', $this->project))->assertOk()
            ->assertSee(__('notices.bell', ['count' => 1]))->assertSee('data-unread="1"', false);
        $this->get(route('notices.index'))->assertOk()->assertSee('نقطة اعتماد')->assertSee(__('notices.period.today'));

        $html = $this->withCookie(SetLocale::COOKIE, 'en')->withUnencryptedCookie(SetLocale::COOKIE, 'en')->get(route('notices.index'))->assertOk()
            ->assertSee('approval point')->getContent();
        $this->assertNoArabic(strip_tags((string) strstr($html, '<main')), 'page');
    }

    public function test_opening_a_notice_reads_it_and_goes_to_its_page(): void
    {
        $notice = $this->tell($this->owner);
        $this->signedIn($this->owner)->get(route('notices.open', $notice->id))->assertRedirect('/projects/'.$this->project->id.'/approvals');
        $this->assertFalse($notice->refresh()->isUnread());
        $page = $this->get(route('notices.index', ['show' => 'unread']))->assertOk()->getContent();
        $this->assertStringNotContainsString(route('notices.open', $notice->id), (string) strstr($page, '<main'));
    }

    public function test_nobody_reaches_the_notices_of_someone_else(): void
    {
        $notice = $this->tell($this->owner);
        $this->get(route('notices.index'))->assertRedirect(route('login'));
        $this->signedIn($this->pm)->get(route('notices.open', $notice->id))->assertNotFound();
        $this->post(route('notices.read', $notice->id));
        $this->post(route('notices.read-all'), ['until' => $notice->id]);
        $this->get(route('notices.index'))->assertDontSee(route('notices.open', $notice->id));
        $this->assertTrue($notice->refresh()->isUnread());
    }

    public function test_marking_all_leaves_what_arrived_after_the_page_opened(): void
    {
        Notice::query()->delete();
        $first = $this->tell($this->owner);
        $second = $this->tell($this->owner, 'invoice');
        $this->signedIn($this->owner)->post(route('notices.read-all'), ['until' => $first->id])->assertRedirect();
        $this->assertSame([false, true], [$first->refresh()->isUnread(), $second->refresh()->isUnread()]);
        $this->post(route('notices.read', $second->id))->assertRedirect();
        $this->assertSame(0, Notices::unread($this->owner));
    }

    public function test_the_bell_refresh_does_not_keep_an_idle_session_alive(): void
    {
        $this->signedIn($this->owner);
        $ajax = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*'];
        $this->travel(10)->minutes();
        $this->get(route('notices.bell'), $ajax)->assertOk()->assertSee('data-unread', false)->assertDontSee('<html', false);
        $this->travel(10)->minutes();
        $this->get(route('notices.bell'), $ajax)->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_leaving_a_project_removes_its_notices(): void
    {
        $this->tell($this->owner);
        Members::stop($this->project->members()->where('user_id', $this->owner->id)->sole(), $this->pm);
        $this->assertSame(0, Notices::of($this->owner)->where('project_id', $this->project->id)->count());
    }

    public function test_old_notices_are_pruned(): void
    {
        Notice::query()->delete();
        $this->tell($this->owner);
        $this->travel(config('portal.notice_days') + 1)->days();
        $this->tell($this->owner, 'invoice');
        $this->travelTo(now()->startOfDay());
        $this->artisan('schedule:run')->assertSuccessful();
        $this->assertSame(1, Notice::count());
    }

    public function test_the_time_is_written_by_how_old_it_is(): void
    {
        // الأربعاء 6 يناير 2027 ظهرًا بتوقيت الرياض.
        $this->travelTo('2027-01-06 09:00:00');
        $notice = new Notice;
        $expected = ['2027-01-05 21:30:00' => ['today', '12:30 AM'], '2027-01-05 10:00:00' => ['yesterday', 'Yesterday, 1:00 PM'],
            '2027-01-03 06:00:00' => ['week', 'Sunday, 9:00 AM'], '2027-01-02 06:00:00' => ['earlier', '2 January'], '2026-12-20 06:00:00' => ['earlier', '20 December 2026']];
        app()->setLocale('en');

        foreach ($expected as $at => [$period, $stamp]) {
            $notice->created_at = $at;
            $this->assertSame([$period, $stamp], [$notice->period(), $notice->stamp()], $at);
        }
    }

    public function test_losing_a_role_removes_the_notices_of_projects_left_behind(): void
    {
        $next = $this->staff('next@wesalinnovation.sa', PortalSystem::Projects, 'project_manager');
        $this->tell($this->pm);
        $this->tell($next);
        RoleChanges::save($this->pm, [], $this->admin());
        $this->assertSame([0, 1], [Notices::of($this->pm)->count(), Notices::of($next)->where('kind', 'project')->count()]);
    }

    public function test_the_daily_cleanup_keeps_only_what_each_person_still_reaches(): void
    {
        Notice::query()->delete();
        $stranger = User::factory()->create();
        array_map($this->tell(...), [$this->owner, $this->pm, $stranger]);
        Notices::prune();
        $this->assertSame([1, 1, 0], array_map(fn (User $user): int => Notices::of($user)->count(), [$this->owner, $this->pm, $stranger]));
    }

    public function test_marking_returns_to_the_page_of_the_button_and_never_outside(): void
    {
        $notice = $this->tell($this->owner);
        $page = '/projects/'.$this->project->id.'?tab=1';
        $this->signedIn($this->owner)->get($page)->assertSee('name="back" value="'.$page.'"', false);
        $this->get(route('notices.bell', ['from' => $page]))->assertSee('name="back" value="'.$page.'"', false);
        $this->post(route('notices.read', $notice->id), ['back' => $page])->assertRedirect($page);

        foreach (['', '//evil.example', '/\\evil.example', 'https://evil.example'] as $outside) {
            $this->post(route('notices.read-all'), ['until' => 1, 'back' => $outside])->assertRedirect(route('notices.index'));
        }
    }

    public function test_the_bell_refresh_leaves_a_waiting_message_for_the_next_page(): void
    {
        $this->signedIn($this->owner)->withSession(['notice' => 'رسالة تنتظر', '_flash' => ['old' => ['notice'], 'new' => []]]);
        $this->get(route('notices.bell'))->assertOk();
        $this->get(route('projects.show', $this->project))->assertSee('رسالة تنتظر');
        $this->get(route('projects.show', $this->project))->assertDontSee('رسالة تنتظر');
    }

    public function test_a_late_step_is_one_notice_until_the_step_changes(): void
    {
        Notice::query()->delete();
        $contract = $this->project->contract;
        $late = fn (): bool => SafeMail::send('a@example.sa', (new ContractMail($contract, 'late', 'https://example.sa'))->greet($this->pm), 'ar', $this->pm->id);
        $grouped = fn (): bool => SafeMail::send('a@example.sa', (new ReminderMail(collect(), 'late', null, collect([$contract])))->greet($this->pm), 'ar', $this->pm->id);
        array_map(fn (callable $send): bool => $send(), [$late, $late, $grouped, $grouped]);
        $this->assertSame(2, Notice::count());
        $contract->step_since = now()->addDay();
        $late();
        $this->assertSame(3, Notice::count());
    }

    public function test_a_notice_that_cannot_be_written_does_not_stop_the_mail(): void
    {
        $broken = new class($this->project, 'invoice') extends ProjectNoticeMail
        {
            public function notice(): array
            {
                throw new RuntimeException('broken');
            }
        };
        $this->assertTrue(SafeMail::send($this->owner->inbox(), $broken->greet($this->owner), 'ar', $this->owner->id));
        Mail::assertSentCount(1);
    }

    public function test_only_the_owner_is_told_that_the_draft_comes_by_mail(): void
    {
        $contract = $this->project->contract;
        $contract->update(['step' => 'drafting']);
        $viewer = $this->client('viewer@example.sa');
        $this->project->members()->create(['user_id' => $viewer->id, 'role' => MemberRole::Viewer]);
        $this->assertStringContainsString('سيصلك بريد', NextStep::of($contract, $this->owner, false)['text']);
        $this->assertStringNotContainsString('سيصلك', NextStep::of($contract, $viewer, false)['text']);
    }
}
