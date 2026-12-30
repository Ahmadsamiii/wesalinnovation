<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use App\Support\Meetings\MeetingTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** موعد اجتماع حجزته جهة مع مدير المشروع من رابط عرضها. */
#[Fillable(['manager_id', 'offer', 'organisation', 'organisation_en', 'project', 'project_en', 'contact_name', 'contact_email', 'contact_phone', 'locale', 'starts_at', 'holder', 'slot', 'cancelled_at'])]
class Meeting extends Model
{
    use Localized;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'cancelled_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * القائم الذي لم ينته بعد.
     *
     * @return Builder<Meeting>
     */
    public static function upcoming(): Builder
    {
        return self::whereNotNull('slot')->where('starts_at', '>', now()->subMinutes(config('portal.meeting.minutes')))->orderBy('starts_at');
    }

    /** الموعد القائم لهذا العرض. */
    public static function current(string $offer): ?self
    {
        return self::upcoming()->where('holder', $offer)->first();
    }

    public function start(): CarbonImmutable
    {
        return $this->starts_at->timezone(MeetingTime::ZONE);
    }

    public function day(): string
    {
        return MeetingTime::day($this->start());
    }

    public function hours(): string
    {
        return MeetingTime::range($this->start());
    }
}
