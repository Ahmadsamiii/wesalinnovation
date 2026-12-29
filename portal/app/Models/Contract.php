<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** عقد المشروع: خطوة واحدة قائمة في كل وقت، ولا تنتقل إلا من App\Support\Contracts\Flow. */
#[Fillable(['project_id', 'number', 'step', 'step_since', 'kind', 'locale', 'requested_by', 'request_note', 'drafter_id', 'signatory_id', 'signatory_added', 'shared_version_id', 'effective_at', 'signed_path', 'signed_hash', 'reminders_sent', 'reminded_on', 'late_notified_at'])]
class Contract extends Model
{
    protected $attributes = ['step' => 'details', 'reminders_sent' => 0];

    protected function casts(): array
    {
        return ['step_since' => 'datetime', 'effective_at' => 'datetime', 'reminded_on' => 'date', 'signatory_added' => 'boolean', 'late_notified_at' => 'datetime'];
    }

    /** عقد المشروع، ويُنشأ إن لم يوجد. */
    public static function of(Project $project): self
    {
        return self::firstOrCreate(['project_id' => $project->id], ['step_since' => now()]);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return HasOne<ContractDetails, $this>
     */
    public function details(): HasOne
    {
        return $this->hasOne(ContractDetails::class);
    }

    /**
     * @return HasMany<ContractVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ContractVersion::class);
    }

    /**
     * @return HasMany<ContractNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(ContractNote::class);
    }

    /**
     * @return HasMany<ContractSignature, $this>
     */
    public function signatures(): HasMany
    {
        return $this->hasMany(ContractSignature::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function signatory(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signatory_id');
    }

    /** آخر نسخة عند الشركة. لا تصل إلى العميل قبل إرسالها إليه. */
    public function current(): ?ContractVersion
    {
        return $this->versions()->orderByDesc('number')->first();
    }

    /** آخر نسخة أُرسلت إلى العميل، وعليها يوقّع الطرفان. */
    public function shared(): ?ContractVersion
    {
        return $this->shared_version_id === null ? null : $this->versions()->find($this->shared_version_id);
    }

    public function signatureOf(string $party): ?ContractSignature
    {
        return $this->signatures()->where('party', $party)->first();
    }

    public function isDone(): bool
    {
        return $this->step === 'done';
    }

    /** سُجّل عقد وُقّع خارج البوابة، فلا نسخة موقّعة منه هنا. */
    public function isOutside(): bool
    {
        return $this->isDone() && $this->signed_path === null;
    }
}
