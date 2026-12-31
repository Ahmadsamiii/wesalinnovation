<?php

namespace App\Support\Engagements;

use App\Models\Engagement;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Support\Contracts\AmountWords;
use App\Support\Contracts\Blanks;
use App\Support\Contracts\Document;
use App\Support\Contracts\Values;
use App\Support\Pdf\Characters;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;

/** يحوّل صيغة عقد الخدمات وحقول النموذج إلى نص العقد. القيمة الناقصة خانة فارغة تمنع الإرسال. */
class EngagementDocument
{
    /** جدول المكونات السابقة يعبئه مقدم الخدمة قبل أول تسليم، فلا يمنع فراغه الإرسال. */
    private const LATER = 'x5.b1';

    private const DATE_UNIT = 'parties.b1';

    /** أعمدة جداول الملاحق ومقاساتها على عرض الصفحة. */
    private const WIDTHS = ['services' => [58, 116], 'deliverables' => [66, 38, 70], 'payments' => [46, 34, 94]];

    /** @var array<string, string> */
    private array $values;

    /**
     * @param  array<string, mixed>  $input
     */
    private function __construct(private readonly Project $project, private readonly array $input)
    {
        $this->values = array_map(fn (?string $value): string => blank($value) ? Document::BLANK : $value, [...$this->parties(), ...$this->terms()]);
    }

    /**
     * نص العقد من حقوله المحفوظة الآن.
     *
     * @return array<string, mixed>
     */
    public static function of(Engagement $engagement): array
    {
        return (new self($engagement->project, $engagement->input))->write();
    }

    /**
     * مواضع فارغة أو مكتوبة بغير لغة العقد أو برموز لا يرسمها ملفه. فارغة: النص جاهز للإرسال.
     *
     * @param  array<string, mixed>  $document
     * @return list<string>
     */
    public static function faults(array $document): array
    {
        $units = array_filter(Document::units($document), fn (string $text, string $unit): bool => Document::isBlank($text)
            && $unit !== self::DATE_UNIT && ! str_starts_with($unit, self::LATER), ARRAY_FILTER_USE_BOTH);
        $head = Document::isHeadBlank($document) || Document::isBlank($document['name']) ? [__('contracts.server.place.data')] : [];

        return array_values(array_unique([
            ...$head, ...Document::labels($document, array_keys($units)), ...Document::foreign($document), ...Document::undrawable($document),
        ]));
    }

    /**
     * المسودة كما تُقرأ في ملفها: الخانة الناقصة عبارة تقول إنها ستُعبأ، عدا جدول المكونات السابقة
     * فهو نقاط يعبئها مقدم الخدمة.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    public static function draft(array $document): array
    {
        $shown = Blanks::shown($document);
        $shown['name'] = Blanks::say($document['name'], $document['locale']);

        foreach (array_filter(Document::units($document), fn (string $unit): bool => str_starts_with($unit, self::LATER), ARRAY_FILTER_USE_KEY) as $unit => $text) {
            $shown = Document::write($shown, $unit, $text);
        }

        return $shown;
    }

    /**
     * @return array<string, mixed>
     */
    private function write(): array
    {
        $template = self::template($this->input['locale'], $this->input['support_months'] !== null);
        $parts = $this->input['special'] === [] ? $template['parts'] : $this->withSpecial($template['parts']);

        return [
            'locale' => $template['locale'], 'kind' => $template['kind'], 'name' => $this->fill($template['name']),
            'project' => $this->values['project'], 'number' => null, 'date' => null,
            'summary' => array_map(fn (array $row): array => [$row[0], $this->fill($row[1])], $template['summary']),
            'agreed' => $template['agreed'],
            'parts' => array_map($this->part(...), $parts),
        ];
    }

    /**
     * الشروط الخاصة مادة مستقلة بعد آخر مادة وقبل الملاحق.
     *
     * @param  list<array<string, mixed>>  $parts
     * @return list<array<string, mixed>>
     */
    private function withSpecial(array $parts): array
    {
        $number = max(array_map(fn (array $part): int => $part['kind'] === 'article' ? (int) $part['number'] : 0, $parts)) + 1;
        $annex = array_search('annex', array_column($parts, 'kind'), true);
        $article = [
            'key' => 'a'.$number, 'kind' => 'article', 'number' => $number, 'title' => $this->line('special'), 'blocks' => $this->clauses($this->input['special']),
        ];
        array_splice($parts, $annex === false ? count($parts) : $annex, 0, [$article]);

        return $parts;
    }

