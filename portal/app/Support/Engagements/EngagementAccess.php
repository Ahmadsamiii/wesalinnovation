<?php

namespace App\Support\Engagements;

use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Models\Engagement;
use App\Models\EngagementVersion;
use App\Models\User;
use App\Support\Access;
use App\Support\Contracts\ContractAccess;
use App\Support\Contracts\Roster;
use Illuminate\Support\Collection;

/** من يفتح عقد الخدمات، وبأي صفة، وماذا يفعل فيه، ومن ينتظره العقد الآن. */
class EngagementAccess
{
    /** خطوات الشركة. ما لا صاحب له منها يصل إلى مدير النظام. */
    public const INTERNAL = ['draft', 'legal', 'ceo'];

    /** علاقات تحتاجها waiting، تُحمَّل مرة لقائمة من العقود. */
    public const PEOPLE = ['project.manager', 'user'];

    /** الخطوات المفتوحة: لم يُوقَّع العقد بعد ولم يُلغ. */
    public const OPEN = ['draft', 'legal', 'ceo', 'person'];

    /** الصفة التي تعيد العقد بملاحظة من كل خطوة. */
    private const REVIEWERS = ['legal' => 'legal', 'ceo' => 'ceo', 'person' => 'person'];

    /**
     * صفات المستخدم في هذا العقد. فارغة: لا يصل إليه، ويرى 404.
     *
     * @return list<'pm'|'legal'|'ceo'|'admin'|'person'>
     */
    public static function capacities(User $user, Engagement $engagement): array
    {
        if (! $user->isActive()) {
            return [];
        }

        if (! $user->isStaff()) {
            return $user->isProvider() && $engagement->user_id === $user->id ? ['person'] : [];
        }

        return array_keys(array_filter([
            'pm' => self::manager($engagement)?->id === $user->id,
            'legal' => (new Roster)->acting(PortalSystem::Legal, 'lawyer')->contains('id', $user->id),
            'ceo' => ContractAccess::ceo()->contains('id', $user->id),
            'admin' => Access::isAdmin($user),
        ]));
    }

    /**
     * هل ينفّذ هذا المستخدم هذا الفعل الآن؟ مدير النظام ينفّذ كل فعل داخلي إلا توقيع الشركة،
     * فهو لمن مُنح دور المدير التنفيذي باسمه وحده.
     *
     * @param  'edit'|'send'|'approve'|'return'|'sign'|'cancel'|'end'|'launch'|'extend'  $action
     */
    public static function canAct(User $user, Engagement $engagement, string $action): bool
    {
        $capacities = self::capacities($user, $engagement);
        $any = fn (string ...$wanted): bool => array_intersect($wanted, $capacities) !== [];
        $step = $engagement->step;

        return match ($action) {
            'edit', 'send' => $step === 'draft' && $any('pm', 'admin'),
            'approve' => $step === 'legal' && $any('legal', 'admin'),
            'return' => isset(self::REVIEWERS[$step]) && ($any(self::REVIEWERS[$step]) || ($step !== 'person' && $any('admin'))),
            'sign' => match ($step) {
                'ceo' => $any('ceo') && Access::holds($user, PortalSystem::Management, 'ceo'),
                'person' => $any('person'),
                default => false,
            },
            'cancel' => in_array($step, self::OPEN, true) && $any('pm', 'admin'),
            // ما اكتملت مدته انتهى في موعده، فلا يُسجَّل منتهيًا قبله.
            'end' => self::runs($engagement) && ! $engagement->isOver() && $any('pm', 'admin'),
            // الإطلاق يبدأ مدة الدعم. وعقد التنفيذ وحده يُمدد تاريخ نهايته.
            'launch' => self::runs($engagement) && $engagement->hasSupport() && $any('pm', 'admin'),
            'extend' => self::runs($engagement) && ! $engagement->hasSupport() && $any('pm', 'admin'),
            default => false,
        };
    }

    private static function runs(Engagement $engagement): bool
    {
        return $engagement->isDone() && $engagement->ended_at === null;
    }

    /** الصفة المسجلة لمن ينفّذ الفعل: صاحب الخطوة إن كان هو، وإلا مدير النظام. */
    public static function role(User $user, Engagement $engagement, string $action): string
    {
        $wanted = match ($action) {
            'approve', 'return', 'sign' => self::REVIEWERS[$engagement->step] ?? 'pm',
            default => 'pm',
        };

        return in_array($wanted, self::capacities($user, $engagement), true) ? $wanted : 'admin';
    }

    /** يفتح قائمة عقود الخدمات كلها: الشؤون القانونية والمدير التنفيذي ومدير النظام. */
    public static function staff(User $user): bool
    {
        return ContractAccess::staff($user);
    }

    /** من يعمل للشركة في هذا العقد، ويرى ما لا يراه مقدم الخدمة. */
    public static function isInternal(array $capacities): bool
    {
        return array_diff($capacities, ['person']) !== [];
    }

    /**
     * النسخة التي يقرؤها هذا المستخدم: مقدم الخدمة لا يصل إليه نص قبل أن توقّعه الشركة، ولا نص
     * عقد أُلغي. والمسودة التي لم تُرسل لا نسخة لها.
     */
    public static function readable(User $user, Engagement $engagement): ?EngagementVersion
    {
        $capacities = self::capacities($user, $engagement);

        return $capacities !== [] && self::isShown($engagement, self::isInternal($capacities)) ? $engagement->version : null;
    }

    /** هل يُعرض مضمون العقد: لمن يعمل للشركة دائمًا، ولمقدم الخدمة بعد أن توقّعه الشركة وحده. */
    public static function isShown(Engagement $engagement, bool $internal): bool
    {
        return $internal || in_array($engagement->step, ['person', 'done'], true);
    }

    /**
     * من ينتظرهم العقد الآن.
     *
     * @return Collection<int, User>
     */
    public static function waiting(Engagement $engagement, Roster $roster = new Roster): Collection
    {
        $people = match ($engagement->step) {
            'draft' => collect([self::manager($engagement, $roster)]),
            'legal' => $roster->acting(PortalSystem::Legal, 'lawyer'),
            'ceo' => $roster->expected(PortalSystem::Management, 'ceo', 'granted'),
            'person' => collect([$engagement->user]),
            default => collect(),
        };
        $people = $people->filter(fn (?User $user): bool => $user !== null && $user->status !== UserStatus::Suspended)->values()->toBase();

        return $people->isEmpty() && in_array($engagement->step, self::INTERNAL, true) ? ContractAccess::admins($roster) : $people;
    }

    /** مدير المشروع إن كان حسابه مفعّلًا، وإلا بديل الدور. */
    public static function manager(Engagement $engagement, Roster $roster = new Roster): ?User
    {
        $manager = $engagement->project->manager;

        return $manager !== null && $manager->isStaff() && $manager->isActive()
            ? $manager : $roster->backup(PortalSystem::Projects, 'project_manager');
    }
}
