<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\TwoFactorMethod;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

#[Fillable(['name', 'name_en', 'email', 'personal_email', 'gender', 'job_title', 'job_title_en', 'password', 'locale', 'status', 'department_id'])]
#[Hidden(['password', 'two_factor_secret'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /** لا يوجد «تذكرني»: لا تبقى جلسة بعد انتهاء مهلتها. */
    protected $rememberTokenName = '';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'gender' => Gender::class,
            'status' => UserStatus::class,
            'two_factor_primary' => TwoFactorMethod::class,
            'two_factor_secret' => 'encrypted',
            'two_factor_setup_at' => 'datetime',
            'activated_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<BackupCode, $this>
     */
    public function backupCodes(): HasMany
    {
        return $this->hasMany(BackupCode::class);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function needsSetup(): bool
    {
        return $this->two_factor_setup_at === null;
    }

    /** النسخة الإنجليزية تخلو من العربية، فيُستعمل جزء البريد إن غاب الاسم اللاتيني. */
    public function displayName(): string
    {
        if (app()->getLocale() !== 'en') {
            return $this->name;
        }

        return $this->name_en ?: Str::headline(Str::before($this->email, '@'));
    }

    public function displayTitle(): ?string
    {
        return app()->getLocale() === 'en' ? $this->job_title_en : $this->job_title;
    }
}
