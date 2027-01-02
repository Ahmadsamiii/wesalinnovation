<?php

namespace App\Support;

use App\Enums\PortalSystem;
use App\Models\Engagement;
use App\Models\Project;
use App\Models\User;
use App\Support\Contracts\ContractAccess;
use App\Support\Duties\DutyAccess;
use App\Support\Help\Tickets;
use App\Support\Meetings\Hosts;
use App\Support\Photos\Photos;
use App\Support\Roles\RoleHolders;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * القائمة الجانبية: لكل صفحة مجموعاتها، ولكل بند أيقونته ورابطه.
 *
 * @phpstan-type Item array{url: string, label: string, icon: string, current: bool, count?: int, key?: string}
 * @phpstan-type Group array{title: string, items: list<Item>}
 */
class SideNav
{
    private const PROJECT_ICONS = [
        'show' => 'overview', 'contract' => 'contract', 'roadmap' => 'route', 'deliverables' => 'box',
        'approvals' => 'approve', 'needs' => 'list', 'files' => 'folder', 'people' => 'people', 'team' => 'user',
    ];

    /** ما يقرؤه مقدم الخدمة من المشروع. لا عقد ولا اعتمادات ولا وثائق ولا حسابات. */
    private const TEAM_TABS = ['show', 'roadmap', 'deliverables', 'needs'];

    private const ADMIN_ICONS = ['users' => 'people', 'roles' => 'key', 'templates' => 'template', 'duties' => 'cal', 'support' => 'inbox', 'photos' => 'user', 'log' => 'history', 'invite' => 'invite'];

    private const LEGAL_ICONS = ['requests' => 'inbox', 'all' => 'contract', 'engagements' => 'user', 'templates' => 'template'];

    private const SYSTEM_ICONS = ['admin' => 'people', 'hr' => 'invite', 'legal' => 'contract'];

    /** أكثر من هذا يُفتح من الصفحة الرئيسية. */
    private const PROJECTS = 6;

    /** @return list<Group> */
    public static function project(Project $project, ?string $role, string $tab): array
    {
        $items = array_map(fn (string $name): array => ['key' => $name] + self::item(
            route($name === 'contract' ? 'contract.show' : 'projects.'.$name, $project),
            self::projectTab($name, $role),
            self::PROJECT_ICONS[$name], $name === $tab), $role === 'team' ? self::TEAM_TABS : self::projectTabs($project, $role));

        return [['title' => $project->displayName(), 'items' => $items]];
    }

    /** @return list<string> */
    private static function projectTabs(Project $project, ?string $role): array
    {
        return [
            'show', ...($project->contract === null ? [] : ['contract']), 'roadmap', 'deliverables', 'approvals', 'needs', 'files',
            ...($role === 'viewer' ? [] : ['people']),
            // عقود مقدمي الخدمات لمدير المشروع وحده، ولا يعرف بها العميل.
            ...($role === 'manager' && Route::has('projects.team') ? ['team'] : []),
        ];
    }

    private static function projectTab(string $name, ?string $role): string
    {
        return match (true) {
            $name === 'contract' => __('contracts.ui.tab'),
            $name === 'needs' && $role === 'team' => __('projects.tabs.client_needs'),
            default => __('projects.tabs.'.$name),
        };
    }

    /** @return list<Group> */
    public static function admin(User $user, string $tab): array
    {
        $names = Access::isAdmin($user) ? ['users', 'roles', 'templates', 'duties', 'support', 'photos', 'log'] : [
            ...(RoleHolders::acting(PortalSystem::Hr, 'hr_officer')->contains($user) ? ['invite'] : []),
            ...(Tickets::handles($user) ? ['support'] : []),
            ...(Photos::reviews($user) ? ['photos'] : []),
        ];
        $items = array_map(fn (string $name): array => self::item(route($name === 'templates' ? 'templates.index' : 'admin.'.$name), __('admin.tabs.'.$name), self::ADMIN_ICONS[$name], $name === $tab), $names);

        return [['title' => __('admin.title'), 'items' => $items]];
    }

    /**
     * الالتزامات النظامية: القائمة والتقويم والسجل، والإعدادات لمدير النظام وحده.
     *
     * @return list<Group>
     */
    public static function duties(User $user, string $tab): array
    {
        $names = ['list' => ['duties.index', 'list'], 'calendar' => ['duties.calendar', 'cal'], 'archive' => ['duties.archive', 'history']]
            + (Access::isAdmin($user) ? ['settings' => ['admin.duties', 'key']] : []);
        $items = [];

        foreach ($names as $name => [$route, $icon]) {
            $items[] = self::item(route($route), __('duties.nav_item.'.$name), $icon, $name === $tab);
        }

        return [['title' => __('duties.title'), 'items' => $items]];
    }

