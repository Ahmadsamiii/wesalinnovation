<?php

namespace Tests\Feature\Contracts;

use App\Enums\AuditAction;
use App\Enums\MemberRole;
use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Project;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Support\Audit;
use App\Support\Contracts\ClientSeal;
use App\Support\Contracts\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** مشروع وهمي وعقده، وفريق من مدير مشروع ومحامٍ ومدير تنفيذي. لا بيانات عميل حقيقي. */
abstract class ContractTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $pm;

    protected User $lawyer;

    protected User $ceo;

    protected User $owner;

    protected Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->parse('2027-01-03 10:00', 'Asia/Riyadh'));
        Mail::fake();
        Storage::fake('local');
        $this->pm = $this->staff('pm@wesalinnovation.sa', PortalSystem::Projects, 'project_manager');
        $this->lawyer = $this->staff('lawyer@wesalinnovation.sa', PortalSystem::Legal, 'lawyer');
        $this->ceo = $this->staff('ceo@wesalinnovation.sa', PortalSystem::Management, 'ceo');
        $this->owner = $this->client('owner@example.sa');
        $this->project = $this->newProject();
    }

    /** حساب دُعي الآن ولم يفعّله صاحبه بعد. */
    protected function invited(User $user): void
    {
        $user->forceFill(['status' => UserStatus::Invited, 'password' => null])->save();
        Audit::record(AuditAction::Invited, $user, meta: ['by' => $this->pm->id]);
    }

    protected function staff(string $email, ?PortalSystem $system = null, ?string $role = null): User
    {
        $user = User::factory()->create(['email' => $email, 'personal_email' => null, 'name' => 'موظف تجريبي', 'name_en' => 'Sample Employee']);

        return $system === null ? $user : $this->grant($user, $system, $role);
    }

    protected function grant(User $user, PortalSystem $system, string $role): User
    {
        RoleAssignment::create(['user_id' => $user->id, 'system' => $system, 'role' => $role]);

        return $user;
    }

    protected function vacate(PortalSystem $system): void
    {
        RoleAssignment::where('system', $system)->get()->each->delete();
    }

    protected function admin(): User
    {
        return $this->staff('admin@wesalinnovation.sa', PortalSystem::Admin, 'system_admin');
    }

    protected function client(string $email): User
    {
        return User::factory()->create([
            'kind' => 'client', 'email' => $email, 'personal_email' => null, 'name' => 'سلمى التجريبية', 'name_en' => 'Salma Sample', 'phone' => '0511111111',
        ]);
    }

    protected function newProject(string $code = 'TESTOFFR'): Project
    {
        $client = Client::firstOrCreate(['name' => 'جهة تجريبية'], ['name_en' => 'Sample organisation']);
        $project = Project::create([
            'client_id' => $client->id, 'manager_id' => $this->pm->id, 'offer_code' => $code, 'name' => 'منصة تجريبية', 'name_en' => 'Sample platform',
            'manager_name' => 'مدير تجريبي', 'manager_name_en' => 'Sample Manager', 'manager_phone' => '0500000000',
            'total_halalas' => 2400000, 'duration_days' => 30,
        ]);
        $phase = $project->phases()->create(['position' => 1, 'name' => 'التصميم', 'name_en' => 'Design', 'schedule' => 'الأيام 1 إلى 30', 'schedule_en' => 'Days 1 to 30', 'amount_halalas' => 2400000]);
        $task = ['project_phase_id' => $phase->id, 'description' => 'وصف المهمة', 'description_en' => 'About the task'];
        $project->tasks()->create($task + ['code' => 'T01', 'name' => 'واجهات', 'name_en' => 'Screens', 'amount_halalas' => 2400000]);
        $project->tasks()->create($task + ['code' => 'T02', 'name' => 'تدريب', 'name_en' => 'Training', 'amount_halalas' => 0]);
        $project->deliverables()->create(['project_phase_id' => $phase->id, 'name' => 'ملف التصميم', 'name_en' => 'Design file']);
        $project->gates()->create(['code' => 'G1', 'name' => 'الانطلاق', 'name_en' => 'Kickoff', 'phase_position' => 1, 'working_day' => 1, 'criteria' => 'اعتماد النطاق', 'criteria_en' => 'Scope approved']);
        $project->payments()->create(['amount_halalas' => 2400000, 'condition' => 'بعد التسليم', 'condition_en' => 'After delivery', 'gate_code' => 'G1']);
        $project->needs()->create(['position' => 1, 'name' => 'تعيين ممثل', 'name_en' => 'Appoint a representative']);
        $project->members()->create(['user_id' => $this->owner->id, 'role' => MemberRole::Owner]);
        $project->approvals()->create($this->approval($code));
        Contract::of($project);

        return $project;
    }

    /**
     * @return array<string, mixed>
     */
    private function approval(string $code): array
    {
        return [
            'ref' => 'AP-'.$code, 'user_id' => $this->owner->id, 'approver_name' => 'سلمى التجريبية', 'approver_phone' => '0511111111',
            'approver_email' => $this->owner->email, 'total_halalas' => 2400000, 'approved_at' => now()->subDays(3),
        ];
    }

    protected function contract(): Contract
    {
        return Contract::where('project_id', $this->project->id)->sole();
    }

    protected function on(User $user): static
    {
        return $this->signedIn($user);
    }

    protected function to(string $name, array $with = []): string
    {
        return route('contract.'.$name, [$this->project, ...$with]);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected function details(array $changes = []): array
    {
        return $changes + [
            'intent' => 'send', 'step' => 'details', 'entity_name' => 'جهة تجريبية', 'license' => '1234', 'address' => '1 شارع التجربة، أبها 62521',
            'signatory_name' => 'خالد التجريبي', 'signatory_title' => 'رئيس مجلس الإدارة', 'signatory_email' => 'Signer@example.sa', 'signatory_phone' => '0522222222',
            'auth_type' => 'board', 'auth_number' => '7', 'auth_date' => '2026-11-01',
            'authorization' => UploadedFile::fake()->create('authorization.pdf', 20, 'application/pdf'),
            'rep_name' => 'سلمى التجريبية', 'rep_email' => 'owner@example.sa', 'rep_phone' => '0511111111',
        ];
    }

    /** تنفيذ الخطوات بالترتيب حتى يصل العقد إلى الخطوة المطلوبة. */
    protected function reach(string $step): Contract
    {
        $steps = [
            'details' => fn () => $this->on($this->owner)->post($this->to('details'), $this->details()),
            'request' => fn () => $this->on($this->pm)->post($this->to('request'), ['step' => 'request']),
            'drafting' => fn () => $this->draftAndSend(),
            'pm_review' => fn () => $this->approve($this->pm),
            'ceo_approval' => fn () => $this->approve($this->ceo),
            'client_review' => fn () => $this->approve($this->owner),
            'client_sign' => fn () => $this->sign($this->signer()),
            'ceo_sign' => fn () => $this->sign($this->ceo),
        ];

        while (($now = $this->contract()->step) !== $step) {
            $steps[$now]()->assertSessionHasNoErrors()->assertSessionMissing('error');
            $this->assertNotSame($now, $this->contract()->step, 'Stuck at '.$now);
        }

        return $this->contract();
    }

    /**
     * @param  array<string, string>  $values
     */
    protected function draft(User $by, string $locale = 'ar', array $values = []): TestResponse
    {
        $hosting = $locale === 'en' ? 'Kingdom of Saudi Arabia' : 'المملكة العربية السعودية';

        return $this->on($by)->post($this->to('create'), ['kind' => 'platform', 'locale' => $locale, 'step' => 'drafting', 'values' => $values + ['hosting' => $hosting]]);
    }

    protected function draftAndSend(?User $by = null): TestResponse
    {
        $by ??= $this->lawyer;

        if ($this->contract()->current() === null) {
            $this->draft($by)->assertRedirect($this->to('draft'));
            $this->complete();
        }

        return $this->on($by)->post($this->to('draft.send'), ['step' => 'drafting']);
    }

    /**
     * يحفظ مادة كما فُتحت الآن.
     *
     * @param  array<string, mixed>  $data
     */
    protected function savePart(User $by, string $part, array $data): TestResponse
    {
        return $this->on($by)->postJson($this->to('draft.save'), $data + ['part' => $part, 'loaded' => $this->loaded($part), 'step' => 'drafting']);
    }

    protected function loaded(string $part): string
    {
        return Document::fingerprint(Document::part($this->contract()->current()->document, $part) ?? []);
    }

    protected function unit(string $unit): ?string
    {
        return Document::unit($this->contract()->current()->document, $unit);
    }

    /** يعبئ ما يبقى فارغًا في الملحق الرابع كما يفعل من يصوغ العقد. */
    protected function complete(string $text = 'لا يوجد'): void
    {
        $version = $this->contract()->current();
        $document = $version->document;

        foreach (Document::units($document) as $unit => $value) {
            if ($unit !== 'parties.b1' && Document::isBlank($value)) {
                $document = Document::write($document, $unit, preg_replace('/\.{8,}/', $text, $value));
            }
        }

        $version->update(['document' => $document]);
    }

    /**
     * @param  array<string, mixed>  $with
     */
    protected function approve(User $by, array $with = []): TestResponse
    {
        $contract = $this->contract();

        return $this->on($by)->post($this->to('review'), $with + ['intent' => 'approve', 'version' => $contract->current()->id, 'step' => $contract->step]);
    }

    protected function note(User $by, array $changes = []): TestResponse
    {
        $contract = $this->contract();
        $text = Document::unit($contract->current()->document, 'a1.b1');

        return $this->on($by)->postJson($this->to('notes.store'), $changes + [
            'version' => $contract->current()->id, 'kind' => 'note', 'body' => 'ملاحظة تجريبية', 'segments' => [['u' => 'a1.b1', 'a' => 0, 'b' => min(6, mb_strlen($text))]],
        ]);
    }

    protected function sendNotes(User $by): TestResponse
    {
        return $this->approve($by, ['intent' => 'notes']);
    }

    protected function strokes(): string
    {
        $line = fn (int $y): array => array_map(fn (int $i): array => [20 + $i * 15.55, $y + ($i % 3) * 9], range(0, 20));

        return json_encode(['w' => 420, 'h' => 170, 'width' => 4, 'lines' => [$line(50), $line(100)]]);
    }

    protected function drawn(User $by): TestResponse
    {
        $contract = $this->contract();

        return $this->on($by)->post($this->to('sign.store'), ['step' => $contract->step, 'version' => $contract->shared_version_id, 'seal' => ClientSeal::mark($contract), 'consent' => '1', 'strokes' => $this->strokes()]);
    }

    protected function sign(User $by): TestResponse
    {
        $this->travel(2)->minutes();
        $this->drawn($by)->assertRedirect($this->to('code'));

        return $this->post($this->to('code.confirm'), $this->boxes($this->sentCode()));
    }

    /** المفوّض بالتوقيع بعد تفعيل حسابه. */
    protected function signer(): User
    {
        $user = User::where('email', 'signer@example.sa')->sole();
        $user->forceFill(['status' => UserStatus::Active, 'activated_at' => now()])->save();

        return $user;
    }

    /**
     * @return list<string>
     */
    protected function logged(): array
    {
        return $this->project->events()->where('type', 'like', 'contract%')->orderBy('id')->pluck('type')->all();
    }

    protected function assertNoArabic(string $html, string $key): void
    {
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', strip_tags(preg_replace('~<style.*?</style>~s', '', $html)), $key);
    }
}
