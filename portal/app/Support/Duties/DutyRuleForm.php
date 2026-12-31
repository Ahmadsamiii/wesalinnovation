<?php

namespace App\Support\Duties;

use App\Enums\DutyFrequency;
use App\Enums\DutyKind;
use App\Enums\DutyOwner;
use App\Models\DutyRule;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** نموذج قاعدة الالتزام: ما يُقبل منه، وما يتحول إلى حقول القاعدة. */
final class DutyRuleForm
{
    private const NO_ARABIC = 'not_regex:/\p{Arabic}/u';

    /** تغيير أي منها يلغي تأكيد مراجعة المختص، فتُراجع القاعدة من جديد. */
    private const REVIEWED_FIELDS = ['authority', 'authority_en', 'owner', 'frequency', 'due_kind', 'anchor', 'due_day', 'offset_months', 'offset_days', 'needs'];

    /**
     * @return array<string, mixed>
     */
    public static function rules(?DutyRule $rule): array
    {
        $anchors = array_keys(config('duties.facts'));
        $answers = array_keys(array_filter(config('duties.facts'), fn (string $type): bool => $type === 'yes_no'));

        return [
            'code' => $rule === null ? ['required', 'regex:/^[a-z][a-z0-9_]{1,38}$/', Rule::unique('duty_rules', 'code')] : ['prohibited'],
            'name' => ['required', 'string', 'max:255'], 'name_en' => ['required', 'string', 'max:255', self::NO_ARABIC],
            'authority' => ['required', 'string', 'max:255'], 'authority_en' => ['required', 'string', 'max:255', self::NO_ARABIC],
            'kind' => ['required', Rule::enum(DutyKind::class)], 'owner' => ['required', Rule::enum(DutyOwner::class)],
            'frequency' => ['required', Rule::enum(DutyFrequency::class)],
            'due_kind' => ['nullable', Rule::in(['month_day', 'year_anchor', 'event_days'])],
            'anchor' => ['nullable', Rule::in($anchors)], 'due_day' => ['nullable', 'integer', 'between:1,31'],
            'offset_months' => ['nullable', 'integer', 'between:-36,36'], 'offset_days' => ['nullable', 'integer', 'between:-366,366'],
            'needs' => ['nullable', Rule::in($answers)],
            'steps' => ['required', 'string', 'max:2000'], 'steps_en' => ['required', 'string', 'max:2000', self::NO_ARABIC],
            'active' => ['nullable', 'boolean'],
        ];
    }

    /** ما لا تحققه قاعدة واحدة: الخطوات بعدد واحد، وطريقة الموعد تناسب التكرار وتكتمل بياناتها. */
    public static function check(Validator $validator, Request $request): void
    {
        $validator->after(function (Validator $validator) use ($request): void {
            $data = $request->all();
            $fail = fn (string $field, string $key) => $validator->errors()->add($field, __('duties.rule.'.$key));

            if (count(self::lines($data['steps'] ?? '')) !== count(self::lines($data['steps_en'] ?? ''))) {
                $fail('steps_en', 'steps_mismatch');
            }

            self::checkDue($data, $fail);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function checkDue(array $data, callable $fail): void
    {
        $kind = $data['due_kind'] ?? '';
        $anchor = $data['anchor'] ?? '';
        $needed = ['monthly' => 'month_day', 'yearly' => 'year_anchor'][$data['frequency'] ?? ''] ?? null;

        match (true) {
            $kind === '' => null,
            ($kind === 'event_days' ? ($data['frequency'] ?? '') !== 'event' : $needed !== $kind) => $fail('due_kind', 'needs_due'),
            $kind === 'year_anchor' && ! in_array(DutyFacts::type($anchor), ['date'], true) => $fail('anchor', 'needs_anchor'),
            $kind === 'month_day' && $anchor !== '' && $anchor !== 'payroll_day' => $fail('anchor', 'needs_anchor'),
            $kind === 'month_day' && $anchor === '' && ($data['due_day'] ?? '') === '' => $fail('due_day', 'needs_day'),
            default => null,
        };
    }

    /**
     * حقول القاعدة من النموذج بعد التحقق.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function attributes(array $data): array
    {
        $kind = ($data['due_kind'] ?? '') ?: null;
        $arabic = self::lines($data['steps']);
        $english = self::lines($data['steps_en']);

        return [
            'name' => trim($data['name']), 'name_en' => trim($data['name_en']), 'authority' => trim($data['authority']), 'authority_en' => trim($data['authority_en']),
            'kind' => $data['kind'], 'owner' => $data['owner'], 'frequency' => $data['frequency'],
            'steps' => array_map(fn (string $ar, string $en): array => ['ar' => $ar, 'en' => $en], $arabic, $english),
            'due_kind' => $kind,
            'anchor' => $kind === null || $kind === 'event_days' ? null : (($data['anchor'] ?? '') ?: null),
            'due_day' => $kind === 'month_day' && ($data['anchor'] ?? '') === '' ? (int) $data['due_day'] : null,
            'offset_months' => $kind === null ? 0 : (int) ($data['offset_months'] ?? 0), 'offset_days' => $kind === null ? 0 : (int) ($data['offset_days'] ?? 0),
            'needs' => ($data['needs'] ?? '') ?: null, 'active' => (bool) ($data['active'] ?? false),
        ];
    }

    /** هل تغيّر ما يلزم أن يراجعه المختص من جديد؟ */
    public static function changesReviewed(DutyRule $rule, array $attributes): bool
    {
        return array_any(self::REVIEWED_FIELDS, fn (string $field): bool => (string) ($rule->{$field} instanceof \BackedEnum ? $rule->{$field}->value : $rule->{$field}) !== (string) ($attributes[$field] ?? ''));
    }

    /**
     * @return list<string>
     */
    public static function lines(string $text): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/\R/u', $text) ?: []), fn (string $line): bool => $line !== ''));
    }

    /** الخطوات كما تُعرض في الحقل: سطر لكل خطوة. */
    public static function text(DutyRule $rule, string $locale): string
    {
        return implode("\n", array_map(fn (array $step): string => $step[$locale], $rule->steps));
    }
}
