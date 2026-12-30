<?php

namespace App\Support\Contracts;

use App\Models\Project;
use App\Models\ProjectPhase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** جداول الملاحق 1 إلى 3 من خطة المشروع كما اعتمدها العميل: البنود والمراحل والمخرجات والدفعات. */
class Annexes
{
    /** @var Collection<int, ProjectPhase> */
    private Collection $phases;

    public function __construct(private readonly Project $project, private readonly string $locale)
    {
        $this->phases = $project->phases()->orderBy('position')->get()->toBase();
    }

    /**
     * أجزاء تحل محل الخانة في الملحق، وأرقامها تُعطى عند التركيب.
     *
     * @return list<array<string, mixed>>
     */
    public function slot(string $name): array
    {
        return match ($name) {
            'items' => $this->items(),
            'needs' => $this->needs(),
            'schedule' => $this->schedule(),
            'payments' => $this->payments(),
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function items(): array
    {
        $tasks = $this->project->tasks()->orderBy('id')->get()->groupBy('project_phase_id');
        $rows = $bands = [];

        foreach ($this->phases as $phase) {
            $bands[] = count($rows);
            $rows[] = [$this->line('phase', ['number' => $phase->position, 'name' => $this->text($phase, 'name')]), $this->amount($phase->amount_halalas)];

            foreach ($tasks->get($phase->id, []) as $task) {
                $rows[] = [$this->code($task->code), $this->text($task, 'name'), $this->text($task, 'description'), $this->amount($task->amount_halalas)];
            }
        }

        $bands[] = count($rows);
        $rows[] = [$this->line('total'), $this->figure($this->project->total_halalas)];

        return [$this->table(['number', 'item', 'description', 'value'], $rows, [16, 42, 88, 28], $bands)];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function needs(): array
    {
        $needs = $this->project->needs()->orderBy('position')->get();
        $clauses = $needs->map(fn (Model $need): array => ['type' => 'clause', 'number' => null, 'text' => $this->text($need, 'name')])->all();

        return $clauses === [] ? [] : [['type' => 'heading', 'number' => null, 'text' => $this->line('needs')], ...$clauses];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function schedule(): array
    {
        $gates = $this->project->gates()->orderBy('working_day')->get();
        $deliverables = $this->project->deliverables()->orderBy('id')->get()->groupBy('project_phase_id');
        $rows = $this->phases->map(fn (ProjectPhase $phase): array => [
            $this->text($phase, 'name'),
            $this->text($phase, 'schedule'),
            $this->join($deliverables->get($phase->id, collect()), 'name'),
            $this->join($gates->where('phase_position', $phase->position), 'criteria'),
        ])->all();
        $start = $gates->whereNull('phase_position')->map(fn (Model $gate): array => [
            'type' => 'text', 'number' => null, 'text' => $this->line('gate', ['name' => $this->text($gate, 'name'), 'criteria' => $this->text($gate, 'criteria')]),
        ])->values()->all();

        return [$this->table(['phase', 'time', 'deliverables', 'approved'], $rows, [38, 34, 58, 44]), ...$start];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function payments(): array
    {
        $payments = $this->project->payments()->orderBy('id')->get();
        $rows = $payments->values()->map(fn (Model $payment, int $index): array => [
            $payments->count() === 1 ? $this->line('single_payment') : $this->line('payment', ['number' => $index + 1]),
            Values::money($payment->amount_halalas, $this->locale),
            $this->text($payment, 'condition'),
        ])->all();

        return [$this->table(['payment', 'value_only', 'due'], $rows, [40, 40, 94])];
    }

    /**
     * جدول المبالغ والمدد منقول من العرض فلا يُعدَّل، إلا إن نقصته ترجمة.
     *
     * @param  list<string>  $head
     * @param  list<list<string>>  $rows
     * @param  list<int>  $widths
     * @param  list<int>|null  $bands
     * @return array<string, mixed>
     */
    private function table(array $head, array $rows, array $widths, ?array $bands = null): array
    {
        $complete = collect($rows)->flatten()->every(fn (string $cell): bool => ! Document::isBlank($cell));

        return ['type' => 'table', 'head' => array_map(fn (string $key): string => $this->line('head.'.$key), $head),
            'rows' => $rows, 'widths' => $widths, 'locked' => $complete, 'bands' => $bands];
    }

    /** @param  Collection<int, Model>  $items */
    private function join(Collection $items, string $field): string
    {
        return $items->isEmpty() ? '-' : $items->map(fn (Model $item): string => rtrim($this->text($item, $field), '.'))->implode($this->locale === 'en' ? '. ' : '، ');
    }

    /** النص بلغة العقد. ما ليس له ترجمة إنجليزية خانة فارغة. */
    private function text(Model $item, string $field): string
    {
        $text = (string) $item->getAttribute($this->locale === 'en' ? $field.'_en' : $field);

        return $text === '' || ($this->locale === 'en' && preg_match('/\p{Arabic}/u', $text) === 1) ? Document::BLANK : $text;
    }

    /** رمز المهمة بلغة العقد: «م 26» بدل «T26». */
    private function code(string $code): string
    {
        return $this->locale === 'ar' ? preg_replace('/^T0*(\d+)$/D', 'م $1', $code) : $code;
    }

    private function amount(int $halalas): string
    {
        return $halalas === 0 ? $this->line('free') : $this->figure($halalas);
    }

    private function figure(int $halalas): string
    {
        return number_format($halalas / 100, $halalas % 100 === 0 ? 0 : 2);
    }

    /**
     * @param  array<string, string|int>  $with
     */
    private function line(string $key, array $with = []): string
    {
        return __('contracts.server.annex.'.$key, $with, $this->locale);
    }
}
