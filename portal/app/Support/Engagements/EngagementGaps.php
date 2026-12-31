<?php

namespace App\Support\Engagements;

use App\Models\Engagement;
use App\Models\ProjectTask;

/** ما ينقص العقد قبل إرساله. يُسمّى كل ناقص باسمه في النموذج، ومعه قسمه وحقله ليُفتح مكانه. */
class EngagementGaps
{
    /** @var array<string, mixed> */
    private array $input;

    /** @var list<array{section: string, field: string, text: string}> */
    private array $found = [];

    private function __construct(private readonly Engagement $engagement)
    {
        $this->input = $engagement->input;
    }

    /**
     * @return list<array{section: string, field: string, text: string}>
     */
    public static function of(Engagement $engagement): array
    {
        $gaps = new self($engagement);
        $gaps->provider();
        $gaps->services();
        $gaps->rows('deliverables', ['name', 'due', 'criteria']);
        $gaps->rows('payments', ['name', 'amount', 'due']);
        $gaps->terms();

        return $gaps->found === [] ? $gaps->text() : $gaps->found;
    }

    private function provider(): void
    {
        $company = $this->input['party'] === 'company';
        $labels = $company ? ['name' => 'entity', 'id_number' => 'registration'] : [];

        if ($this->input['name'] !== '' && EngagementInput::name($this->input, $this->input['locale']) === null) {
            $this->add('provider', 'name_en', $this->label('name_en'));
        } elseif ($this->input['name'] === '') {
            $this->add('provider', 'name', $this->label($labels['name'] ?? 'name'));
        }

        foreach (['id_number', 'address', 'phone', 'email', ...($company ? ['rep_name', 'rep_title'] : [])] as $field) {
            $this->check('provider', $field, $this->label($labels[$field] ?? $field), $this->input[$field]);
        }

        if ($this->input['email'] !== '' && ($refusal = EngagementAccounts::refusal($this->input['email'])) !== null) {
            $this->add('provider', 'email', __('engagements.server.missing.email_'.$refusal));
        }

        if ($this->input['id_number'] !== '' && ! EngagementInput::isChecked($this->input)) {
            $this->add('provider', 'id_checked', __('engagements.server.missing.id_checked.'.$this->input['party']));
        }

        $this->engagement->proof_path === null && $this->add('provider', 'proof', $this->label('proof'));
    }

    private function services(): void
    {
        $this->check('services', 'service', $this->label('service'), $this->input['service']);

        foreach ($this->engagement->project->tasks()->whereIn('id', $this->input['tasks'])->orderBy('id')->get() as $task) {
            $this->translated($task);
        }

        $this->input['tasks'] === [] ? $this->rows('services', ['name', 'about']) : $this->cells('services', ['name', 'about']);

        foreach (['given', 'excluded'] as $list) {
            $this->foreign('services', $list, $this->label($list), implode(' ', $this->input[$list]));
        }
    }

    /** مهمة من الخطة بلا اسم أو وصف بالإنجليزية لا تدخل عقدًا بالإنجليزية. */
    private function translated(ProjectTask $task): void
    {
        if ($this->input['locale'] === 'en' && (blank($task->name_en) || blank($task->description_en) || self::arabic($task->name_en.$task->description_en))) {
            $this->add('services', 'tasks', __('engagements.server.missing.task', ['code' => $task->code]));
        }
    }

    /**
     * جدول يلزم فيه صف واحد على الأقل، وكل خانة في صفوفه.
     *
     * @param  list<string>  $cells
     */
    private function rows(string $table, array $cells): void
    {
        $this->input[$table] === [] ? $this->add($this->section($table), $table, __('engagements.server.missing.none.'.$table)) : $this->cells($table, $cells);
    }

    /**
     * @param  list<string>  $cells
     */
    private function cells(string $table, array $cells): void
    {
        foreach ($this->input[$table] as $index => $row) {
            foreach ($cells as $cell) {
                $label = __('engagements.server.missing.row.'.$table, ['number' => $index + 1, 'field' => __('engagements.server.cells.'.$table.'.'.$cell)]);
                // دفعة بلا قيمة لا تُستحق.
                $this->check($this->section($table), "$table.$index.$cell", $label, $row[$cell] === 0 ? '' : (string) $row[$cell]);
            }
        }
    }

    private function terms(): void
    {
        foreach (['starts_on', 'days'] as $field) {
            $this->check('terms', $field, $this->label($field), (string) $this->input[$field]);
        }

        $this->engagement->isOver() && $this->add('terms', 'starts_on', __('engagements.server.missing.past'));

        foreach (EngagementInput::TERMS as $term) {
            $this->check('terms', 'terms.'.$term, __('engagements.server.terms.'.$term), $this->input['terms'][$term]);
        }

        foreach (['datakinds', 'datasubjects', 'aitools'] as $field) {
            $this->check('terms', $field, $this->label($field), $this->input[$field]);
        }

        $this->foreign('terms', 'special', $this->label('special'), implode(' ', $this->input['special']));
        $this->project();
    }

    /** اسم المشروع ومديره من بيانات المشروع، ولا يُكتبان في هذا النموذج. */
    private function project(): void
    {
        $suffix = $this->input['locale'] === 'en' ? '_en' : '';

        foreach (['name' => 'project', 'manager_name' => 'manager'] as $column => $label) {
            $text = (string) $this->engagement->project->getAttribute($column.$suffix);

            if ($text === '' || ($suffix !== '' && self::arabic($text))) {
                $this->add('terms', 'locale', __('engagements.server.missing.'.$label.$suffix));
            }
        }
    }

    /**
     * ما لا يخص حقلًا بعينه: يُقرأ نص العقد نفسه بعد تركيبه.
     *
     * @return list<array{section: string, field: string, text: string}>
     */
    private function text(): array
    {
        $faults = EngagementDocument::faults(EngagementDocument::of($this->engagement));

        return $faults === [] ? [] : [['section' => 'terms', 'field' => 'text',
            'text' => __('engagements.server.missing.text', ['parts' => implode(__('contracts.server.place.separator'), $faults)])]];
    }

    private function check(string $section, string $field, string $label, string $value): void
    {
        $value === '' ? $this->add($section, $field, $label) : $this->foreign($section, $field, $label, $value);
    }

    private function foreign(string $section, string $field, string $label, string $value): void
    {
        if ($this->input['locale'] === 'en' && self::arabic($value)) {
            $this->add($section, $field, __('engagements.server.missing.english', ['field' => $label]));
        }
    }

    private function add(string $section, string $field, string $text): void
    {
        $this->found[] = ['section' => $section, 'field' => $field, 'text' => $text];
    }

    private function section(string $table): string
    {
        return $table === 'services' ? 'services' : 'deliverables';
    }

    private function label(string $field): string
    {
        return __('engagements.server.fields.'.$field);
    }

    private static function arabic(string $text): bool
    {
        return preg_match('/\p{Arabic}/u', $text) === 1;
    }
}