    /**
     * @param  array<string, mixed>  $part
     * @return array<string, mixed>
     */
    private function part(array $part): array
    {
        $blocks = [];

        foreach ($part['blocks'] as $block) {
            array_push($blocks, ...($block['type'] === 'slot' ? $this->slot($block['slot']) : [$this->block($block)]));
        }

        foreach ($blocks as $index => $block) {
            $key = 'b'.($index + 1);
            // جدول تسعه صفحة واحدة لا يُقسَّم، وما يُعبأ باليد لا يُقسَّم أبدًا.
            $blocks[$index] = ['key' => $key] + $block + ($block['type'] === 'table' ? ['whole' => true] : []) + ("{$part['key']}.$key" === self::LATER ? ['together' => true] : []);
        }

        return Document::renumber(['title' => $this->fill($part['title'], true), 'blocks' => $blocks] + $part);
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function block(array $block): array
    {
        unset($block['key']);

        return $block['type'] === 'table'
            ? array_replace($block, ['rows' => array_map(fn (array $row): array => array_map(fn (string $cell): string => $this->fill($cell, true), $row), $block['rows'])])
            : array_replace($block, ['text' => $this->fill($block['text'], true)]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function slot(string $name): array
    {
        return match ($name) {
            'services' => [$this->table('services', $this->services())],
            'deliverables' => [$this->table('deliverables', array_map(
                fn (array $row, int $index): array => [($index + 1).'. '.self::given($row['name']), self::given($row['due']), self::given($row['criteria'])],
                $this->input['deliverables'], array_keys($this->input['deliverables']),
            ))],
            'payments' => [$this->table('payments', array_map(fn (array $row): array => [
                self::given($row['name']), blank($row['amount']) ? Document::BLANK : Values::money($row['amount'], $this->input['locale']), self::given($row['due']),
            ], $this->input['payments']))],
            'given', 'excluded' => $this->clauses($this->input[$name] ?: [$this->line('none')]),
        };
    }

    /**
     * مهام الخطة المختارة باسمها ووصفها وحدهما، ثم ما أُضيف إليها.
     *
     * @return list<array{string, string}>
     */
    private function services(): array
    {
        $tasks = $this->project->tasks()->whereIn('id', $this->input['tasks'])->orderBy('id')->get()
            ->map(fn (ProjectTask $task): array => [$this->local($task, 'name'), $this->local($task, 'description')])->all();

        return [...$tasks, ...array_map(fn (array $row): array => [self::given($row['name']), self::given($row['about'])], $this->input['services'])];
    }

    /**
     * جدول بلا صفوف يبقى فيه صف فارغ، فيُعرف أنه ناقص.
     *
     * @param  list<list<string>>  $rows
     * @return array<string, mixed>
     */
    private function table(string $name, array $rows): array
    {
        $head = $this->line('head.'.$name);

        return ['type' => 'table', 'head' => $head, 'rows' => $rows ?: [array_fill(0, count($head), Document::BLANK)], 'widths' => self::WIDTHS[$name], 'locked' => true];
    }

    /**
     * @param  list<string>  $lines
     * @return list<array{type: string, number: null, text: string}>
     */
    private function clauses(array $lines): array
    {
        return array_map(fn (string $line): array => ['type' => 'clause', 'number' => null, 'text' => $line], $lines);
    }

    /**
     * @return array<string, ?string>
     */
    private function parties(): array
    {
        $input = $this->input;
        $words = ['name' => EngagementInput::name($input, $input['locale']), 'id' => $input['id_number'], 'address' => $input['address'],
            'phone' => $input['phone'], 'rep' => $input['rep_name'], 'rep_title' => $input['rep_title']];
        $words = array_map(fn (?string $word): string => blank($word) ? Document::BLANK : $word, $words);

        return [
            'party' => __('engagements.server.text.party.'.$input['party'], $words, $input['locale']),
            'sname' => $words['name'], 'smail' => $input['email'], 'sphone' => $input['phone'], 'service' => $input['service'],
            'project' => $this->local($this->project, 'name'), 'pm' => $this->local($this->project, 'manager_name'),
        ];
    }

    /**
     * @return array<string, ?string>
     */
    private function terms(): array
    {
        ['locale' => $locale, 'days' => $days, 'support_months' => $months, 'starts_on' => $start] = $this->input;
        $amount = array_sum(array_column($this->input['payments'], 'amount'));

        return [
            'amount' => $amount === 0 ? null : Values::money($amount, $locale), 'amountw' => $amount === 0 ? null : AmountWords::of($amount, $locale),
            'days' => $days === null ? null : trans_choice('contracts.server.text.working_days', $days, ['days' => $days], $locale),
            'support' => $months === null ? null : trans_choice('engagements.server.text.months', $months, ['months' => $months], $locale),
            'start' => $start === null ? null : Values::date(CarbonImmutable::parse($start, 'Asia/Riyadh'), $locale),
            'datakinds' => $this->input['datakinds'], 'datasubjects' => $this->input['datasubjects'], 'aitools' => $this->input['aitools'],
            ...$this->input['terms'],
        ];
    }

    /** يملأ الخانات مرة واحدة، فلا تُقرأ خانة داخل قيمة. تاريخ العقد يبقى فارغًا حتى آخر توقيع. */
    private function fill(string $text, bool $inSentence = false): string
    {
        return preg_replace_callback('/\{\{(\w+)\}\}/', function (array $found) use ($inSentence): string {
            $value = $this->values[$found[1]] ?? Document::BLANK;

            // اسم الخدمة داخل الجملة الإنجليزية يبدأ بحرف صغير، إلا الاختصارات مثل UX.
            return $found[1] === 'service' && $inSentence && preg_match('/^[A-Z][a-z]/', $value) === 1 ? lcfirst($value) : $value;
        }, $text);
    }

    /** نص من المشروع بلغة العقد. ما ليس له ترجمة إنجليزية خانة فارغة. */
    private function local(Project|ProjectTask $item, string $field): string
    {
        $text = Characters::clean((string) $item->getAttribute($this->input['locale'] === 'en' ? $field.'_en' : $field));

        return $text === '' || ($this->input['locale'] === 'en' && preg_match('/\p{Arabic}/u', $text) === 1) ? Document::BLANK : $text;
    }

    private static function given(?string $text): string
    {
        return blank($text) ? Document::BLANK : $text;
    }

    /** @return string|array<array-key, string> */
    private function line(string $key): string|array
    {
        return __('engagements.server.text.'.$key, [], $this->input['locale']);
    }

    /**
     * صيغة التنفيذ وحده، أو الصيغة التي تشمل التشغيل والدعم.
     *
     * @return array<string, mixed>
     */
    private static function template(string $locale, bool $support): array
    {
        return File::json(resource_path('engagements/'.($support ? 'services' : 'delivery').'.'.($locale === 'en' ? 'en' : 'ar').'.json'), JSON_THROW_ON_ERROR);
    }
}