    /** @return list<Group> */
    public static function legal(string $tab): array
    {
        $urls = [
            'requests' => route('contracts.index', ['tab' => 'requests']), 'all' => route('contracts.index', ['tab' => 'all']),
            'engagements' => route('engagements.index'), 'templates' => route('contracts.templates'),
        ];
        $items = [];

        foreach ($urls as $name => $url) {
            $items[] = self::item($url, __($name === 'engagements' ? 'engagements.show.nav' : 'contracts.ui.nav_'.$name), self::LEGAL_ICONS[$name], $name === $tab);
        }

        return [['title' => __('contracts.ui.system'), 'items' => $items]];
    }

    /**
     * الصفحة الرئيسية والإشعارات والمواعيد: المشاريع، وما فُتح من الأنظمة. ولمقدم الخدمة عقوده.
     *
     * @param  string  $tab  البند الحالي، ولعقد مقدم الخدمة «engagement-» ثم رقمه
     * @return list<Group>
     */
    public static function home(User $user, string $tab = 'home'): array
    {
        $main = self::hasHome($user) ? [self::item(route('home'), __('portal.home.title'), 'home', $tab === 'home')] : [];
        $main[] = self::item(route('notices.index'), __('notices.title'), 'bell', $tab === 'notices');

        if (Hosts::managedBy($user)->isNotEmpty()) {
            $main[] = self::item(route('meetings.index'), __('meetings.title'), 'cal', $tab === 'meetings');
        }

        Tickets::handles($user) && $main[] = self::item(route('admin.support'), __('admin.tabs.support'), 'inbox', $tab === 'queue');
        Photos::reviews($user) && $main[] = self::item(route('admin.photos'), __('admin.tabs.photos'), 'user', $tab === 'photos');
        DutyAccess::allows($user) && $main[] = self::item(route('duties.index'), __('duties.title'), 'cal', $tab === 'duties');

        $projects = ProjectAccess::visibleTo($user)->orderByDesc('id')->limit(self::PROJECTS)->get()
            ->map(fn (Project $project): array => self::item(route('projects.show', $project), $project->displayName(), 'system-projects'))->all();
        $systems = [];

        foreach (self::links($user) as $system => $link) {
            if (isset(self::SYSTEM_ICONS[$system])) {
                $systems[] = self::item($link['url'], __('portal.home.open.'.$link['label']), self::SYSTEM_ICONS[$system]);
            }
        }

        return array_values(array_filter([
            ['title' => __('portal.brand'), 'items' => $main],
            ['title' => __('engagements.show.mine'), 'items' => self::engagements($user, $tab)],
            ['title' => __('projects.mine'), 'items' => $projects],
            ['title' => __('portal.home.systems'), 'items' => $systems],
        ], fn (array $group): bool => $group['items'] !== []));
    }

    /**
     * عقود مقدم الخدمة، باسم مشروع كل منها. ولا بند منها لغيره.
     *
     * @return list<Item>
     */
    private static function engagements(User $user, string $tab): array
    {
        return ! $user->isProvider() ? [] : Engagement::where('user_id', $user->id)->with('project')->latest('id')->limit(self::PROJECTS)->get()
            ->map(fn (Engagement $engagement): array => self::item(
                route('engagements.show', $engagement->id), $engagement->project->displayName(), 'contract', $tab === 'engagement-'.$engagement->id,
            ))->all();
    }

    /** صاحب المشروع الواحد من العملاء يبدأ من مشروعه، فلا صفحة رئيسية له. */
    public static function hasHome(User $user): bool
    {
        return self::onlyProject($user) === null;
    }

    public static function onlyProject(User $user): ?Project
    {
        /** @var Collection<int, Project> $projects */
        $projects = $user->isClient() ? ProjectAccess::visibleTo($user)->limit(2)->get() : collect();

        return $projects->count() === 1 ? $projects->first() : null;
    }

    /**
     * ما فُتح من الأنظمة لهذا المستخدم، ونص رابطه.
     *
     * @return array<string, array{url: string, label: string}>
     */
    public static function links(User $user): array
    {
        $links = [];

        if (Access::isAdmin($user)) {
            $links['admin'] = ['url' => route('admin.users'), 'label' => 'users'];
        }

        if (Access::isAdmin($user) || RoleHolders::acting(PortalSystem::Hr, 'hr_officer')->contains($user)) {
            $links['hr'] = ['url' => route('admin.invite'), 'label' => 'invite'];
        }

        if (ContractAccess::staff($user)) {
            $links['legal'] = $links['management'] = ['url' => route('contracts.index'), 'label' => 'contracts'];
        }

        return $links;
    }

    /** @return Item */
    private static function item(string $url, string $label, string $icon, bool $current = false): array
    {
        return ['url' => $url, 'label' => $label, 'icon' => $icon, 'current' => $current];
    }
}
