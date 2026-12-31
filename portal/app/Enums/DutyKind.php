<?php

namespace App\Enums;

/** نوع الالتزام: يُرشَّح به في القائمة ويلوَّن به في التقويم. */
enum DutyKind: string
{
    case Finance = 'finance';
    case People = 'people';
    case Registry = 'registry';
    case Data = 'data';

    public function icon(): string
    {
        return match ($this) {
            self::Finance => 'system-finance',
            self::People => 'system-hr',
            self::Registry => 'system-business',
            self::Data => 'app',
        };
    }

    public function label(): string
    {
        return __('duties.kind.'.$this->value);
    }
}
