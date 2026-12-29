<?php

namespace App\Support\Roles;

use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Models\Project;
use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** من سُحب منه دور مدير المشروع تنتقل مشاريعه إلى غيره، فلا يبقى مشروع بلا مدير. */
class ProjectHandover
{
    /**
     * @return Builder<Project>
     */
    public static function open(User $manager): Builder
    {
        return Project::query()->where('manager_id', $manager->id)->where('status', '!=', 'closed');
    }

    /** البديل أولًا، ثم أقدم من يحمل الدور. */
    public static function receiver(User $leaving): ?User
    {
        $backup = RoleHolders::backup(PortalSystem::Projects, 'project_manager');

        return $backup !== null && ! $backup->is($leaving)
            ? $backup
            : RoleHolders::granted(PortalSystem::Projects, 'project_manager')->firstWhere('id', '!=', $leaving->id);
    }

    /** مدير المشروع الجديد: من سمّاه القالب، أو من يستلم عنه إن أُوقف حسابه أو سُحب دوره. */
    public static function assignee(User $named): User
    {
        $fit = $named->status !== UserStatus::Suspended && RoleAssignment::where([
            'user_id' => $named->id, 'system' => PortalSystem::Projects, 'role' => 'project_manager',
        ])->exists();

        return $fit ? $named : self::receiver($named) ?? $named;
    }

    /**
     * ما يظهر للعميل عن مدير مشروعه.
     *
     * @return array<string, string>
     */
    public static function card(User $manager): array
    {
        return [
            'manager_name' => $manager->name,
            'manager_name_en' => $manager->englishName(),
            // من لا رقم له في حسابه يُعرض مكانه رقم الشركة.
            'manager_phone' => $manager->phone ?: Str::after((string) config('portal.links.phone'), 'tel:'),
        ];
    }

    /** المغلق ينتقل أيضًا فلا يبقى وصول السابق إليه، ويبقى فيه اسم من أداره. يعيد عدد المفتوح. */
    public static function move(User $from, User $to, ?User $by): int
    {
        $projects = Project::where('manager_id', $from->id)->lockForUpdate()->get();

        foreach ($projects as $project) {
            $project->update(['manager_id' => $to->id] + ($project->status === 'closed' ? [] : self::card($to)));
            $project->events()->create([
                'user_id' => $by?->id, 'type' => 'manager_changed', 'meta' => ['from' => $from->id, 'to' => $to->id],
            ]);
        }

        return $projects->where('status', '!=', 'closed')->count();
    }
}
