<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountKind;
use App\Enums\PortalSystem;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use App\Support\Access;
use App\Support\CompanyEmail;
use App\Support\Roles\RoleHolders;
use App\Support\Staff\Invitations;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** دعوة موظف جديد، أو تجديد دعوة من لم يفعّل حسابه. */
class InvitationController extends Controller
{
    public function create(Request $request): View
    {
        $admin = $this->allowed($request);

        return view('admin.invite', [
            'user' => $request->user(),
            'admin' => $admin,
            'departments' => Department::orderBy('id')->get(),
            // من بطاقة الموظف تُملأ البيانات السابقة لتجديد دعوته.
            'person' => $admin ? User::where('kind', AccountKind::Staff)->where('status', UserStatus::Invited)
                ->find($request->integer('user')) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $admin = $this->allowed($request);
        $gender = $request->input('gender');
        $data = $request->validate(Invitations::rules(is_string($gender) ? $gender : null), CompanyEmail::messages() + [
            'gender.*' => __('portal.setup.gender_required'),
            'name_en.not_regex' => __('admin.invite.latin'),
            'job_title_en.not_regex' => __('admin.invite.latin'),
            'honorific.*' => __('admin.invite.honorific_invalid'),
        ]);
        $person = Invitations::save($data, $request->user());

        if ($person === null) {
            return redirect()->route('admin.invite')->withInput()->with('error', __(Invitations::isPending($data['email']) ? 'admin.invite.admin_only' : 'admin.invite.exists'));
        }

        $sent = Invitations::send($person, $request->user());

        return ($admin ? redirect()->route('admin.user', $person) : redirect()->route('admin.invite'))
            ->with($sent ? 'notice' : 'error', __($sent ? 'admin.invite.sent' : 'admin.invite.not_sent'));
    }

    /** هل الداعي مدير النظام؟ ومن ليس مديرًا ولا يقوم بدور الموارد البشرية يُجاب 404. */
    private function allowed(Request $request): bool
    {
        $admin = Access::isAdmin($request->user());
        abort_unless($admin || RoleHolders::acting(PortalSystem::Hr, 'hr_officer')->contains($request->user()), 404);

        return $admin;
    }
}
