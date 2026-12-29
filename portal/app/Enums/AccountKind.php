<?php

namespace App\Enums;

enum AccountKind: string
{
    case Staff = 'staff';
    case Client = 'client';
}
