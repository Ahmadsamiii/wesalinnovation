<?php

namespace Tests\Feature\Engagements;

use App\Enums\MemberRole;
use App\Enums\PortalSystem;
use App\Http\Middleware\SetLocale;
use App\Models\ProjectFile;
use App\Models\ProjectMember;
use App\Models\User;
use App\Support\ProjectAccess;
use App\Support\Projects\WorkingDays;
use App\Support\SideNav;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Contracts\ContractTestCase;

/** من يفتح ماذا في المشروع وعقده. كل صفة تجرّب كل مسار، ومقدم الخدمة لا يرى إلا العمل، وفي مدة عقده. */
class TeamAccessTest extends ContractTestCase
{
    /** أكواد الرد لمن له صفة، بترتيب SEATED. وما لا يُذكر له مسار هنا جديد: لا يفتحه العميل ولا مقدم الخدمة. */
    private const SEATED = ['admin', 'pm', 'ceo', 'lawyer', 'owner', 'viewer', 'team'];

    private const EXPECTED = [
        '200 200 404 404 200 200 200' => ['projects.show', 'projects.roadmap', 'projects.deliverables', 'projects.needs', 'projects.download deliverable', 'projects.download need'],
        '302 302 404 404 302 302 403' => ['projects.meeting'],
        '200 200 404 404 200 200 403' => ['projects.approvals', 'projects.files', 'projects.download contract', 'projects.download offer', 'projects.download invoice', 'projects.download report', 'projects.download minutes'],
        '200 200 404 404 200 403 403' => ['projects.people'],
        '302 302 404 404 302 403 403' => ['projects.needs.done', 'projects.needs.upload', 'projects.comments.store'],
        '403 403 404 404 302 403 403' => ['projects.people.invite', 'projects.gates.decide'],
        '302 302 404 404 404 403 403' => ['projects.people.stop'],
        '404 404 404 404 403 403 403' => ['projects.people.admit'],
        '409 409 404 404 403 403 403' => ['projects.payments.paid'],
        '302 403 404 404 403 403 403' => ['projects.contract.undo'],
        '302 302 404 404 403 403 403' => ['projects.people.owner', 'projects.people.restore', 'projects.gates.open', 'projects.advance', 'projects.kickoff', 'projects.tasks.update', 'projects.deliverables.upload', 'projects.documents.upload'],
        '200 200 200 200 200 200 404' => ['contract.show', 'contract.read', 'contract.pdf', 'contract.file'],
        '200 200 200 200 200 403 404' => ['contract.authorization'],
        '302 302 302 302 302 302 404' => ['contract.template', 'contract.draft', 'contract.sign', 'contract.code', 'contract.review', 'contract.sign.store', 'contract.code.confirm', 'contract.code.resend', 'contract.notes.store'],
        '403 403 403 403 302 403 404' => ['contract.details', 'contract.details.change', 'contract.seal', 'contract.seal.remove'],
        '302 302 403 403 403 403 404' => ['contract.details.return', 'contract.request', 'contract.sign.return'],
        '302 403 403 302 403 403 404' => ['contract.create', 'contract.draft.party', 'contract.draft.save', 'contract.draft.send'],
        '404 404 404 404 404 404 404' => ['contract.notes.update', 'contract.notes.destroy', 'contract.notes.resolve', 'contracts.templates.edit', 'contracts.templates.update'],
        '200 404 200 200 404 404 404' => ['contracts.index', 'contracts.templates'],
        '302 404 302 302 404 404 404' => ['contracts.templates.store'],
    ];

    /** @var array<string, User> */
    private array $people = [];

