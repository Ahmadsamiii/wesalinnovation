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
#[Fillable(['manager_id', 'offer', 'kind', 'organisation', 'organisation_en', 'project', 'project_en', 'contact_name', 'contact_email', 'contact_phone', 'locale', 'guests', 'starts_at', 'holder', 'slot', 'cancelled_at', 'remind_morning_at', 'remind_hour_at'])]
class Meeting extends Model
{
    use Localized;

    /** @var array<string, mixed> */
    protected $attributes = ['kind' => 'meeting'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'cancelled_at' => 'datetime', 'guests' => 'array', 'remind_morning_at' => 'datetime', 'remind_hour_at' => 'datetime'];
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

    /** الموعد القائم لهذا العرض، من نوعه: اجتماع العرض أو اجتماع الانطلاق. */
    public static function current(string $offer, string $kind = 'meeting'): ?self
    {
        return self::upcoming()->where('holder', $offer)->where('kind', $kind)->first();
    }

    /**
     * من تصلهم رسائل الموعد: من حجزه أولًا، ثم من دعاهم.
     *
     * @return list<array{name: string, email: string, invited: bool, by: ?string}>
     */
    public function recipients(): array
    {
        // من دعاهم المدير أو المالك يحمل كل منهم اسم من دعاه، ومن كتبهم من حجز يُنسبون إليه.
        $invited = array_map(fn (array $guest): array => ['name' => $guest['name'], 'email' => $guest['email'], 'invited' => true, 'by' => $guest['by'] ?? $this->contact_name], $this->guests ?? []);

        return [['name' => $this->contact_name, 'email' => $this->contact_email, 'invited' => false, 'by' => null], ...$invited];
    }

    public function isKickoff(): bool
    {
        return $this->kind === 'kickoff';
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
