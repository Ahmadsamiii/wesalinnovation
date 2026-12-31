<?php

namespace Tests\Feature\Duties;

use App\Models\DutyOccurrence;
use App\Support\Duties\DutyFacts;
use App\Support\Duties\DutyPlanner;

/** المواعيد تُحسب من بيانات الشركة وحدها، ولا يُخترع منها شيء. */
class DutyPlannerTest extends DutiesTestCase
{
    public function test_the_company_facts_start_empty_and_no_due_date_exists(): void
    {
        $this->assertSame([], DutyFacts::all());
        $this->assertGreaterThan(30, $this->rule('zakat')->newQuery()->count());

        DutyPlanner::sync();

        $this->assertSame(0, DutyOccurrence::count());
    }

    public function test_the_screens_show_the_empty_state_until_the_facts_are_entered(): void
    {
        $people = $this->people();

        foreach ([$this->admin, $people['accountant']] as $person) {
            $this->signedIn($person);

            foreach (['duties.index', 'duties.calendar'] as $name) {
                $this->get(route($name))->assertOk()->assertSee(__('duties.none.title'))->assertDontSee('duty-list', false);
            }
        }

        $this->signedIn($this->admin)->get(route('duties.index'))->assertSee(route('admin.duties'), false);
        $this->signedIn($people['accountant'])->get(route('duties.index'))->assertSee(__('duties.none.wait'))->assertDontSee(route('admin.duties'), false);
    }

    public function test_a_rule_waits_for_every_fact_it_needs(): void
    {
        $this->facts(['fiscal_year_end' => '2026-12-31']);

        $this->assertSame(1, DutyOccurrence::whereIn('duty_rule_id', [$this->rule('zakat')->id])->count());
        $this->assertSame(0, $this->rule('registration')->occurrences()->count());
        $this->assertSame(0, $this->rule('insurance')->occurrences()->count());
        $this->assertSame(0, $this->rule('withholding')->occurrences()->count());
        $this->assertSame(0, $this->rule('assembly')->occurrences()->count());
    }

    public function test_dates_follow_the_rule_and_the_facts(): void
    {
        $this->companyFacts();
        $due = fn (string $code): array => $this->rule($code)->occurrences()->orderBy('due_on')->get()->map(fn (DutyOccurrence $o): string => $o->period.' '.$o->due_on->toDateString())->all();

        // الزكاة بعد نهاية السنة المالية بأربعة أشهر، والقوائم والجمعية بستة.
        $this->assertSame(['2026 2027-04-30'], $due('zakat'));
        $this->assertSame(['2026 2027-06-30'], $due('statements'));
        $this->assertSame(['2026 2027-06-30'], $due('assembly'));
        // ذكرى القيد.
        $this->assertSame(['2027 2027-03-15'], $due('registration'));
        // يوم 10 من الشهر التالي للفترة، ولا موعد مضى.
        $this->assertSame('2026-12 2027-01-10', $due('withholding')[0]);
        $this->assertSame('2026-12 2027-01-15', $due('insurance')[0]);
        // يوم الرواتب نفسه من شهر الفترة بإزاحة شهر.
        $this->assertSame('2027-01 2027-01-27', $due('wages')[0]);
    }

    public function test_nothing_in_the_past_is_created_so_no_false_lateness_appears(): void
    {
        $this->companyFacts();

        $this->assertSame(0, DutyOccurrence::whereDate('due_on', '<', '2027-01-03')->count());
        $this->assertSame([], DutyOccurrence::all()->filter(fn (DutyOccurrence $o): bool => $o->state(now('Asia/Riyadh')->toImmutable()) === 'late')->all());
    }

    public function test_a_rule_without_a_due_date_rule_makes_no_occurrence(): void
    {
        $this->companyFacts();

        foreach (['staff_statement', 'partners_report', 'vat', 'income_tax'] as $code) {
            $this->assertSame(0, $this->rule($code)->occurrences()->count(), $code);
        }
    }

    public function test_the_day_is_clamped_to_the_length_of_the_month(): void
    {
        $this->facts(['payroll_day' => '31', 'has_employees' => 'yes']);

        $this->assertSame(['2027-01-31', '2027-02-28', '2027-03-31'], $this->rule('wages')->occurrences()->orderBy('due_on')->limit(3)->get()
            ->map(fn (DutyOccurrence $o): string => $o->due_on->toDateString())->all());
    }

    public function test_changing_the_facts_moves_open_dates_and_drops_untouched_ones(): void
    {
        $this->companyFacts();
        $zakat = $this->duty('zakat');
        $worked = $this->duty('assembly');
        $worked->update(['note' => 'قيد المتابعة']);

        $this->facts(['fiscal_year_end' => '2026-06-30', 'registration_date' => '2026-03-15', 'payroll_day' => '27', 'has_employees' => 'yes', 'pays_abroad' => 'yes', 'many_partners' => '']);

        // سنة 2026 صارت موعدها مضى فلا يُحسب، وحل محلها موعد 2027 (30 يونيو وأربعة أشهر). والجمعية لم تعد تسري لكن عليها ملاحظة فتبقى.
        $this->assertNull($zakat->fresh());
        $this->assertSame(['2027 2027-10-30'], $this->rule('zakat')->occurrences()->get()->map(fn (DutyOccurrence $o): string => $o->period.' '.$o->due_on->toDateString())->all());
        $this->assertSame(0, $this->rule('assembly')->occurrences()->where('id', '!=', $worked->id)->count());
        $this->assertNotNull($worked->fresh());
    }

    public function test_the_sync_is_repeatable(): void
    {
        $this->companyFacts();
        $count = DutyOccurrence::count();

        DutyPlanner::sync();
        DutyPlanner::sync();

        $this->assertSame($count, DutyOccurrence::count());
    }
}
