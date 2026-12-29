<?php

namespace App\Http\Controllers;

use App\Enums\PortalSystem;
use App\Models\User;
use App\Support\Access;
use App\Support\Contracts\ContractAccess;
use App\Support\ProjectAccess;
use App\Support\Roles\RoleHolders;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/** صفحة البوابة: كل نظام للمستخدم فيه دور، ودوره الأوسع. */
class HomeController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $projects = ProjectAccess::visibleTo($user)->orderByDesc('id')->get();

        // صاحب المشروع الواحد من العملاء يصل إليه مباشرة.
        if ($user->isClient() && $projects->count() === 1) {
            return redirect()->route('projects.show', $projects->first());
        }

        return view('home', [
            'projects' => $projects,
            'user' => $user,
            'systems' => $this->systems($user),
            'links' => $this->links($user),
            'now' => now('Asia/Riyadh'),
        ]);
    }

    /**
     * النظام والدور الظاهر فيه. مدير النظام يرى الأنظمة كلها.
     *
     * @return array<string, string>
     */
    private function systems(User $user): array
    {
        $own = array_map(fn (array $roles): string => $roles[0], Access::rolesFor($user));

        if (! Access::isAdmin($user)) {
            return $own;
        }

        $all = [];

        foreach (PortalSystem::forAdmin() as $system) {
            $granted = array_intersect($system->assignableRoles(), Access::rolesFor($user)[$system->value] ?? []);
            $all[$system->value] = array_values($granted)[0] ?? 'system_admin';
        }

        return $all;
    }

    /**
     * ما فُتح من الأنظمة لهذا المستخدم، ونص رابطه.
     *
     * @return array<string, array{url: string, label: string}>
     */
    private function links(User $user): array
    {
        $links = [];

        if (Access::isAdmin($user)) {
            $links['admin'] = ['url' => route('admin.users'), 'label' => 'users'];
        }

        if (Access::isAdmin($user) || RoleHolders::acting(PortalSystem::Hr, 'hr_officer')->contains($user)) {
            $links['hr'] = ['url' => route('admin.invite'), 'label' => 'invite'];
        }

        if (Route::has('contracts.index') && class_exists(ContractAccess::class) && ContractAccess::staff($user)) {
            $links['legal'] = $links['management'] = ['url' => route('contracts.index'), 'label' => 'contracts'];
        }

        return $links;
    }
}