    /** @var array<string, ProjectFile> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_every_role_gets_the_right_answer_on_every_project_and_contract_route(): void
    {
        $this->signedProject();
        $routes = $this->routes();
        $known = array_merge(...array_values(self::EXPECTED));
        $this->assertSame([], array_diff($known, array_keys($routes)), 'A listed route is gone.');

        foreach (self::EXPECTED as $codes => $names) {
            foreach ($names as $name) {
                $seen = array_map(fn (string $who): int => $this->visit($this->people[$who], ...$routes[$name]), self::SEATED);
                $this->assertSame($codes, implode(' ', $seen), $name.': '.implode(' ', self::SEATED));
            }
        }

        foreach ($routes as $name => [$method, $url]) {
            foreach (array_diff_key($this->people, array_flip(self::SEATED)) as $who => $user) {
                $this->assertSame(404, $this->visit($user, $method, $url), $who.' on '.$name);
            }
        }

        foreach (array_diff(array_keys($routes), $known) as $name) {
            foreach (['owner', 'viewer', 'team'] as $who) {
                $this->assertContains($this->visit($this->people[$who], ...$routes[$name]), [403, 404], $who.' on '.$name);
            }
        }
    }

    public function test_the_team_member_sees_no_amount_and_no_client_contact(): void
    {
        $this->signedProject();
        $task = $this->project->tasks()->first();
        $deliverable = $this->project->deliverables()->sole();
        $this->project->comments()->create(['project_task_id' => $task->id, 'user_id' => $this->owner->id, 'body' => 'تعليق العميل 777', 'internal' => false]);
        $this->project->comments()->create(['project_deliverable_id' => $deliverable->id, 'user_id' => $this->pm->id, 'body' => 'تعليق داخلي 888', 'internal' => true]);

        foreach (['payment_paid', 'file_uploaded', 'gate_opened'] as $type) {
            $this->project->events()->create(['user_id' => $this->pm->id, 'type' => $type]);
        }

        $secrets = ['24,000', '24000', '2400000', 'سلمى', 'Salma', 'خالد التجريبي', '0511111111', '0522222222', '@example.sa', 'تعليق العميل 777', 'تعليق داخلي 888',
            'invoice.pdf', 'offer.pdf', 'contract.pdf', 'AP-TESTOFFR', '/contract', '/files"', '/approvals', '/people', 'data-tour-name'];

        foreach (['ar', 'en'] as $locale) {
            $this->withUnencryptedCookie(SetLocale::COOKIE, $locale);
            $overview = $this->on($this->owner)->get(route('projects.show', $this->project))->assertOk();
            $overview->assertSee('24,000')->assertSee(__('projects.event.payment_paid', [], $locale))->assertSee(__('projects.event.contract_signed', [], $locale));

            foreach (['home', 'projects.show', 'projects.roadmap', 'projects.deliverables', 'projects.needs', 'notices.index'] as $page) {
                $html = $this->on($this->people['team'])->get(route($page, str_starts_with($page, 'projects.') ? $this->project : []))->assertOk()->getContent();

                foreach ([...$secrets, ...array_map(fn (string $key): string => __($key, [], $locale), ['projects.show.total', 'projects.event.payment_paid', 'projects.event.contract_signed', 'projects.event.file_uploaded'])] as $secret) {
                    $this->assertStringNotContainsString($secret, $html, $page.' '.$locale.': '.$secret);
                }

                $this->assertStringNotContainsString('<form method="post" action="'.url('/projects'), $html);
                $locale === 'en' && $this->assertNoArabic($html, $page);
            }

            $this->on($this->people['team'])->get(route('projects.show', $this->project))->assertSee(__('projects.event.gate_opened', [], $locale));
        }
    }

    public function test_before_kickoff_he_reads_no_step_of_the_client_contract(): void
    {
        $member = $this->provider('early', ['2027-01-01', '2027-02-01']);

        foreach (['awaiting_contract' => 'details', 'contract_signed' => 'done'] as $status => $step) {
            $this->project->refresh()->update(['status' => $status]);
            $this->contract()->update(['step' => $step]);

            foreach ([route('home'), route('projects.show', $this->project)] as $url) {
                $this->on($member)->get($url)->assertOk()->assertSee('قبل الانطلاق')
                    ->assertDontSee(__('projects.status.'.$status))->assertDontSee(__('guide.stages'))->assertDontSee('/contract', false);
            }
        }
    }

    public function test_the_side_menu_offers_the_team_member_the_work_pages_only(): void
    {
        $this->signedProject();
        $tabs = fn (string $role): array => array_column(SideNav::project($this->project->refresh(), $role, 'show')[0]['items'], 'key');

        $this->assertSame(['show', 'roadmap', 'deliverables', 'needs'], $tabs('team'));
        $this->assertSame(['show', 'contract', 'roadmap', 'deliverables', 'approvals', 'needs', 'files'], $tabs('viewer'));
        $this->assertNotContains('team', $tabs('owner'));

        Route::has('projects.team') || Route::get('/projects/{project}/team', fn () => '')->name('projects.team');
        Route::getRoutes()->refreshNameLookups();
        $this->assertSame('team', last($tabs('manager')));
        $this->assertNotContains('team', [...$tabs('owner'), ...$tabs('viewer'), ...$tabs('team')]);
        app()->setLocale('en');
        $this->assertSame('Needed from the organisation', last(SideNav::project($this->project, 'team', 'show')[0]['items'])['label']);
    }

    public function test_access_opens_on_the_first_day_and_closes_after_the_last_in_riyadh_time(): void
    {
        $member = $this->provider('dev', ['2027-01-05', '2027-01-07']);
        $moments = ['2027-01-04 23:59' => 404, '2027-01-05 00:00' => 200, '2027-01-07 23:59' => 200, '2027-01-08 00:00' => 404];

        foreach ($moments as $moment => $code) {
            $this->travelTo(now()->parse($moment, 'Asia/Riyadh'));
            $this->on($member)->get(route('projects.show', $this->project))->assertStatus($code);
            $this->assertSame($code === 200 ? 1 : 0, ProjectAccess::visibleTo($member)->count(), $moment);
        }

        $this->travelTo(now()->parse('2027-01-06 09:00', 'Asia/Riyadh'));
        ProjectMember::where('user_id', $member->id)->sole()->update(['stopped_at' => now()]);
        $this->on($member)->get(route('projects.show', $this->project))->assertNotFound();
    }

    public function test_the_client_never_sees_the_team_member_and_nobody_stops_him_from_the_client_accounts(): void
    {
        $this->signedProject();
        $member = ProjectMember::where('user_id', $this->people['team']->id)->sole();
        $member->update(['invited_by' => $this->owner->id]);

        foreach ([$this->pm, $this->owner] as $reader) {
            $this->on($reader)->get(route('projects.people', $this->project))->assertOk()->assertDontSee('provider.example')->assertDontSee('مطوّر تجريبي');
            $this->on($reader)->post(route('projects.people.stop', [$this->project, $member->id]))->assertNotFound();
        }

        $this->on($this->pm)->post(route('projects.people.restore', [$this->project, $member->id]))->assertNotFound();
        $this->assertNull($member->refresh()->stopped_at);
    }

    public function test_a_membership_of_the_other_kind_opens_nothing(): void
    {
        $provider = $this->provider('mixed');
        $this->project->members()->create(['user_id' => $provider->id, 'role' => MemberRole::Owner]);
        $client = $this->client('mixed@example.sa');
        $this->project->members()->create(['user_id' => $client->id, 'role' => MemberRole::Team, 'starts_on' => '2027-01-01', 'ends_on' => '2027-02-01']);

        foreach ([$provider, $client] as $user) {
            $this->on($user)->get(route('projects.show', $this->project))->assertNotFound();
            $this->assertSame(0, ProjectAccess::visibleTo($user)->count());
        }
    }

    private function visit(User $user, string $method, string $url): int
    {
        DB::beginTransaction();
        $status = $this->on($user->refresh())->call($method, $url)->getStatusCode();
        DB::rollBack();

        return $status;
    }

    /** مشروع وُقّع عقده وبدأ العمل فيه، وفيه ملف من كل نوع، وكل من قد يحاول فتحه. */
    private function signedProject(): void
    {
        $this->reach('done');
        $this->project->refresh()->update(['status' => 'in_progress', 'kickoff_date' => '2027-01-03']);

        $deliverable = $this->project->deliverables()->sole();
        $need = $this->project->needs()->sole();
        $this->files = [
            'deliverable' => $this->file('deliverable', ['project_deliverable_id' => $deliverable->id]),
            'need' => $this->file('need', ['project_need_id' => $need->id]),
        ] + collect(['contract', 'offer', 'invoice', 'report', 'minutes'])->mapWithKeys(fn (string $category): array => [$category => $this->file($category)])->all();

        $viewer = $this->client('viewer@example.sa');
        $this->project->members()->create(['user_id' => $viewer->id, 'role' => MemberRole::Viewer]);
        $today = WorkingDays::today();
        $this->people = [
            'admin' => $this->admin(), 'pm' => $this->pm,
            'other_pm' => $this->staff('other.pm@wesalinnovation.sa', PortalSystem::Projects, 'project_manager'),
            'ceo' => $this->ceo, 'lawyer' => $this->lawyer, 'staff' => $this->staff('plain@wesalinnovation.sa'),
            'owner' => $this->owner, 'viewer' => $viewer,
            'team' => $this->provider('team', [$today, $today]),
            'before' => $this->provider('before', [$today->addDay(), $today->addMonth()]),
            'after' => $this->provider('after', [$today->subMonth(), $today->subDay()]),
            'stopped' => $this->provider('stopped', [$today->subDay(), $today->addMonth()], ['stopped_at' => now()]),
            'undated' => $this->provider('undated', [null, null]),
            'outsider' => $this->provider('outsider'),
        ];
    }

