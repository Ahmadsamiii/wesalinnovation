<?php

namespace App\Models;

use App\Enums\DutyFrequency;
use App\Enums\DutyKind;
use App\Enums\DutyOwner;
use App\Models\Concerns\Localized;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * قاعدة التزام: ما هو، ومن يتولاه، وكيف يُحسب موعده. مواعيد القاعدة اقتراح حتى يراجعها المختص.
 *
 * @property DutyKind $kind
 * @property DutyOwner $owner
 * @property DutyFrequency $frequency
 * @property list<array{ar: string, en: string}> $steps
 * @property CarbonImmutable|null $checked_on
 * @property CarbonImmutable|null $reviewed_on
 */
#[Fillable(['code', 'kind', 'owner', 'frequency', 'name', 'name_en', 'authority', 'authority_en', 'steps', 'due_kind', 'anchor', 'due_day', 'offset_months', 'offset_days', 'needs', 'active', 'checked_on', 'reviewed_on', 'reviewed_by', 'position'])]
class DutyRule extends Model
{
    use Localized;

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'kind' => DutyKind::class, 'owner' => DutyOwner::class, 'frequency' => DutyFrequency::class, 'steps' => 'array',
            'active' => 'boolean', 'checked_on' => 'immutable_date', 'reviewed_on' => 'immutable_date',
            'due_day' => 'integer', 'offset_months' => 'integer', 'offset_days' => 'integer',
        ];
    }

    /**
     * @return HasMany<DutyOccurrence, $this>
     */
    public function occurrences(): HasMany
    {
        return $this->hasMany(DutyOccurrence::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** المختص راجع القاعدة وأكّد مدير النظام ذلك. ما لم يُراجع لا يُرسل به تذكير. */
    public function isReviewed(): bool
    {
        return $this->reviewed_on !== null;
    }

    /**
     * خطوات الالتزام بلغة الصفحة.
     *
     * @return list<string>
     */
    public function stepTexts(): array
    {
        $locale = app()->getLocale() === 'en' ? 'en' : 'ar';

        return array_values(array_map(fn (array $step): string => (string) ($step[$locale] ?: $step['ar']), $this->steps));
    }
}
