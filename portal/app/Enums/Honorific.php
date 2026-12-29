<?php

namespace App\Enums;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/** ألقاب المخاطبة، مرتبة كما تظهر في قائمة الاختيار: الأعلى مقامًا أولًا. */
enum Honorific: string
{
    case RoyalHighness = 'hrh';
    case Highness = 'hh';
    case Excellency = 'mali';
    case Eminence = 'fadl';
    case Sheikh = 'sheikh';
    case Professor = 'prof';
    case Doctor = 'dr';
    case Engineer = 'eng';
    case Teacher = 'ust';

    public function isHighness(): bool
    {
        return $this === self::RoyalHighness || $this === self::Highness;
    }

    /** أصحاب السمو والمعالي والفضيلة يُخاطبون بلقبهم واسمهم كاملًا دائمًا. */
    public function isAlwaysFormal(): bool
    {
        return $this->isHighness() || $this === self::Excellency || $this === self::Eminence;
    }

    /** «فضيلة» لا صيغة مؤنثة موثقة لها. */
    public function isForMenOnly(): bool
    {
        return $this === self::Eminence;
    }

    /** قاعدة التحقق من اللقب حسب الجنس، للتفعيل وللدعوة. */
    public static function rule(?string $gender): Enum
    {
        return Rule::enum(self::class)->when(
            $gender === Gender::Female->value,
            fn (Enum $rule) => $rule->except(array_filter(self::cases(), fn (self $case) => $case->isForMenOnly())),
        );
    }
}
