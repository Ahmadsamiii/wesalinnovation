<?php

namespace App\Models;

use App\Models\Concerns\Localized;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['manager_name_en', 'client_id', 'manager_id', 'offer_code', 'name', 'name_en', 'status', 'manager_name', 'manager_phone', 'total_halalas', 'duration_days', 'kickoff_date'])]
class Project extends Model
{
    use Localized;

    protected function casts(): array
    {
        return ['kickoff_date' => 'date'];
    }

    /**
     * @return HasMany<ProjectPhase, $this>
     */
    public function phases(): HasMany
    {
        return $this->hasMany(ProjectPhase::class);
    }

    /**
     * @return HasMany<ProjectTask, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class);
    }

    /**
     * @return HasMany<ProjectGate, $this>
     */
    public function gates(): HasMany
    {
        return $this->hasMany(ProjectGate::class);
    }

    /**
     * @return HasMany<ProjectDeliverable, $this>
     */
    public function deliverables(): HasMany
    {
        return $this->hasMany(ProjectDeliverable::class);
    }

    /**
     * @return HasMany<ProjectPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(ProjectPayment::class);
    }

    /**
     * @return HasMany<ProjectNeed, $this>
     */
    public function needs(): HasMany
    {
        return $this->hasMany(ProjectNeed::class);
    }

    /**
     * @return HasMany<ProjectMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    /**
     * @return HasMany<ProjectEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(ProjectEvent::class);
    }

    /**
     * @return HasMany<OfferApproval, $this>
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(OfferApproval::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /**
     * @return HasMany<ProjectFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(ProjectFile::class);
    }

    /**
     * @return HasMany<ProjectComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(ProjectComment::class);
    }

    /**
     * @return HasOne<Contract, $this>
     */
    public function contract(): HasOne
    {
        return $this->hasOne(Contract::class);
    }

    public function displayName(): string
    {
        return $this->text('name');
    }

    /** قد يبدأ اسم المشروع بكلمة «مشروع»، فلا تتكرر حين يُذكر داخل جملة. */
    public static function tidy(string $text): string
    {
        return str_replace('مشروع مشروع', 'مشروع', $text);
    }
}
