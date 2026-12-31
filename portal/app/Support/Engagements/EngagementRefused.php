<?php

namespace App\Support\Engagements;

use App\Support\Contracts\ContractRefused;

/** سبب يمنع خطوة في عقد الخدمات، ويظهر لمن طلبها. رسالته مفتاح في lang/engagements.server.refused. */
class EngagementRefused extends ContractRefused
{
    public function text(): string
    {
        return __('engagements.server.refused.'.$this->reason, $this->with);
    }
}
