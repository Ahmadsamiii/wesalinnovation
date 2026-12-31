<?php

namespace App\Support\Contracts;

use App\Models\Contract;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** فتح العميل مسودة العقد: يُسجَّل في سجل العقد لفريق وصال وحده، مرة لكل شخص في كل دورة اطلاع. وقت الفتح لا يثبت أنه قرأ. */
class Opened
{
    public static function record(Contract $contract, User $by, string $version): void
    {
        // القفل نفسه الذي تأخذه خطوات العقد، فلا يُسجَّل فتحان لطلبين متزامنين.
        DB::transaction(function () use ($contract, $by, $version): void {
            $locked = Contract::whereKey($contract->id)->lockForUpdate()->sole();
            $seen = $locked->project->events()
                ->where('type', 'contract_client_opened')
                ->where('user_id', $by->id)
                ->when($locked->step_since, fn ($query) => $query->where('created_at', '>=', $locked->step_since))
                ->exists();

            if (! $seen) {
                Flow::log($locked, 'client_opened', $by, ['version' => $version]);
            }
        }, 3);
    }
}
