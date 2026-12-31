<?php

namespace App\Models;

use App\Support\Projects\WorkingDays;
use App\Support\Readable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * عقد خدمات مع مقدم خدمة في مشروع واحد. لا تنتقل خطوته إلا من App\Support\Engagements\EngagementFlow.
 *
 * @property array<string, mixed> $input
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $launched_on
 * @property CarbonImmutable|null $ends_on
 */
#[Fillable(['project_id', 'number', 'step', 'step_since', 'locale', 'party', 'name', 'name_en', 'email', 'phone', 'service', 'starts_on', 'days', 'support_months', 'launched_on', 'ends_on', 'amount_halalas', 'created_by', 'user_id', 'input', 'current_version_id', 'proof_path', 'proof_name', 'effective_at', 'signed_path', 'signed_hash', 'ended_at', 'ended_by', 'end_reason', 'cancelled_reason', 'reminders_sent', 'reminded_on', 'late_notified_at'])]
#[Hidden(['input', 'proof_path', 'signed_path'])]
class Engagement extends Model
{
    protected $attributes = ['step' => 'draft', 'locale' => 'ar', 'party' => 'person', 'amount_halalas' => 0, 'reminders_sent' => 0];

    /** رقم الهوية والعنوان وأسباب الإلغاء والإنهاء مشفّرة: نسخة من قاعدة البيانات لا تكشفها. */
    protected function casts(): array
    {
        return [
            'input' => 'encrypted:array', 'end_reason' => 'encrypted', 'cancelled_reason' => 'encrypted',
            'step_since' => 'datetime', 'starts_on' => 'immutable_date', 'launched_on' => 'immutable_date', 'ends_on' => 'immutable_date',
            'effective_at' => 'datetime', 'ended_at' => 'datetime', 'reminded_on' => 'date', 'late_notified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * حساب مقدم الخدمة، ولا يوجد قبل أن يصل إليه العقد أول مرة.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * النسخة القائمة: آخر ما أُرسل، وعليها وحدها تُحسب التوقيعات.
     *
     * @return BelongsTo<EngagementVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(EngagementVersion::class, 'current_version_id');
    }

    /**
     * @return HasMany<EngagementVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(EngagementVersion::class);
    }

    /**
     * @return HasMany<EngagementSignature, $this>
     */
    public function signatures(): HasMany
    {
        return $this->hasMany(EngagementSignature::class);
    }

    /**
     * @return HasMany<EngagementNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(EngagementNote::class);
    }

    /** توقيع الطرف على النسخة القائمة. توقيعه على نسخة سابقة محفوظ ولا يُحسب. */
    public function signatureOf(string $party): ?EngagementSignature
    {
        return $this->current_version_id === null ? null
            : $this->signatures()->where(['engagement_version_id' => $this->current_version_id, 'party' => $party])->first();
    }

    public function isDone(): bool
    {
        return $this->step === 'done';
    }

    public function isCancelled(): bool
    {
        return $this->step === 'cancelled';
    }

    /** أُعيد بملاحظة بعد إرساله، وينتظر تعديل مدير المشروع. */
    public function isReturned(): bool
    {
        return $this->step === 'draft' && $this->current_version_id !== null;
    }

    public function isPerson(): bool
    {
        return $this->party === 'person';
    }

    /** يشمل التشغيل والدعم الفني بعد التنفيذ، ومدته من تاريخ الإطلاق. وبدونه ينتهي العقد بآخر يوم تنفيذ. */
    public function hasSupport(): bool
    {
        return $this->support_months !== null;
    }

    /** مضى آخر أيام مدته، وُقّع قبل ذلك أم لم يُوقَّع. */
    public function isOver(): bool
    {
        return $this->ends_on !== null && $this->ends_on->toDateString() < WorkingDays::today()->toDateString();
    }

    /** اسم مقدم الخدمة بلغة الواجهة. وما ليس له اسم إنجليزي يظهر مكانه بريده، والمسودة بلا اسم تُسمّى بصفته. */
    public function displayName(): string
    {
        $name = app()->getLocale() === 'en' ? $this->name_en ?: Readable::text($this->name) : $this->name;

        return $name ?: $this->email ?: __('engagements.server.facts.provider');
    }
}
