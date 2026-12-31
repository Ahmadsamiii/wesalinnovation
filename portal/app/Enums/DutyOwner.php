<?php

namespace App\Enums;

use App\Models\User;
use App\Support\Duties\DutyAccess;
use App\Support\Roles\RoleHolders;
use Illuminate\Support\Collection;

/** من يتولى الالتزام: دور من الأدوار الموجودة في البوابة. الأدوار نفسها معرّفة في PortalSystem وحده. */
enum DutyOwner: string
{
    case Accountant = 'accountant';
    case Hr = 'hr';
    case Legal = 'legal';
    case It = 'it';
    case Ceo = 'ceo';

    /**
     * أدوار البوابة التي تحمل هذا المسؤول.
     *
     * @return list<array{PortalSystem, string}>
     */
    public function roles(): array
    {
        return match ($this) {
            self::Accountant => [[PortalSystem::Finance, 'accountant']],
            self::Hr => [[PortalSystem::Hr, 'hr_officer'], [PortalSystem::Hr, 'payroll']],
            self::Legal => [[PortalSystem::Legal, 'lawyer'], [PortalSystem::Legal, 'general_manager']],
            self::It => [[PortalSystem::It, 'access_officer'], [PortalSystem::It, 'technician']],
            self::Ceo => [[PortalSystem::Management, 'ceo']],
        };
    }

    /** من يقوم بأحد أدوار المسؤول الآن: صاحب الدور المفعّل، أو بديله إن كان الدور شاغرًا. */
    public function holds(User $user): bool
    {
        return array_key_exists($this->value, DutyAccess::acting($user));
    }

    /**
     * @return Collection<int, User>
     */
    public function people(): Collection
    {
        return collect($this->roles())->flatMap(fn (array $role): Collection => RoleHolders::acting($role[0], $role[1]))->unique('id')->values();
    }

    public function label(): string
    {
        return __('duties.owner.'.$this->value);
    }
}
