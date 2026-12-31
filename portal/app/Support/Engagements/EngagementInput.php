<?php

namespace App\Support\Engagements;

use App\Models\Engagement;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Support\CompanyEmail;
use App\Support\Pdf\Characters;
use App\Support\Pdf\Typesetter;
use App\Support\Projects\WorkingDays;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * حقول نموذج العقد: كيف تُقرأ وتُفحص وتُحفظ. الحفظ يقبل النقص ولا يقبل الخطأ، والإرسال يطلب
 * الناقص من EngagementGaps. المبالغ تُحفظ بالهللات.
 */
class EngagementInput
{
    public const LOCALES = ['ar', 'en'];

    public const PARTIES = ['person', 'company'];

    public const TERMS = ['review', 'fix', 'pay', 'cure', 'conf', 'rate', 'cap', 'notice', 'amicable'];

    /** النصوص المفردة وأقصى طول لكل منها. */
    private const TEXTS = [
        'name' => 200, 'name_en' => 200, 'id_number' => 60, 'address' => 300, 'phone' => 20, 'email' => 255, 'rep_name' => 100, 'rep_title' => 100,
        'service' => 120, 'datakinds' => 500, 'datasubjects' => 500, 'aitools' => 500,
    ];

    /** الجداول وخاناتها. */
    private const ROWS = [
        'services' => ['name' => 300, 'about' => 2000],
        'deliverables' => ['name' => 500, 'due' => 200, 'criteria' => 1000],
        'payments' => ['name' => 200, 'amount' => 20, 'due' => 500],
    ];

    /** قوائم يُكتب كل بند منها في سطر. */
    private const LISTS = ['given', 'excluded', 'special'];

    private const MAX_ROWS = 40;

    private const MAX_LINE = 1000;

    private const PROOF_TYPES = 'pdf,png,jpg,jpeg';

    /**
     * يقرأ النموذج ويفحصه، ويعيد ما يُحفظ. الخطأ في حقل يعيد المستخدم إليه برسالته.
     *
     * @return array<string, mixed>
     */
    public static function read(Request $request, Project $project): array
    {
        $data = self::shape($request->except('proof'), $project);
        Validator::make($data + ['proof' => $request->file('proof')], self::rules($data['party']), self::messages(), self::attributes())->validate();

        return EngagementDefaults::translated(self::clean($data), $project);
    }

    /**
     * ما يُعرض في النموذج: المحفوظ، أو المقترح لعقد جديد. المبلغ فيه بالريال كما يُكتب.
     *
     * @return array<string, mixed>
     */
    public static function form(Project $project, ?Engagement $engagement = null, ?string $locale = null): array
    {
        $input = $engagement === null ? EngagementDefaults::of($project, $locale ?? app()->getLocale()) : $engagement->input;
        $total = array_sum(array_column($input['payments'], 'amount'));
        $input['payments'] = array_map(fn (array $row): array => ['amount' => self::riyals($row['amount'])] + $row, $input['payments']);

        return [
            'support' => $input['support_months'] === null ? 'no' : 'yes', 'value' => $total === 0 ? '' : self::riyals($total),
            'id_checked' => self::isChecked($input),
        ] + $input;
    }

    /**
     * ما كتبه المستخدم قبل خطأ في حقل، بشكل form نفسه، فلا يضيع منه شيء.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public static function typed(array $raw, Project $project): array
    {
        return self::shape($raw, $project);
    }

    /**
     * تأكيد مطابقة الرقم يخص الرقم الذي طوبق. فإن تغير الرقم لزم تأكيد جديد.
     *
     * @param  array<string, mixed>  $input
     */
    public static function isChecked(array $input): bool
    {
        return is_array($input['id_checked'] ?? null) && $input['id_number'] !== '' && $input['id_checked']['number'] === $input['id_number'];
    }

