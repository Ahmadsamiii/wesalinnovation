<?php

namespace App\Enums;

/** تكرار الالتزام. الشهري والسنوي لهما مواعيد تُحسب، وعند الحدوث يُسجَّل حدثه، والمستمر يُراجع. */
enum DutyFrequency: string
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';
    case Event = 'event';
    case Ongoing = 'ongoing';

    /** تُنشأ مواعيده تلقائيًا من بيانات الشركة. */
    public function isScheduled(): bool
    {
        return $this === self::Monthly || $this === self::Yearly;
    }

    /**
     * قيم التكرار التي لها مواعيد تلقائية.
     *
     * @return list<string>
     */
    public static function scheduled(): array
    {
        return [self::Monthly->value, self::Yearly->value];
    }

    public function label(): string
    {
        return __('duties.frequency.'.$this->value);
    }
}
