<?php

namespace Tests\Feature\Intake;

use App\Enums\UserStatus;
use App\Http\Middleware\SetLocale;
use App\Mail\InvitationMail;
use App\Mail\LoginCodeMail;
use App\Mail\OwnerApprovedMail;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

class ProjectOwnerTest extends IntakeTestCase
{
    private const PASSWORD = 'owner-strong-passphrase';

    private function approve(array $changes = []): User
    {
        Mail::fake();
        $this->deliver($this->payload($changes))->assertSuccessful();

        return User::where('email', $changes['approver']['email'] ?? 'owner@example.org')->sole();
    }

    private function activationPath(): string
    {
        return parse_url(Mail::sent(OwnerApprovedMail::class)->last()->activationUrl, PHP_URL_PATH);
    }

    private function activate(string $path): void
    {
        $this->post($path, ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]);
    }

    public function test_the_owner_activates_once_and_reaches_the_project(): void
    {
        $owner = $this->approve();
        $path = $this->activationPath();

        $this->post($path, ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])
            ->assertRedirect(route('home'));
        $this->get(route('home'))->assertRedirect(route('projects.show', Project::sole()));
        $this->get(route('projects.show', Project::sole()))->assertOk()->assertSee('منصة تجريبية')->assertDontSee('150');

        Auth::logout();
        $this->flushSession();
        $this->get($path)->assertSee(__('portal.link.title'));
        $this->assertSame(UserStatus::Active, $owner->fresh()->status);
    }

    public function test_the_owner_signs_in_with_password_and_an_emailed_code_only(): void
    {
        $owner = $this->approve();
        $this->activate($this->activationPath());
        Auth::logout();
        $this->flushSession();

        $this->passwordStep($owner->fresh(), self::PASSWORD)->assertRedirect(route('two-factor'));
        $this->get(route('two-factor'))->assertOk()->assertDontSee(__('portal.two_factor.other'));
        $this->post(route('two-factor.verify'), $this->boxes(Mail::sent(LoginCodeMail::class)->last()->code));

        $this->assertAuthenticatedAs($owner);
        $this->get(route('setup.methods'))->assertRedirect(route('home'));
    }

    public function test_an_expired_link_is_refused_and_a_new_one_can_be_requested(): void
    {
        $this->approve();
        $path = $this->activationPath();
        $this->travel(73)->hours();

        $this->get($path)->assertSee(__('portal.link.client_email'));
        $this->post(route('activate.resend'), ['email' => 'nobody@example.org'])->assertRedirect(route('login'));
        $this->post(route('activate.resend'), ['email' => $this->manager->email])->assertRedirect(route('login'));
        Mail::assertNotSent(InvitationMail::class);
        $this->post(route('activate.resend'), ['email' => 'owner@example.org'])->assertRedirect(route('login'));
        Mail::assertSent(InvitationMail::class, 1);
    }

    public function test_an_owner_sees_only_their_own_project(): void
    {
        $this->approve();
        $this->offer(code: 'OTHEROFR');
        $other = $this->approve(['ref' => 'AP-TEST0009', 'offer' => 'OTHEROFR', 'approver' => ['email' => 'other@example.org']]);
        $other->forceFill(['status' => UserStatus::Active])->save();
        [$mine, $theirs] = Project::orderBy('id')->get();
        $first = User::where('email', 'owner@example.org')->sole();
        $first->forceFill(['status' => UserStatus::Active])->save();

        $this->signedIn($first)->get(route('projects.show', $mine))->assertOk();
        $this->get(route('projects.show', $theirs))->assertNotFound();
        $this->get(route('projects.people', $theirs))->assertNotFound();
        $this->get(route('projects.people', $mine))->assertOk()->assertDontSee('other@example.org')->assertDontSee('0511111111');
        $member = ProjectMember::where('user_id', $other->id)->sole();
        $this->post(route('projects.people.stop', [$mine, $member]))->assertNotFound();
        $this->post(route('projects.people.stop', [$mine, ProjectMember::where('user_id', $first->id)->sole()]))->assertNotFound();
        $this->assertSame(0, ProjectMember::whereNotNull('stopped_at')->count());
    }

    public function test_the_manager_stops_an_owner_who_loses_access_at_once(): void
    {
        $owner = $this->approve();
        $this->activate($this->activationPath());
        Auth::logout();
        $this->flushSession();
        $project = Project::sole();
        $member = ProjectMember::sole();

        $this->signedIn($this->manager)->get(route('projects.people', $project))->assertOk()->assertSee('owner@example.org');
        $this->post(route('projects.people.stop', [$project, $member]))->assertRedirect(route('projects.people', $project));

        $this->assertSame(UserStatus::Suspended, $owner->fresh()->status);
        $this->signedIn($owner->fresh())->get(route('projects.show', $project))->assertRedirect(route('login'));
        $this->passwordStep($owner->fresh(), self::PASSWORD)->assertSessionHasErrors('email');
    }

    public function test_the_english_project_page_has_no_arabic(): void
    {
        $owner = $this->approve(['approver' => ['name' => 'Sample Owner']]);
        $owner->forceFill(['status' => UserStatus::Active])->save();

        $this->signedIn($owner)->withUnencryptedCookie(SetLocale::COOKIE, 'en');

        foreach (['show', 'roadmap', 'deliverables', 'approvals', 'needs', 'files', 'people'] as $screen) {
            $html = $this->get(route('projects.'.$screen, Project::sole()))->assertOk()->assertSee('Sample platform')->getContent();
            preg_match_all('/[^<>]*\p{Arabic}[^<>]*/u', $html, $arabic);
            $this->assertSame([], $arabic[0], $screen);
        }
    }
}
