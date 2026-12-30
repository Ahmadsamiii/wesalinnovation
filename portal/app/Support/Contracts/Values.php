<?php

namespace App\Support\Contracts;

use App\Models\Contract;
use App\Models\ContractDetails;
use App\Models\Project;
use App\Support\Pdf\Typesetter;
use Carbon\CarbonInterface;
use Closure;

/** قيم خانات الصيغة ومصدر كل منها: العرض المعتمد، أو بيانات المشروع، أو بيانات الجهة، أو شرط مقترح. */
class Values
{
    /** تُعبأ عند التوقيع، فلا تُطلب ممن يصوغ العقد. */
    private const LATER = ['no', 'date'];

    private const ORDER = ['project', 'offer', 'approved', 'client', 'creg', 'caddr', 'csign', 'ctitle', 'cauth', 'cmail', 'cphone', 'crep',
        'pm', 'amount', 'amountw', 'days', 'venue', 'edate', 'count', 'sessions', 'attend', 'postpone', 'rounds', 'support', 'hosting', 'response',
        'review', 'pay', 'rate', 'cap', 'liab', 'cure', 'notice', 'conf', 'amicable', 'city'];

    /**
     * @return list<array{key: string, label: string, value: ?string, source: ?string, required: bool, kinds: ?list<string>, raw: ?string}>
     */
    public static function rows(Contract $contract, string $locale): array
    {
        $found = self::known($contract, $locale);
        $terms = config('contracts.terms.'.$locale);
        $used = array_map(fn (array $template): array => Templates::fields($template['document']), array_column(Templates::all($locale), null, 'slug'));
        $rows = [];

        foreach (self::ORDER as $key) {
            $kinds = array_keys(array_filter($used, fn (array $fields): bool => in_array($key, $fields, true)));
            [$source, $value] = $found[$key] ?? (isset($terms[$key]) ? ['proposed', $terms[$key]] : [null, null]);
            // العلامات الخفية تُحذف من نص المادة عند حفظها، فتُحذف من القيمة أيضًا.
            $value = $value === null ? null : PartEditor::plain($value);
            // النسخة الإنجليزية بلا حرف عربي: ما لم تُكتب ترجمته ناقص.
            $raw = $source === 'details' ? $value : null;
            $value = blank($value) || ($locale === 'en' && preg_match('/\p{Arabic}/u', $value) === 1) ? null : $value;
            $rows[] = [
                'key' => $key, 'label' => __('contracts.server.fields.'.$key), 'value' => $value,
                'source' => $value === null ? null : $source, 'required' => true,
                'kinds' => count($kinds) === count($used) ? null : $kinds, 'raw' => $raw,
            ];
        }

        return $rows;
    }

    /**
     * ما يكتبه من يصوغ العقد من قيم: بلغة العقد، وبحروف يرسمها ملفه.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(?string $locale): array
    {
        return ['values' => ['nullable', 'array', 'max:60'], 'values.*' => ['nullable', 'string', 'max:500',
            function (string $field, mixed $value, Closure $fail) use ($locale): void {
                if ($locale === 'en' && preg_match('/\p{Arabic}/u', (string) $value) === 1) {
                    $fail(__('contracts.server.invalid.foreign'));
                } elseif (Typesetter::unsupported((string) $value) !== []) {
                    $fail(__('contracts.server.invalid.characters'));
                }
            }]];
    }

    /**
     * القيم التي يُنشأ بها العقد. يكتب من يصوغه الناقص ويغيّر المقترح، ولا يغيّر ما نُقل من
     * العرض أو من بيانات الجهة. وما بقي ناقصًا خانة فارغة في النص.
     *
     * @param  array<string, ?string>  $written
     * @return array<string, array{value: ?string, source: ?string, raw: ?string}>
     */
    public static function resolve(Contract $contract, string $locale, array $written): array
    {
        $values = [];

        foreach (self::rows($contract, $locale) as $row) {
            $own = self::own((string) ($written[$row['key']] ?? ''));
            $values[$row['key']] = $own === '' || $own === $row['value'] || ! in_array($row['source'], [null, 'proposed'], true)
                ? ['value' => $row['value'], 'source' => $row['source']]
                : ['value' => $own, 'source' => 'written'];
            // أصل القيمة في بيانات الجهة، ليُعرف تغيّره ولو كُتبت ترجمته باليد.
            $values[$row['key']]['raw'] = $row['raw'];
        }

        return $values;
    }

