<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** ساعات البدء التي فتحها المدير: ليوم بعينه، أو لكل الأيام. */
#[Fillable(['user_id', 'day', 'hours', 'closed'])]
class MeetingHours extends Model
{
    /** الأوقات المعتادة، لكل يوم لا أوقات خاصة له. */
    public const USUAL = 'all';

    protected $table = 'meeting_hours';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['hours' => 'array', 'closed' => 'array'];
    }
}
