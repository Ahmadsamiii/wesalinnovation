<?php

namespace Tests\Feature\Duties;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\DutyFact;
use App\Models\DutyOccurrence;
use App\Models\DutyRule;
use App\Support\Duties\DutyFacts;
use App\Support\Duties\DutySeed;

/** بيانات الشركة وقواعد الالتزامات ومراجعة المختص: لمدير النظام وحده. */
class DutySettingsTest extends DutiesTestCase
{
    /**
     * @return array<string, string>
     */
    private function form(array $changes = []): array
    {
        return $changes + [
            'name' => 'التزام جديد', 'name_en' => 'New duty', 'authority' => 'جهة', 'authority_en' => 'Authority', 'kind' => 'finance', 'owner' => 'accountant',
            'frequency' => 'yearly', 'due_kind' => 'year_anchor', 'anchor' => 'fiscal_year_end', 'due_day' => '', 'offset_months' => '2', 'offset_days' => '0', 'needs' => '',
            'steps' => "الأولى\nالثانية", 'steps_en' => "First\nSecond", 'active' => '1',
        ];
    }

    public function test_the_first_rules_are_seeded_unreviewed_and_carry_no_facts(): void
    {
        $this->assertSame(0, DutyFact::whereNotNull('value')->count());
        $this->assertGreaterThan(30, DutyRule::count());
        $this->assertSame(0, DutyRule::whereNotNull('reviewed_on')->count());

        foreach (DutyRule::all() as $rule) {
            $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $rule->name_en.$rule->authority_en.json_encode(array_column($rule->steps, 'en')), $rule->code);
            $this->assertSame(count($rule->steps), count(array_filter(array_column($rule->steps, 'en'))), $rule->code);
        }
    }

    public function test_seeding_again_adds_nothing_and_keeps_the_admins_edits(): void
    {
        $this->rule('zakat')->update(['authority' => 'جهة عدّلها المدير', 'offset_months' => 5]);

        $this->assertSame(0, DutySeed::run());
        $this->assertSame('جهة عدّلها المدير', $this->rule('zakat')->authority);
        $this->assertSame(5, $this->rule('zakat')->offset_months);

        $this->rule('wages')->delete();
        $this->assertSame(1, DutySeed::run());
    }

    public function test_saving_the_facts_computes_the_dates_and_logs_names_not_values(): void
    {
        $this->signedIn($this->admin)->post(route('admin.duties.facts'), ['fiscal_year_end' => '2026-12-31', 'payroll_day' => '25', 'has_employees' => 'yes'])
            ->assertRedirect(route('admin.duties'))->assertSessionHas('notice');

        $this->assertEqualsCanonicalizing(['fiscal_year_end' => '2026-12-31', 'payroll_day' => '25', 'has_employees' => 'yes'], DutyFacts::all());
        $this->assertGreaterThan(0, DutyOccurrence::count());
        $log = AuditLog::where('action', AuditAction::DutyFactsSaved)->sole();
        $this->assertEqualsCanonicalizing(['fiscal_year_end', 'payroll_day', 'has_employees'], $log->meta['facts']);
        $this->assertStringNotContainsString('2026-12-31', json_encode($log->meta));

        // حفظ بلا تغيير لا يضيف سجلًا.
        $this->post(route('admin.duties.facts'), ['fiscal_year_end' => '2026-12-31', 'payroll_day' => '25', 'has_employees' => 'yes']);
        $this->assertSame(1, AuditLog::where('action', AuditAction::DutyFactsSaved)->count());
    }

    public function test_clearing_a_fact_removes_its_untouched_dates(): void
    {
        $this->facts(['fiscal_year_end' => '2026-12-31']);
        $this->assertGreaterThan(0, DutyOccurrence::count());

        $this->signedIn($this->admin)->post(route('admin.duties.facts'), ['fiscal_year_end' => ''])->assertRedirect();

        $this->assertSame([], DutyFacts::all());
        $this->assertSame(0, DutyOccurrence::count());
    }

    public function test_bad_facts_are_refused_and_nothing_is_saved(): void
    {
        $this->signedIn($this->admin);

        foreach ([['payroll_day' => '40'], ['payroll_day' => '0'], ['fiscal_year_end' => '31/12/2026'], ['fiscal_year_end' => '2026-02-31'], ['has_employees' => 'maybe'], ['registration_date' => '1900-01-01']] as $bad) {
            $this->post(route('admin.duties.facts'), $bad)->assertRedirect()->assertSessionHas('error');
        }

        $this->assertSame([], DutyFacts::all());
        $this->assertSame(0, AuditLog::where('action', AuditAction::DutyFactsSaved)->count());
    }

    public function test_unknown_facts_are_ignored(): void
    {
        $this->signedIn($this->admin)->post(route('admin.duties.facts'), ['secret_fact' => 'x', 'payroll_day' => '5']);

        $this->assertSame(['payroll_day' => '5'], DutyFacts::all());
        $this->assertNull(DutyFact::find('secret_fact'));
    }

    public function test_a_new_rule_is_created_unreviewed_and_gets_its_dates(): void
    {
        $this->facts(['fiscal_year_end' => '2026-12-31']);
        $this->signedIn($this->admin)->post(route('admin.duties.store'), $this->form(['code' => 'new_duty']))->assertRedirect();

        $rule = $this->rule('new_duty');
        $this->assertNull($rule->reviewed_on);
        $this->assertSame([['ar' => 'الأولى', 'en' => 'First'], ['ar' => 'الثانية', 'en' => 'Second']], $rule->steps);
        $this->assertSame('2027-02-28', $rule->occurrences()->sole()->due_on->toDateString());
        $this->assertSame(1, AuditLog::where('action', AuditAction::DutyRuleSaved)->count());
    }

    public function test_a_rule_form_refuses_what_does_not_fit(): void
    {
        $this->signedIn($this->admin);
        $bad = [
            'english name with arabic' => ['name_en' => 'اسم'],
            'steps count differs' => ['steps_en' => 'First'],
            'code twice' => ['code' => 'zakat'],
            'code with capitals' => ['code' => 'Bad Code'],
            'monthly with a yearly method' => ['frequency' => 'monthly'],
            'yearly based on a yes or no fact' => ['anchor' => 'has_employees'],
            'event method on a yearly rule' => ['due_kind' => 'event_days', 'anchor' => ''],
            'month day with no day' => ['frequency' => 'monthly', 'due_kind' => 'month_day', 'anchor' => '', 'due_day' => ''],
            'day above 31' => ['frequency' => 'monthly', 'due_kind' => 'month_day', 'anchor' => '', 'due_day' => '32'],
            'unknown owner' => ['owner' => 'cleaner'],
            'unknown fact' => ['needs' => 'not_a_fact'],
        ];

        foreach ($bad as $why => $changes) {
            $this->post(route('admin.duties.store'), $this->form($changes + ['code' => 'other_duty']))->assertSessionHasErrors(null, null, $why);
        }

        $this->assertNull(DutyRule::where('code', 'other_duty')->first());
    }

    public function test_changing_what_the_specialist_reviewed_cancels_the_confirmation_and_other_edits_keep_it(): void
    {
        $this->signedIn($this->admin);
        $rule = $this->rule('zakat');
        $this->post(route('admin.duties.review', $rule->id), ['confirm' => 1])->assertRedirect();
        $this->assertSame('2027-01-03', $rule->fresh()->reviewed_on->toDateString());
        $this->assertSame($this->admin->id, $rule->fresh()->reviewed_by);

        $same = $this->form(['name' => 'الإقرار الزكوي المعدل', 'frequency' => 'yearly', 'authority' => $rule->authority, 'authority_en' => $rule->authority_en,
            'due_kind' => 'year_anchor', 'anchor' => 'fiscal_year_end', 'offset_months' => '4', 'owner' => 'accountant', 'needs' => '']);
        $this->post(route('admin.duties.update', $rule->id), $same)->assertRedirect();
        $this->assertNotNull($rule->fresh()->reviewed_on);

        $this->post(route('admin.duties.update', $rule->id), ['offset_months' => '5'] + $same)->assertRedirect();
        $this->assertNull($rule->fresh()->reviewed_on);
        $this->assertNull($rule->fresh()->reviewed_by);
        $this->assertSame(2, AuditLog::where('action', AuditAction::DutyRuleSaved)->count());
    }

    public function test_the_confirmation_can_be_cancelled_and_is_logged(): void
    {
        $this->signedIn($this->admin);
        $rule = $this->rule('zakat');

        $this->post(route('admin.duties.review', $rule->id), ['confirm' => 1]);
        $this->post(route('admin.duties.review', $rule->id), []);

        $this->assertNull($rule->fresh()->reviewed_on);
        $this->assertSame([true, false], AuditLog::where('action', AuditAction::DutyRuleReviewed)->orderBy('id')->get()->map(fn (AuditLog $log): bool => $log->meta['confirmed'])->all());
    }

    public function test_a_stopped_rule_vanishes_from_the_screens(): void
    {
        $this->companyFacts();
        $duty = $this->duty('zakat');
        $this->rule('zakat')->update(['active' => false]);

        $this->signedIn($this->admin)->get(route('duties.index'))->assertDontSee(route('duties.show', $duty->id), false);
        $this->get(route('duties.show', $duty->id))->assertNotFound();
    }
}