    /**
     * ما ينقص العقد قبل إرساله، بكلام مفهوم وبترتيب النموذج. فارغة: العقد جاهز.
     *
     * @return list<array{section: string, field: string, text: string}>
     */
    public static function missing(Engagement $engagement): array
    {
        return EngagementGaps::of($engagement);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(string $party = 'person'): array
    {
        $text = ['nullable', 'string', self::drawable()];
        $rules = [
            'party' => ['required', 'in:'.implode(',', self::PARTIES)],
            'locale' => ['required', 'in:'.implode(',', self::LOCALES)],
            'proof' => ['nullable', 'file', 'max:20480', 'mimes:'.self::PROOF_TYPES, 'extensions:'.self::PROOF_TYPES],
        ];

        foreach (self::TEXTS as $field => $max) {
            $rules[$field] = [...$text, 'max:'.$max];
        }

        foreach (self::ROWS as $table => $cells) {
            $rules[$table] = ['array', 'max:'.self::MAX_ROWS];

            foreach ($cells as $cell => $max) {
                $rules["$table.*.$cell"] = [...$text, 'max:'.$max];
            }
        }

        foreach (self::LISTS as $list) {
            $rules += [$list => ['array', 'max:'.self::MAX_ROWS], $list.'.*' => [...$text, 'max:'.self::MAX_LINE]];
        }

        $rules['phone'] = ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{8,19}$/'];
        $rules['email'] = ['nullable', ...array_slice(CompanyEmail::signInRules(), 1), self::usable()];
        $rules['payments.*.amount'] = $rules['value'] = ['nullable', 'string', 'regex:/^\d{1,8}(\.\d{1,2})?$/D'];
        $party === 'person' && $rules['id_number'][] = self::identity();

        // ترتيبها ترتيب النموذج، فأول خطأ يُذكر هو أول خطأ في الصفحة.
        return $rules + [
            'starts_on' => ['nullable', 'date_format:Y-m-d', 'after:2020-01-01', 'before:2100-01-01'],
            'days' => ['nullable', 'integer', 'between:1,400'],
            'support' => ['required', 'in:yes,no'],
            'support_months' => ['nullable', 'required_if:support,yes', 'integer', 'between:1,60'],
            'terms.*' => [...$text, 'max:120'],
        ];
    }

    /**
     * أعمدة العقد التي تُنقل من حقوله، لتُقرأ في القوائم بلا فك التشفير.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function columns(array $input): array
    {
        return [
            'locale' => $input['locale'], 'party' => $input['party'], 'name' => $input['name'] ?: null, 'name_en' => $input['name_en'] ?: null,
            'email' => $input['email'] ?: null, 'phone' => $input['phone'] ?: null, 'service' => $input['service'] ?: null,
            'starts_on' => $input['starts_on'], 'days' => $input['days'], 'support_months' => $input['support_months'],
            'ends_on' => self::endsOn($input['starts_on'], $input['days'], $input['support_months']),
            'amount_halalas' => array_sum(array_column($input['payments'], 'amount')), 'input' => $input,
        ];
    }

    /** آخر يوم عمل في التنفيذ، وبعده مدة الدعم إن شملها العقد. */
    public static function endsOn(?string $start, ?int $days, ?int $months): ?CarbonImmutable
    {
        return $start === null || $days === null ? null
            : collect(WorkingDays::from(CarbonImmutable::parse($start), $days))->last()->addMonthsNoOverflow($months ?? 0);
    }

    /** اسم مقدم الخدمة بلغة العقد، أو لا شيء إن لم يُكتب بها. */
    public static function name(array $input, string $locale): ?string
    {
        $latin = fn (string $name): string => preg_match('/\p{Arabic}/u', $name) === 1 ? '' : $name;

        return ($locale === 'en' ? $latin($input['name_en']) ?: $latin($input['name']) : $input['name']) ?: null;
    }

    /** المبلغ بالريال كما يُكتب في الحقل. */
    private static function riyals(?int $halalas): string
    {
        return $halalas === null ? '' : number_format($halalas / 100, $halalas % 100 === 0 ? 0 : 2, '.', '');
    }

    /**
     * يعيد كل حقل إلى نوعه مهما أرسل المتصفح، بالأرقام اللاتينية وبلا علامات خفية.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private static function shape(array $raw, Project $project): array
    {
        $data = ['party' => self::plain($raw['party'] ?? 'person'), 'locale' => self::plain($raw['locale'] ?? 'ar')];

        foreach (array_keys(self::TEXTS) as $field) {
            $data[$field] = self::plain($raw[$field] ?? null);
        }

        foreach (['starts_on', 'days', 'support_months'] as $field) {
            $value = self::plain($raw[$field] ?? null);
            $data[$field] = $value === '' ? null : $value;
        }

        $support = self::plain($raw['support'] ?? null);
        $data['support'] = $support !== '' ? $support : ($data['support_months'] === null ? 'no' : 'yes');
        $data['support_months'] = $data['support'] === 'no' ? null : $data['support_months'];
        $data['id_checked'] = self::plain($raw['id_checked'] ?? null) === '1';

        foreach (self::ROWS as $table => $cells) {
            $rows = array_filter(array_values((array) ($raw[$table] ?? [])), 'is_array');
            $data[$table] = array_map(fn (array $row): array => array_map(fn (string $cell): string => self::plain($row[$cell] ?? null), self::keys($cells)), $rows);
        }

        foreach (self::LISTS as $list) {
            $data[$list] = self::lines($raw[$list] ?? null);
        }

        $terms = (array) ($raw['terms'] ?? []);
        $data['terms'] = array_map(fn (string $term): string => self::plain($terms[$term] ?? null), array_combine(self::TERMS, self::TERMS));
        $data['payments'] = array_map(fn (array $row): array => ['amount' => self::figure($row['amount'])] + $row, $data['payments']);
        $data['value'] = self::figure(self::plain($raw['value'] ?? null));
        // رقم الهوية يُنسخ أحيانًا بمسافات بين خاناته.
        $data['id_number'] = $data['party'] === 'company' ? $data['id_number'] : preg_replace('/\s+/u', '', $data['id_number']);
        $data['tasks'] = self::tasks($raw['tasks'] ?? null, $project);

        return $data;
    }

    /**
     * ما يُحفظ بعد الفحص: بلا صفوف فارغة، والمبالغ بالهللات، وما لا يخص الفرد لا يبقى معه.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function clean(array $data): array
    {
        foreach (array_keys(self::ROWS) as $table) {
            $data[$table] = array_values(array_filter($data[$table], fn (array $row): bool => implode('', $row) !== ''));
        }

        $data['payments'] = self::paid($data);
        $data['email'] = mb_strtolower($data['email']);
        $data['days'] = $data['days'] === null ? null : (int) $data['days'];
        $data['support_months'] = $data['support_months'] === null ? null : (int) $data['support_months'];

        // ما استُنتج من السؤالين محفوظ في مدة الدعم ومبالغ الدفعات.
        unset($data['support'], $data['value']);

        return $data['party'] === 'company' ? $data : array_replace($data, ['rep_name' => '', 'rep_title' => '']);
    }

    /**
     * الدفعات بالهللات. القيمة المكتوبة لعقد التنفيذ توزَّع عليها ما لم تُعدَّل مبالغها.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{name: string, amount: ?int, due: string}>
     */
    private static function paid(array $data): array
    {
        $halalas = fn (string $riyals): ?int => $riyals === '' ? null : (int) round((float) $riyals * 100);
        $amounts = array_map(fn (array $row): ?int => $halalas($row['amount']), $data['payments']);
        $value = $data['support'] === 'no' ? $halalas($data['value']) : null;

        if ($value !== null && $value !== array_sum($amounts)) {
            $amounts = PaymentShares::fill($amounts, $value) ?? throw ValidationException::withMessages(['value' => __('engagements.server.invalid.value')]);
        }

        return array_map(fn (array $row, ?int $amount): array => ['amount' => $amount] + $row, $data['payments'], $amounts);
    }

    /** المبلغ كما كُتب، بلا فواصل ولا مسافات ولا شعار الريال. */
    private static function figure(string $text): string
    {
        return preg_replace('/[\s,\x{20C1}\x{200F}]+/u', '', $text);
    }

    /**
     * أسطر القائمة، من مربع نص واحد أو من حقول متتالية.
     *
     * @return list<string>
     */
    private static function lines(mixed $value): array
    {
        $lines = is_array($value) ? array_map(self::plain(...), $value) : explode("\n", self::plain($value));

        return array_values(array_filter(array_map(trim(...), $lines), fn (string $line): bool => $line !== ''));
    }

    /**
     * مهام من خطة المشروع نفسه وحده، بترتيب الخطة.
     *
     * @return list<int>
     */
    private static function tasks(mixed $value, Project $project): array
    {
        $ids = array_filter((array) $value, fn (mixed $id): bool => is_int($id) || (is_string($id) && ctype_digit($id)));

        return $ids === [] ? [] : $project->tasks()->whereIn('id', $ids)->orderBy('id')->get()->map(fn (ProjectTask $task): int => $task->id)->all();
    }

    private static function plain(mixed $value): string
    {
        return is_scalar($value) ? trim(Characters::clean((string) $value)) : '';
    }

    /**
     * @param  array<string, int>  $cells
     * @return array<string, string>
     */
    private static function keys(array $cells): array
    {
        return array_combine(array_keys($cells), array_keys($cells));
    }

    /** يُعرف هنا ما لا يستطيع ملف العقد رسمه، لا عند توقيعه. */
    private static function drawable(): Closure
    {
        return function (string $field, mixed $value, Closure $fail): void {
            is_string($value) && Typesetter::unsupported($value) !== [] && $fail(__('engagements.server.invalid.characters'));
        };
    }

    private static function identity(): Closure
    {
        return function (string $field, mixed $value, Closure $fail): void {
            blank($value) || IdentityNumber::valid((string) $value) || $fail(__('engagements.server.invalid.id_number'));
        };
    }

    private static function usable(): Closure
    {
        return function (string $field, mixed $value, Closure $fail): void {
            $refusal = EngagementAccounts::refusal((string) $value);
            $refusal === null || $fail(__('engagements.server.invalid.email_'.$refusal));
        };
    }

    /**
     * @return array<string, string|array<string, string>>
     */
    private static function messages(): array
    {
        return [
            'email.max' => __('engagements.server.invalid.email'), 'email.regex' => __('engagements.server.invalid.email'),
            'phone.*' => __('engagements.server.invalid.phone'), 'proof.*' => __('engagements.server.invalid.proof'),
            'payments.*.amount.regex' => __('engagements.server.invalid.amount'), 'value.regex' => __('engagements.server.invalid.amount'), 'starts_on.*' => __('engagements.server.invalid.date'),
            'days.*' => __('engagements.server.invalid.days'), 'support_months.*' => __('engagements.server.invalid.support_months'),
            'max' => ['string' => __('engagements.server.invalid.long'), 'array' => __('engagements.server.invalid.rows')],
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function attributes(): array
    {
        return __('engagements.server.fields');
    }
}