    /** ما كُتب في الحقل. وعبارة الخانة إن نُسخت إليه ليست قيمة. */
    private static function own(string $written): string
    {
        $text = Blanks::restore(PartEditor::plain($written));

        return str_contains($text, Document::BLANK) ? '' : $text;
    }

    /**
     * @param  array<string, array{value: ?string, source: ?string}>  $values
     */
    public static function fill(string $text, array $values): string
    {
        return preg_replace_callback(
            '/\{\{(\w+)\}\}/',
            fn (array $found): string => (in_array($found[1], self::LATER, true) ? null : $values[$found[1]]['value'] ?? null) ?? Document::BLANK,
            $text,
        );
    }

    public static function money(int $halalas, string $locale): string
    {
        $amount = number_format($halalas / 100, $halalas % 100 === 0 ? 0 : 2);

        return __('contracts.server.text.money', ['amount' => $amount], $locale);
    }

    public static function date(CarbonInterface $date, string $locale): string
    {
        return $date->copy()->timezone('Asia/Riyadh')->locale($locale)->isoFormat('D MMMM YYYY');
    }

    /** «قرار مجلس الإدارة رقم 12 بتاريخ 1 ديسمبر 2026». */
    public static function authorization(ContractDetails $details, string $locale): ?string
    {
        if ($details->auth_type === null) {
            return null;
        }

        return implode(' ', array_filter([
            __('contracts.server.auth_types.'.$details->auth_type, [], $locale),
            $details->auth_number === null ? null : __('contracts.server.text.numbered', ['number' => $details->auth_number], $locale),
            $details->auth_date === null ? null : __('contracts.server.text.dated', ['date' => $details->auth_date->locale($locale)->isoFormat('D MMMM YYYY')], $locale),
        ]));
    }

    /**
     * @return array<string, array{0: string, 1: ?string}>
     */
    private static function known(Contract $contract, string $locale): array
    {
        $project = $contract->project;
        $approval = $project->approvals()->where('outcome', '!=', 'second')->orderBy('id')->first();

        return [
            'project' => ['project', self::localized($project, 'name', $locale)],
            'pm' => ['project', self::localized($project, 'manager_name', $locale)],
            'offer' => ['offer', $project->offer_code],
            'approved' => ['offer', $approval === null ? null : self::date($approval->approved_at, $locale)],
            'amount' => ['offer', self::money($project->total_halalas, $locale)],
            'amountw' => ['offer', AmountWords::of($project->total_halalas, $locale)],
            'days' => ['offer', trans_choice('contracts.server.text.working_days', $project->duration_days, ['days' => $project->duration_days], $locale)],
            ...self::fromDetails($contract, $locale),
        ];
    }

    /**
     * @return array<string, array{0: string, 1: ?string}>
     */
    private static function fromDetails(Contract $contract, string $locale): array
    {
        $details = $contract->details;
        $client = $contract->project->client;
        $name = $details?->entity_name;

        // الجهة تكتب اسمها بلغتها، والاسم الإنجليزي محفوظ مع المشروع.
        if ($locale === 'en' && ($name === null || $name === $client->name)) {
            $name = $client->name_en;
        }

        $fields = ['creg' => 'license', 'caddr' => 'address', 'csign' => 'signatory_name', 'ctitle' => 'signatory_title',
            'cmail' => 'signatory_email', 'cphone' => 'signatory_phone', 'crep' => 'rep_name'];

        return [
            'client' => ['details', $name],
            'cauth' => ['details', $details === null ? null : self::authorization($details, $locale)],
            ...array_map(fn (string $column): array => ['details', $details?->getAttribute($column)], $fields),
        ];
    }

    private static function localized(Project $project, string $field, string $locale): ?string
    {
        return $locale === 'en' ? $project->getAttribute($field.'_en') : $project->getAttribute($field);
    }
}
