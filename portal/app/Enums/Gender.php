<?php

namespace App\Enums;

enum Gender: string
{
    case Male = 'male';
    case Female = 'female';

    /** صورة شاشة الدخول: لحساب المرأة صورة امرأة، ولحساب الرجل صورة رجل. */
    public function look(): string
    {
        return $this === self::Female ? 'f' : 'm';
    }
}
