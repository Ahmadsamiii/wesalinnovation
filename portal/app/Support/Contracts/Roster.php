<?php

namespace App\Support\Contracts;

use App\Enums\PortalSystem;
use App\Models\User;
use App\Support\Roles\RoleHolders;
use Illuminate\Support\Collection;

/** أصحاب الأدوار في قراءة واحدة: قائمة من العقود تسأل عنهم مرة، لا مرة لكل عقد. */
class Roster
{
    /** @var array<string, Collection<int, User>> */
    private array $found = [];

    /**
     * أصحاب الدور، أو بديله إن كان شاغرًا.
     *
     * @return Collection<int, User>
     */
    public function acting(PortalSystem $system, string $role): Collection
    {
        return $this->found['acting.'.$system->value.'.'.$role] ??= RoleHolders::acting($system, $role)->toBase();
    }

    /**
     * @return Collection<int, User>
     */
    public function granted(PortalSystem $system, string $role): Collection
    {
        return $this->found['granted.'.$system->value.'.'.$role] ??= RoleHolders::granted($system, $role)->toBase();
    }

    /**
     * من يقوم بالدور، فإن لم يوجد فمن دُعي إليه ولم يفعّل حسابه.
     *
     * @param  'acting'|'granted'  $how
     * @return Collection<int, User>
     */
    public function expected(PortalSystem $system, string $role, string $how): Collection
    {
        $people = $this->{$how}($system, $role);

        return $people->isNotEmpty() ? $people
            : $this->found['invited.'.$system->value.'.'.$role] ??= RoleHolders::invited($system, $role)->toBase();
    }

    public function backup(PortalSystem $system, string $role): ?User
    {
        $this->found['backup.'.$system->value.'.'.$role] ??= collect([RoleHolders::backup($system, $role)]);

        return $this->found['backup.'.$system->value.'.'.$role]->first();
    }
}
