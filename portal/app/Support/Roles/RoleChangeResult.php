<?php

namespace App\Support\Roles;

use App\Models\User;

/** ما تغيّر من أدوار الموظف، أو سبب رفض الحفظ كله. */
class RoleChangeResult
{
    /**
     * @param  list<array{0: string, 1: string}>  $granted  أزواج من النظام والدور
     * @param  list<array{0: string, 1: string}>  $revoked
     * @param  ?User  $projectsTo  من انتقلت إليه المشاريع المفتوحة
     * @param  'client'|'stale'|'last'|'projects'|null  $reason
     * @param  array{0: string, 1: string}|null  $blocked  الدور الذي منع الحفظ
     */
    public function __construct(
        public readonly array $granted = [],
        public readonly array $revoked = [],
        public readonly ?User $projectsTo = null,
        public readonly ?string $reason = null,
        public readonly ?array $blocked = null,
    ) {}

    /**
     * @param  'client'|'stale'|'last'|'projects'  $reason
     * @param  array{0: string, 1: string}|null  $blocked
     */
    public static function refuse(string $reason, ?array $blocked = null): self
    {
        return new self(reason: $reason, blocked: $blocked);
    }

    public function refused(): bool
    {
        return $this->reason !== null;
    }

    public function changed(): bool
    {
        return $this->granted !== [] || $this->revoked !== [];
    }
}
