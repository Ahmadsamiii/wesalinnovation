<?php

namespace App\Models;

use App\Enums\MemberRole;
use App\Support\Projects\WorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property MemberRole $role
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $ends_on
 */
#[Fillable(['invited_by', 'stopped_by', 'project_id', 'user_id', 'role', 'stopped_at', 'invited_name', 'starts_on', 'ends_on'])]
class ProjectMember extends Model
{
    protected function casts(): array
    {
        return ['role' => MemberRole::class, 'stopped_at' => 'datetime', 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date'];
    }

    /**
     * العضوية المفتوحة اليوم: لم تُوقف، ومقدم الخدمة داخل مدة عقده. ومن لا مدة مسجلة له منهم لا يُفتح له.
     *
     * @param  Builder<ProjectMember>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $today = WorkingDays::today()->toDateString();

        $query->whereNull('stopped_at')->where(fn (Builder $open) => $open
            ->where('role', '!=', MemberRole::Team)
            ->orWhere(fn (Builder $term) => $term->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today)));
    }

    /**
     * العضوية التي تفتح المشروع لهذا الحساب الآن: عضوية الفريق لمقدم الخدمة وحده، وعضوية العميل لغيره.
     *
     * @param  Builder<ProjectMember>  $query
     */
    public function scopeOpenTo(Builder $query, User $user): void
    {
        $query->where('user_id', $user->id)->where('role', $user->isProvider() ? '=' : '!=', MemberRole::Team)->open();
    }

    /**
     * ممثلو العميل وحدهم. مقدم الخدمة لا يظهر بينهم، ولا يُعد منهم.
     *
     * @param  Builder<ProjectMember>  $query
     */
    public function scopeOfClient(Builder $query): void
    {
        $query->whereIn('role', MemberRole::client());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
