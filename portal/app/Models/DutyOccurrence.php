<?php

namespace App\Models;

use App\Support\Contracts\ContractFacts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * موعد واحد لالتزام: فترته وتاريخ استحقاقه، ومن أنجزه ومتى، وإثباته.
 *
 * @property CarbonImmutable|null $due_on
 * @property CarbonImmutable|null $event_on
 * @property CarbonImmutable|null $done_at
 * @property list<int>|null $steps_done
 */
#[Fillable(['duty_rule_id', 'period', 'event_on', 'due_on', 'steps_done', 'note', 'done_by', 'done_at'])]
class DutyOccurrence extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['due_on' => 'immutable_date', 'event_on' => 'immutable_date', 'done_at' => 'immutable_datetime', 'steps_done' => 'array'];
    }

    /**
     * @return BelongsTo<DutyRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(DutyRule::class, 'duty_rule_id');
    }

    /**
     * @return HasMany<DutyProof, $this>
     */
    public function proofs(): HasMany
    {
        return $this->hasMany(DutyProof::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('done_at');
    }

    public function isDone(): bool
    {
        return $this->done_at !== null;
    }

    /** ما بدأ العمل فيه أو سُجّل عليه شيء، فلا يُحذف حين تتغير بيانات الشركة. */
    public function isTouched(): bool
    {
        return $this->isDone() || filled($this->steps_done) || filled($this->note) || $this->proofs()->exists();
    }

    /** اسم الالتزام وفترته: «نموذج ضريبة الاستقطاع (ديسمبر 2026م)». */
    public function title(): string
    {
        $period = $this->periodLabel();

        return $this->rule->text('name').($period === null ? '' : ' ('.$period.')');
    }

    /** الشهر أو السنة أو يوم الحدث، بلغة الصفحة. */
    public function periodLabel(): ?string
    {
        $locale = app()->getLocale() === 'en' ? 'en' : 'ar';
        $arabic = $locale === 'ar';

        return match (true) {
            $this->event_on !== null => ContractFacts::date($this->event_on),
            $this->period !== null && strlen($this->period) === 7 => CarbonImmutable::createFromFormat('!Y-m', $this->period)->locale($locale)->isoFormat($arabic ? 'MMMM YYYY[م]' : 'MMMM YYYY'),
            $this->period !== null => $this->period.($arabic ? 'م' : ''),
            default => null,
        };
    }

    /** الأيام الباقية على الموعد، وسالبها لما تأخر. فارغ إن لم يكن له تاريخ. */
    public function daysLeft(CarbonImmutable $today): ?int
    {
        return $this->due_on === null ? null : (int) $today->diffInDays($this->due_on, false);
    }

    /** done أو late أو soon أو doing أو open. */
    public function state(CarbonImmutable $today): string
    {
        $left = $this->daysLeft($today);

        return match (true) {
            $this->isDone() => 'done',
            $left !== null && $left < 0 => 'late',
            $left !== null && $left <= (int) config('duties.soon_days') => 'soon',
            filled($this->steps_done) => 'doing',
            default => 'open',
        };
    }
}
