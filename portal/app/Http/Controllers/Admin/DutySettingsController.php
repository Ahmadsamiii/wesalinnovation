<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\DutyRule;
use App\Support\Audit;
use App\Support\Duties\DutyFacts;
use App\Support\Duties\DutyPlanner;
use App\Support\Duties\DutyRuleForm;
use App\Support\Projects\WorkingDays;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** بيانات الشركة وقواعد الالتزامات النظامية: لمدير النظام وحده. */
class DutySettingsController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.duties', [
            'user' => $request->user(), 'facts' => DutyFacts::all(), 'rules' => DutyRule::query()->orderBy('position')->orderBy('id')->get(),
        ]);
    }

    public function facts(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), $this->factRules(), [], []);

        if ($validator->fails()) {
            return redirect()->route('admin.duties')->withInput()->with('error', __('duties.settings.facts_bad'));
        }

        DutyFacts::save($validator->validated(), $request->user());
        DutyPlanner::sync();

        return redirect()->route('admin.duties')->with('notice', __('duties.settings.facts_saved'));
    }

    public function create(Request $request): View
    {
        return view('admin.duty-rule', ['user' => $request->user(), 'rule' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $rule = DutyRule::create(DutyRuleForm::attributes($data) + ['code' => $data['code'], 'position' => (int) DutyRule::max('position') + 1]);
        Audit::record(AuditAction::DutyRuleSaved, $request->user(), meta: ['code' => $rule->code, 'new' => true]);
        DutyPlanner::sync();

        return redirect()->route('admin.duties.rule', $rule)->with('notice', __('duties.rule.created'));
    }

    public function edit(Request $request, DutyRule $rule): View
    {
        return view('admin.duty-rule', ['user' => $request->user(), 'rule' => $rule->load('reviewer')]);
    }

    public function update(Request $request, DutyRule $rule): RedirectResponse
    {
        $attributes = DutyRuleForm::attributes($this->validated($request, $rule));
        // أي تعديل في الجهة أو الموعد أو المسؤول يلزم أن يراجعه المختص من جديد.
        $reset = $rule->reviewed_on !== null && DutyRuleForm::changesReviewed($rule, $attributes) ? ['reviewed_on' => null, 'reviewed_by' => null] : [];
        $rule->update($attributes + $reset);
        Audit::record(AuditAction::DutyRuleSaved, $request->user(), meta: ['code' => $rule->code]);
        DutyPlanner::sync();

        return redirect()->route('admin.duties.rule', $rule)->with('notice', __('duties.rule.saved'));
    }

    /** يؤكد مدير النظام أن المختص راجع القاعدة، أو يلغي تأكيده. */
    public function review(Request $request, DutyRule $rule): RedirectResponse
    {
        $confirm = $request->boolean('confirm');
        $rule->update($confirm ? ['reviewed_on' => WorkingDays::today(), 'reviewed_by' => $request->user()->id] : ['reviewed_on' => null, 'reviewed_by' => null]);
        Audit::record(AuditAction::DutyRuleReviewed, $request->user(), meta: ['code' => $rule->code, 'confirmed' => $confirm]);

        return redirect()->route('admin.duties.rule', $rule)->with('notice', __($confirm ? 'duties.rule.review_done' : 'duties.rule.review_undone'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?DutyRule $rule): array
    {
        $validator = Validator::make($request->all(), DutyRuleForm::rules($rule), $this->messages());
        DutyRuleForm::check($validator, $request);

        return $validator->validate();
    }

    /**
     * @return array<string, mixed>
     */
    private function factRules(): array
    {
        $rules = [];

        foreach (config('duties.facts') as $key => $type) {
            $rules[$key] = match ($type) {
                'date' => ['nullable', 'date_format:'.DutyFacts::DATE_FORMAT, 'after:1990-01-01', 'before:2100-01-01'],
                'day' => ['nullable', 'integer', 'between:1,31'],
                default => ['nullable', 'in:yes,no'],
            };
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return ['*.not_regex' => __('duties.rule.english_only')];
    }
}
