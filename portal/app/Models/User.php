<?php

namespace App\Models;

use App\Enums\AccountKind;
use App\Enums\Gender;
use App\Enums\Honorific;
use App\Enums\TwoFactorMethod;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

#[Fillable(['name', 'name_en', 'honorific', 'email', 'personal_email', 'gender', 'job_title', 'job_title_en', 'password', 'locale', 'status', 'department_id', 'kind', 'phone', 'birth_date', 'national_id'])]
#[Hidden(['password', 'two_factor_secret'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /** لا يوجد «تذكرني»: لا تبقى جلسة بعد انتهاء مهلتها. */
    protected $rememberTokenName = '';

    protected $attributes = ['kind' => 'staff', 'two_factor_mail' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'gender' => Gender::class,
            'honorific' => Honorific::class,
            'kind' => AccountKind::class,
            'status' => UserStatus::class,
            'two_factor_primary' => TwoFactorMethod::class,
            'two_factor_mail' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'national_id' => 'encrypted',
            'birth_date' => 'date',
            'two_factor_setup_at' => 'datetime',
            'activated_at' => 'datetime',
            'last_login_at' => 'datetime',
            'tours' => 'array',
        ];
    }

    /**
     * @return HasMany<BackupCode, $this>
     */
    public function backupCodes(): HasMany
    {
        return $this->hasMany(BackupCode::class);
    }

    /** من موظفي وصال. الأدوار والإدارة لهم وحدهم، ومقدم الخدمة ليس منهم. */
    public function isStaff(): bool
    {
        return $this->kind === AccountKind::Staff;
    }

    /** ممثل العميل. للحساب الخارجي أيًا كان نوعه يُسأل عن isStaff. */
    public function isClient(): bool
    {
        return $this->kind === AccountKind::Client;
    }

    /** مقدم خدمة تعاقدت معه وصال: حساب خارجي يفتح عقده، والمشروع في مدة العقد. */
    public function isProvider(): bool
    {
        return $this->kind === AccountKind::Provider;
    }

    /**
     * كل ما ترسله البوابة (الرموز والاستعادة والإشعارات) يذهب إلى البريد الشخصي،
     * وبريد الشركة للدخول. من لا بريد شخصيًا له يصله على بريد الدخول.
     */
    public function inbox(): string
    {
        return $this->personal_email ?: $this->email;
    }

    /**
     * آخر صورة شخصية اعتُمدت. لا تظهر غيرها.
     *
     * @return HasOne<ProfilePhoto, $this>
     */
    public function photo(): HasOne
    {
        return $this->hasOne(ProfilePhoto::class)->ofMany(['id' => 'max'], fn ($query) => $query->where('status', 'approved'));
    }

    /** رقم الهوية بآخر أربعة أرقام فقط. لا يُعرض كاملًا لأحد، ولا في هذه الصفحة. */
    public function maskedNationalId(): ?string
    {
        $id = (string) $this->national_id;

        return $id === '' ? null : str_repeat('•', max(0, mb_strlen($id) - 4)).mb_substr($id, -4);
    }

    /** يُعرض في صفحات التحقق فيعرفه صاحبه، ولا يُكشف كاملًا لمن عرف كلمة المرور وحدها. */
    public function maskedInbox(): string
    {
        $inbox = $this->inbox();

        return $inbox === $this->email ? $inbox : Str::substr($inbox, 0, 2).'•••@'.Str::afterLast($inbox, '@');
    }

    /** صورة الدخول وصيغة الخطاب. من لم يُعرف جنسه يأخذ الصورة الافتراضية. */
    public function look(): string
    {
        return $this->gender?->look() ?? 'm';
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /** الحساب الخارجي يتحقق برمز البريد وحده، فلا إعداد له. */
    public function needsSetup(): bool
    {
        return $this->isStaff() && $this->two_factor_setup_at === null;
    }

    /** النسخة الإنجليزية تخلو من العربية، فيُستعمل البريد إن غاب الاسم اللاتيني. */
    public function displayName(): string
    {
        if (app()->getLocale() !== 'en') {
            return $this->name;
        }

        return $this->englishName();
    }

    /** ما يُكتب في النسخة الإنجليزية، ولو لم يُدخل اسم إنجليزي. */
    public function englishName(): string
    {
        // البريد الخارجي قد يكون لمنصب لا لشخص، فلا يُصاغ منه اسم، ويظهر كما هو.
        return $this->name_en ?: ($this->isStaff() ? Str::headline(Str::before($this->email, '@')) : $this->email);
    }

    public function displayTitle(): ?string
    {
        return app()->getLocale() === 'en' ? $this->job_title_en : $this->job_title;
    }
}
