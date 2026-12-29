<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** تغيّرت أدوار موظف. كل دور زوج من النظام والدور، ويصل الخبر بعد حفظ التغيير. */
class RolesChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  list<array{0: string, 1: string}>  $granted
     * @param  list<array{0: string, 1: string}>  $revoked
     */
    public function __construct(
        public readonly User $user,
        public readonly array $granted,
        public readonly array $revoked,
    ) {}
}
