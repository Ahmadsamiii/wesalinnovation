<?php

namespace App\Enums;

/** أعضاء المشروع: من يمثّل العميل، المالك يعتمد والمطّلع يقرأ، ومقدم الخدمة يقرأ العمل وحده في مدة عقده. */
enum MemberRole: string
{
    case Owner = 'owner';
    case Viewer = 'viewer';
    case Team = 'team';

    /**
     * من يمثّل العميل. مقدم الخدمة ليس منهم، فلا يظهر لهم ولا يُعد معهم.
     *
     * @return list<self>
     */
    public static function client(): array
    {
        return [self::Owner, self::Viewer];
    }
}
