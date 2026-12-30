<?php

namespace App\Http\Controllers;

use App\Enums\PortalSystem;
use App\Models\User;
use App\Support\Access;
use App\Support\ProjectAccess;
use App\Support\SideNav;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** صفحة البوابة: كل نظام للمستخدم فيه دور، ودوره الأوسع. */
class HomeController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        // صاحب المشروع الواحد من العملاء يصل إليه مباشرة.
        $only = SideNav::onlyProject($user);

        if ($only !== null) {
            return redirect()->route('projects.show', $only);
        }

        return view('home', [
            'projects' => ProjectAccess::visibleTo($user)->orderByDesc('id')->get(),
            'user' => $user,
            'systems' => $this->systems($user),
            'links' => SideNav::links($user),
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
}
