<?php

namespace Tests\Feature\Duties;

use App\Enums\PortalSystem;
use App\Models\RoleBackup;
use App\Models\User;
use App\Support\Duties\DutyAccess;
use Illuminate\Http\UploadedFile;

/** من يرى الالتزامات ومن لا يعرف بوجودها. */
class DutyAccessTest extends DutiesTestCase
{
    public function test_clients_providers_and_other_staff_get_not_found_everywhere(): void
    {
        $this->companyFacts();
        $duty = $this->duty('zakat');
        $others = [$this->client(), $this->client('provider'), User::factory()->create(), $this->holder(PortalSystem::Projects, 'project_manager')];

        foreach ($others as $person) {
            $this->signedIn($person);

            foreach (['duties.index', 'duties.calendar', 'duties.archive'] as $name) {
                $this->get(route($name))->assertNotFound();
            }

            $this->get(route('duties.show', $duty->id))->assertNotFound();
            $this->post(route('duties.done', $duty->id))->assertNotFound();
            $this->post(route('duties.proof', $duty->id), ['file' => UploadedFile::fake()->create('a.pdf', 10)])->assertNotFound();
            $this->get(route('admin.duties'))->assertNotFound();
        }
    }

    public function test_the_admin_and_the_ceo_see_every_duty_and_the_owners_see_theirs(): void
    {
        $this->companyFacts();
        $people = $this->people();
        $zakat = $this->duty('zakat');
        $insurance = $this->duty('insurance');
        $assembly = $this->duty('assembly');

        foreach ([$this->admin, $people['ceo']] as $person) {
            $page = $this->signedIn($person)->get(route('duties.index'))->assertOk();
            $page->assertSee(route('duties.show', $zakat->id), false)->assertSee(route('duties.show', $insurance->id), false);
            $this->get(route('duties.show', $assembly->id))->assertOk();
        }

        $this->signedIn($people['accountant'])->get(route('duties.index'))->assertOk()
            ->assertSee(route('duties.show', $zakat->id), false)->assertDontSee(route('duties.show', $insurance->id), false);
        $this->get(route('duties.show', $zakat->id))->assertOk();
        $this->get(route('duties.show', $insurance->id))->assertNotFound();

        $this->signedIn($people['hr'])->get(route('duties.show', $insurance->id))->assertOk();
        $this->get(route('duties.show', $zakat->id))->assertNotFound();
        $this->signedIn($people['legal'])->get(route('duties.show', $this->duty('registration')->id))->assertOk();
        $this->signedIn($people['it'])->get(route('duties.show', $zakat->id))->assertNotFound();
    }

    public function test_the_payroll_role_works_with_human_resources(): void
    {
        $this->companyFacts();
        $payroll = $this->holder(PortalSystem::Hr, 'payroll');

        $this->signedIn($payroll)->get(route('duties.show', $this->duty('wages')->id))->assertOk();
    }

    public function test_a_backup_acts_only_while_the_role_is_vacant(): void
    {
        $this->companyFacts();
        $backup = User::factory()->create();
        RoleBackup::create(['system' => PortalSystem::Finance, 'role' => 'accountant', 'user_id' => $backup->id]);
        $zakat = $this->duty('zakat');

        $this->signedIn($backup)->get(route('duties.show', $zakat->id))->assertOk();

        $this->holder(PortalSystem::Finance, 'accountant');
        $this->signedIn($backup)->get(route('duties.show', $zakat->id))->assertNotFound();
    }

    public function test_a_suspended_holder_sees_nothing(): void
    {
        $this->companyFacts();
        $accountant = $this->holder(PortalSystem::Finance, 'accountant', ['status' => 'suspended']);

        $this->assertFalse(DutyAccess::allows($accountant));
        $this->assertNotSame(200, $this->signedIn($accountant)->get(route('duties.index'))->status());
    }

    public function test_the_settings_are_for_the_system_admin_alone(): void
    {
        $people = $this->people();
        $rule = $this->rule('zakat');

        foreach ($people as $person) {
            $this->signedIn($person)->get(route('admin.duties'))->assertNotFound();
            $this->get(route('admin.duties.rule', $rule->id))->assertNotFound();
            $this->post(route('admin.duties.facts'), ['payroll_day' => '5'])->assertNotFound();
            $this->post(route('admin.duties.review', $rule->id), ['confirm' => 1])->assertNotFound();
        }

        $this->assertNull($rule->fresh()->reviewed_on);
        $this->signedIn($this->admin)->get(route('admin.duties'))->assertOk();
    }

    public function test_the_side_menu_shows_the_duties_to_those_who_have_them(): void
    {
        $people = $this->people();

        $this->signedIn($people['accountant'])->get(route('notices.index'))->assertSee(route('duties.index'), false);
        $this->signedIn($this->client())->get(route('home'))->assertDontSee(route('duties.index'), false);
        $this->signedIn($this->holder(PortalSystem::Projects, 'project_manager'))->get(route('home'))->assertDontSee(route('duties.index'), false);
    }
}
