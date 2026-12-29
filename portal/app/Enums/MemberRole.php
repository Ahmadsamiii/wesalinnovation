<?php

namespace App\Enums;

/** من يمثّل العميل في مشروع: المالك يعتمد، والمطّلع يقرأ. */
enum MemberRole: string
{
    case Owner = 'owner';
    case Viewer = 'viewer';
}
