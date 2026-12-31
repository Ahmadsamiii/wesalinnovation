<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountKind;
use App\Enums\PortalSystem;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Support\Roles\ProjectHandover;
use App\Support\Roles\RoleChanges;
use App\Support\Roles\RoleName;
use App\Support\Staff\Suspension;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** موظفو وصال وأدوارهم. حسابات العملاء تُدار من شاشة أشخاص المشروع. */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = mb_strtolower(trim(is_string($request->query('q')) ? Str::limit($request->query('q'), 100, '') : ''));
        $people = User::query()->where('kind', AccountKind::Staff)
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                foreach (['name', 'name_en', 'email'] as $column) {
                    $query->orWhereRaw('instr(lower('.$column.'), ?) > 0', [$search]);
                }
            }))
            ->orderBy('name')->orderBy('id')->simplePaginate(30)->withQueryString();

        return view('admin.users', [
            'user' => $request->user(),
            'people' => $people,
            'search' => $search,
            'roles' => RoleAssignment::whereIn('user_id', $people->pluck('id'))->orderBy('id')->get()->groupBy('user_id'),
        ]);
    }

    public function show(Request $request, User $user): View
    {
        abort_unless($user->isStaff(), 404);
        $held = $this->held($user);
        $only = array_filter($held, fn (string $pair): bool => $this->isOnly($user, $pair));

        return view('admin.user', [
            'user' => $request->user(),
            'person' => $user,
            'held' => $held,
            'department' => Department::find($user->department_id),
            'only' => $only,
            // الأدوار التي تشغر إن أُوقف الحساب.
            'vacated' => implode(__('admin.backups.separator'), array_map(fn (string $pair): string => RoleName::of(explode('.', $pair)[1]), $only)),
            'openProjects' => ProjectHandover::open($user)->exists(),
        ]);
    }

    public function roles(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);
        $data = $request->validate([
            'seen' => ['present', 'nullable', 'string', 'max:2000'],
            'roles' => ['array'],
            'roles.*' => ['array'],
            'roles.*.*' => ['string', 'max:40'],
        ]);

        $result = RoleChanges::save($user, $data['roles'] ?? [], $request->user(), $data['seen'] ?? '');

        if ($result->refused()) {
            return redirect()->route('admin.user', $user)->with('error', __('admin.roles.refused.'.$result->reason, [
                'role' => $result->blocked === null ? '' : RoleName::of($result->blocked[1]),
            ]));
        }

        $moved = $result->projectsTo === null ? '' : ' '.__('admin.roles.moved', ['name' => $result->projectsTo->displayName()]);

        // من سحب صلاحيته بنفسه لا يفتح هذه الشاشة بعد الآن.
        $lost = $user->is($request->user()) && in_array(['admin', 'system_admin'], $result->revoked, true);

        return ($lost ? redirect()->route('home') : redirect()->route('admin.user', $user))
            ->with('notice', __($result->changed() ? 'admin.roles.saved' : 'admin.roles.same').$moved);
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);
        $reason = Suspension::suspend($user, $request->user());

        return redirect()->route('admin.user', $user)->with(
            $reason === null ? 'notice' : 'error',
            __($reason === null ? 'admin.user.suspended' : 'admin.user.refused.'.$reason),
        );
    }

    public function restore(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);
        $done = Suspension::restore($user, $request->user());

        return redirect()->route('admin.user', $user)
            ->with($done ? 'notice' : 'error', __($done ? 'admin.user.restored' : 'admin.user.not_suspended'));
    }

    /**
     * أدواره الممنوحة بصيغة «النظام.الدور»، بترتيب واحد دائمًا.
     *
     * @return list<string>
     */
    private function held(User $user): array
    {
        return array_values(array_filter(explode(',', RoleChanges::fingerprint(RoleAssignment::where('user_id', $user->id)->get()))));
    }

    private function isOnly(User $user, string $pair): bool
    {
        [$system, $role] = explode('.', $pair);

        return RoleChanges::isLast($user, PortalSystem::from($system), $role);
    }
}
