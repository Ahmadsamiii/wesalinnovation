<?php

namespace App\Support;

use App\Enums\PortalSystem;
use App\Models\Project;
use App\Models\User;
use App\Support\Contracts\ContractAccess;
use App\Support\Meetings\Hosts;
use App\Support\Roles\RoleHolders;
use Illuminate\Support\Collection;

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
        'approvals' => 'approve', 'needs' => 'list', 'files' => 'folder', 'people' => 'people',
    ];

    private const ADMIN_ICONS = ['users' => 'people', 'roles' => 'key', 'templates' => 'template', 'log' => 'history', 'invite' => 'invite'];

    private const LEGAL_ICONS = ['requests' => 'inbox', 'all' => 'contract', 'templates' => 'template'];

    private const SYSTEM_ICONS = ['admin' => 'people', 'hr' => 'invite', 'legal' => 'contract'];

    /** أكثر من هذا يُفتح من الصفحة الرئيسية. */
    private const PROJECTS = 6;

    /** @return list<Group> */
    public static function project(Project $project, ?string $role, string $tab): array
    {
        $names = ['show', ...($project->contract === null ? [] : ['contract']), 'roadmap', 'deliverables', 'approvals', 'needs', 'files', ...($role === 'viewer' ? [] : ['people'])];

        $items = array_map(fn (string $name): array => ['key' => $name] + self::item(
            route($name === 'contract' ? 'contract.show' : 'projects.'.$name, $project),
            __($name === 'contract' ? 'contracts.ui.tab' : 'projects.tabs.'.$name),
            self::PROJECT_ICONS[$name], $name === $tab), $names);

        return [['title' => $project->displayName(), 'items' => $items]];
    }

    /** @return list<Group> */
    public static function admin(User $user, string $tab): array
    {
        $names = Access::isAdmin($user) ? ['users', 'roles', 'templates', 'log'] : ['invite'];
        $items = array_map(fn (string $name): array => self::item(route($name === 'templates' ? 'templates.index' : 'admin.'.$name), __('admin.tabs.'.$name), self::ADMIN_ICONS[$name], $name === $tab), $names);

        return [['title' => __('admin.title'), 'items' => $items]];
    }

    /** @return list<Group> */
    public static function legal(string $tab): array
    {
        $urls = [
            'requests' => route('contracts.index', ['tab' => 'requests']), 'all' => route('contracts.index', ['tab' => 'all']),
            'templates' => route('contracts.templates'),
        ];
        $items = [];

        foreach ($urls as $name => $url) {
            $items[] = self::item($url, __('contracts.ui.nav_'.$name), self::LEGAL_ICONS[$name], $name === $tab);
        }

        return [['title' => __('contracts.ui.system'), 'items' => $items]];
    }

    /**
     * الصفحة الرئيسية والإشعارات والمواعيد: المشاريع، وما فُتح من الأنظمة.
     *
     * @return list<Group>
     */
    public static function home(User $user, string $tab = 'home'): array
    {
        $main = self::hasHome($user) ? [self::item(route('home'), __('portal.home.title'), 'home', $tab === 'home')] : [];
        $main[] = self::item(route('notices.index'), __('notices.title'), 'bell', $tab === 'notices');

        if (Hosts::managedBy($user)->isNotEmpty()) {
            $main[] = self::item(route('meetings.index'), __('meetings.title'), 'cal', $tab === 'meetings');
        }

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
            ['title' => __('projects.mine'), 'items' => $projects],
            ['title' => __('portal.home.systems'), 'items' => $systems],
        ], fn (array $group): bool => $group['items'] !== []));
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
