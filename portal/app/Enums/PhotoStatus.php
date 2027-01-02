<?php

namespace App\Enums;

/** حال الصورة الشخصية: تنتظر الاعتماد، أو معتمدة فتظهر، أو مرفوضة. */
enum PhotoStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
