<?php

namespace App\Enums;

enum TwoFactorMethod: string
{
    case Mail = 'mail';
    case App = 'app';
    case Backup = 'backup';
}
