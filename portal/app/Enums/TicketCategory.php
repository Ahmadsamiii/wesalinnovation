<?php

namespace App\Enums;

/** ما يطلبه صاحب الحساب من الدعم. */
enum TicketCategory: string
{
    case Data = 'data';
    case Access = 'access';
    case Roles = 'roles';
    case Other = 'other';

    public function icon(): string
    {
        return match ($this) {
            self::Data => 'pen',
            self::Access => 'lock',
            self::Roles => 'key',
            self::Other => 'chat',
        };
    }

    /**
     * البيانات التي يُطلب تعديلها، وتُسأل مع تعديل البيانات وحده.
     *
     * @return list<string>
     */
    public static function topics(): array
    {
        return ['name', 'name_en', 'email', 'phone', 'birth_date', 'national_id', 'job_title', 'other'];
    }
}
