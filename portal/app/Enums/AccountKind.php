<?php

namespace App\Enums;

/** موظف وصال، أو حساب خارجي: ممثل العميل، أو مقدم الخدمة المتعاقد معه. */
enum AccountKind: string
{
    case Staff = 'staff';
    case Client = 'client';
    case Provider = 'provider';
}
