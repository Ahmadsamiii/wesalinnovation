<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\RoleAssignment;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Help\Tickets;
use App\Support\Roles\RoleName;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** إعدادات حساب صاحبه: بياناته للقراءة، وأمانه، وطلباته إلى الدعم. لا يراها غيره. */
class AccountController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        return view('account.show', [
            'user' => $user,
            'department' => Department::find($user->department_id),
            'roles' => $this->roles($user),
            'methods' => $this->methods($user),
            'codes' => $user->backupCodes()->whereNull('used_at')->count(),
            'counts' => Tickets::counts($user),
            'recent' => SupportTicket::where('user_id', $user->id)->orderByDesc('updated_at')->orderByDesc('id')->limit(3)->get(),
        ]);
    }

    /**
     * أدوار الموظف الممنوحة له باسمها. العميل ومقدم الخدمة لا أدوار لهما.
     *
     * @return list<string>
     */
    private function roles(User $user): array
    {
        return RoleAssignment::where('user_id', $user->id)->orderBy('id')->get()
            ->map(fn (RoleAssignment $row): string => RoleName::full($row->role, $row->system->value))->unique()->values()->all();
    }

    /**
     * طرق التحقق المفعّلة. الحساب الخارجي يتحقق برمز البريد وحده.
     *
     * @return list<string>
     */
    private function methods(User $user): array
    {
        return array_values(array_filter([
            $user->two_factor_mail || ! $user->isStaff() ? 'mail' : null,
            $user->isStaff() && $user->two_factor_secret !== null ? 'app' : null,
        ]));
    }
}
