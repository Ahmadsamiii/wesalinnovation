<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use App\Support\DayFormat;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** إشعار لشخص واحد، مكتوب باللغتين وقت الحدث فيظهر بلغة الصفحة. */
#[Fillable(['read_at'])]
class Notice extends Model
{
    use Localized;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function isUnread(): bool
    {
        return $this->read_at === null;
    }

    /** أي قسم من القائمة: اليوم، أو أمس، أو هذا الأسبوع من يوم الأحد، أو قبل ذلك. */
    public function period(): string
    {
        $today = CarbonImmutable::now('Asia/Riyadh')->startOfDay();
        $day = $this->day();

        return match (true) {
            $day->gte($today) => 'today',
            $day->gte($today->subDay()) => 'yesterday',
            $day->gte($today->subDays($today->dayOfWeek)) => 'week',
            default => 'earlier',
        };
    }

    /**
     * الوقت لما وصل اليوم أو أمس، ثم اليوم والوقت، ثم التاريخ.
     *
     * @param  bool  $grouped  تحت عنوان «أمس»، فلا يُعاد فيه
     */
    public function stamp(bool $grouped = false): string
    {
        $arabic = app()->getLocale() === 'ar';
        $day = $this->day();
        $hour = $day->isoFormat(DayFormat::time());
        $comma = $arabic ? '، ' : ', ';

        return match ($this->period()) {
            'today' => $hour,
            'yesterday' => $grouped ? $hour : __('notices.period.yesterday').$comma.$hour,
            'week' => $day->isoFormat('dddd').$comma.$hour,
            default => $day->isoFormat($day->isCurrentYear() ? 'D MMMM' : 'D MMMM YYYY'),
        };
    }

    public function day(): CarbonImmutable
    {
        return CarbonImmutable::instance($this->created_at)->timezone('Asia/Riyadh')->locale(app()->getLocale());
    }
}