    /**
     * @param  array{0: mixed, 1: mixed}|null  $term
     * @param  array<string, mixed>  $member
     */
    private function provider(string $name, ?array $term = null, array $member = []): User
    {
        $user = User::factory()->withoutTwoFactor()->create([
            'kind' => 'provider', 'email' => $name.'@provider.example', 'personal_email' => null,
            'name' => 'مطوّر تجريبي', 'name_en' => 'Sample Developer', 'two_factor_primary' => 'mail',
        ]);

        if ($term !== null) {
            $this->project->members()->create($member + ['user_id' => $user->id, 'role' => MemberRole::Team, 'starts_on' => $term[0], 'ends_on' => $term[1]]);
        }

        return $user;
    }

    /** @param  array<string, int>  $of */
    private function file(string $category, array $of = []): ProjectFile
    {
        $path = 'projects/'.$this->project->id.'/'.$category;
        Storage::disk('local')->put($path, $category);

        return $this->project->files()->create($of + [
            'category' => $category, 'uploaded_by' => $this->pm->id, 'version' => 1, 'original_name' => $category.'.pdf', 'path' => $path, 'size' => 10,
        ]);
    }

    /**
     * كل مسار مسجّل تحت المشروع أو في قائمة العقود، بطريقته وعنوانه. المسار الجديد يدخل هنا وحده.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private function routes(): array
    {
        $found = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'projects/') && ! str_starts_with($route->uri(), 'contracts')) {
                continue;
            }

            if ($route->getName() === 'projects.download') {
                foreach ($this->files as $category => $file) {
                    $found['projects.download '.$category] = ['GET', route('projects.download', [$this->project, $file])];
                }

                continue;
            }

            $found[$route->getName()] = [$route->methods()[0], $this->url($route)];
        }

        return $found;
    }

    private function url(RegisteredRoute $route): string
    {
        $known = [
            'project' => $this->project->id, 'member' => ProjectMember::where('user_id', $this->people['viewer']->id)->sole()->id,
            'approval' => $this->project->approvals()->sole()->id, 'gate' => $this->project->gates()->sole()->id,
            'task' => $this->project->tasks()->first()->id, 'need' => $this->project->needs()->sole()->id,
            'payment' => $this->project->payments()->sole()->id, 'deliverable' => $this->project->deliverables()->sole()->id,
            'template' => 'development-ar', 'note' => 1,
        ];

        return route($route->getName(), array_intersect_key($known, array_flip($route->parameterNames())));
    }
}
