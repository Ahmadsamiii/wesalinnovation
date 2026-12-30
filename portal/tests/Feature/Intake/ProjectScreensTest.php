<?php

namespace Tests\Feature\Intake;

use App\Enums\UserStatus;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\User;
use App\Support\SideNav;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/** القائمة الجانبية وبطاقات تبويبات المشروع: ما يظهر لكل دور، وترتيبه. */
class ProjectScreensTest extends IntakeTestCase
{
    private Project $project;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $gate = ['code' => 'G1', 'name' => 'نقطة', 'name_en' => 'Point', 'day' => 1, 'phase' => null, 'criteria' => 'معيار', 'criteria_en' => 'Criteria'];
        $this->offer(['gates' => [$gate], 'payments' => [['amount_sar' => 300, 'condition' => 'بعد النقطة', 'condition_en' => 'After it', 'gate' => 'G1']]]);
        $this->deliver($this->payload())->assertCreated();
        $this->project = Project::sole();
        $this->owner = User::where('email', 'owner@example.org')->sole();
        $this->owner->forceFill(['status' => UserStatus::Active, 'password' => 'a-test-password'])->save();
    }

    private function tab(User $user, string $tab): TestResponse
    {
        return $this->signedIn($user)->get(route('projects.'.$tab, $this->project))->assertOk();
    }

    /** @return array<string, array{string}> */
    public static function tabs(): array
    {
        return ['show' => ['show'], 'roadmap' => ['roadmap'], 'deliverables' => ['deliverables'], 'approvals' => ['approvals'], 'needs' => ['needs'], 'files' => ['files'], 'people' => ['people']];
    }

    #[DataProvider('tabs')]
    public function test_the_side_menu_marks_the_open_tab_once(string $tab): void
    {
        foreach ([$this->owner, $this->manager] as $user) {
            $page = $this->tab($user, $tab)->assertSee('id="page-title"', false)->getContent();
            $this->assertSame(1, substr_count(strstr($page, '</aside>', true), 'aria-current="page"'));
            $this->assertMatchesRegularExpression('#href="'.preg_quote(route('projects.'.$tab, $this->project), '#').'"[^>]*aria-current="page"#', $page);
        }
    }

    public function test_the_menu_hides_what_the_role_cannot_open(): void
    {
        $labels = fn (string $role): array => array_column(SideNav::project($this->project, $role, 'show')[0]['items'], 'label');

        $this->assertContains(__('projects.tabs.people'), $labels('owner'));
        $this->assertNotContains(__('projects.tabs.people'), $labels('viewer'));
        $this->assertTrue($this->project->is(SideNav::onlyProject($this->owner)));
        $this->assertNull(SideNav::onlyProject($this->manager));
        $this->assertSame([__('portal.brand')], array_column(array_slice(SideNav::home($this->manager), 0, 1), 'title'));
    }

    public function test_only_the_manager_records_payments_and_adds_files(): void
    {
        $this->project->payments()->update(['status' => 'due']);

        $this->tab($this->manager, 'files')->assertSee(__('projects.payment.mark'))->assertSee(__('projects.files.add'));
        $this->tab($this->owner, 'files')->assertDontSee(__('projects.payment.mark'))->assertDontSee(__('projects.files.add'));
    }

    public function test_sections_with_files_come_before_empty_ones(): void
    {
        $this->file(['category' => 'minutes', 'original_name' => 'minutes.docx']);

        $this->tab($this->owner, 'files')->assertSeeInOrder(['id="files-minutes"', 'id="files-contract"', 'id="files-offer"'], false)
            ->assertSee('DOCX');
    }

    public function test_what_is_still_needed_comes_first(): void
    {
        $first = $this->project->needs()->orderBy('position')->firstOrFail();
        $second = $this->project->needs()->create(['position' => 99, 'name' => 'مطلوب ثانٍ', 'name_en' => 'Second need']);

        $first->update(['done_at' => now()]);
        $this->tab($this->owner, 'needs')->assertSeeInOrder([$second->name, $first->name]);
    }

    public function test_file_names_and_sizes_read_well(): void
    {
        $contract = $this->file(['category' => 'contract', 'original_name' => 'العقد الموقّع WI-C-2027-0003.pdf', 'size' => 2097152]);

        $this->assertSame('PDF', $contract->kind());
        $this->assertSame(__('projects.files.size.mb', ['n' => '2.0']), $contract->sizeText());
        app()->setLocale('en');
        $this->assertSame('Signed contract WI-C-2027-0003.pdf', str_replace("\u{2060}", '', $contract->displayName()));
        $this->assertSame('200 KB', $this->file(['original_name' => 'x', 'size' => 204800])->sizeText());
        $this->assertSame('...', $this->file(['original_name' => 'x'])->kind());
    }

    /** @param  array<string, mixed>  $with */
    private function file(array $with): ProjectFile
    {
        return $this->project->files()->create($with + ['category' => 'report', 'uploaded_by' => $this->manager->id, 'version' => 1, 'path' => 'x', 'size' => 10]);
    }
}
