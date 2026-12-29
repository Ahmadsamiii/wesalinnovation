<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Models\User;
use App\Support\Audit;
use App\Support\CompanyEmail;
use App\Support\LoginThrottle;
use App\Support\PendingLogin;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => CompanyEmail::signInRules(),
            'password' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
        ], CompanyEmail::signInMessages() + ['password.*' => __('portal.login.password_required')]);
        $email = CompanyEmail::normalize($data['email']);
        $user = User::where('email', $email)->first();

        if (! LoginThrottle::reserve($email)) {
            Audit::record(AuditAction::LoginRefused, $user, $email, ['reason' => 'locked']);
            $this->refuseLocked($email);
        }

        if (! $this->passwordMatches($user, $data['password'])) {
            $this->fail($user, $email);
        }

        LoginThrottle::release($email);

        if (! $user->isActive()) {
            Audit::record(AuditAction::LoginRefused, $user, meta: ['reason' => 'inactive']);

            throw ValidationException::withMessages(['email' => __('portal.login.inactive')]);
        }

        PendingLogin::start($user);
        // تُسجَّل وحدها: كلمة مرور صحيحة لا يتبعها تحقق ثنائي علامة على تسرّبها.
        Audit::record(AuditAction::PasswordAccepted, $user);

        return redirect()->route('two-factor');
    }

    /** يُحسب هاش حتى للبريد المجهول، فلا يكشف زمن الرد أي البريدين مسجّل. */
    private function passwordMatches(?User $user, string $password): bool
    {
        if ($user?->password === null) {
            Hash::make($password);

            return false;
        }

        return Hash::check($password, $user->password);
    }

    private function refuseLocked(string $email): never
    {
        $minutes = max(1, (int) ceil(LoginThrottle::secondsLeft($email) / 60));

        throw ValidationException::withMessages(['email' => trans_choice('portal.login.locked', $minutes)]);
    }

    private function fail(?User $user, string $email): never
    {
        Audit::record(AuditAction::LoginFailed, $user, $email);

        if (LoginThrottle::failed($email)) {
            Audit::record(AuditAction::LoginLocked, $user, $email);
            $this->refuseLocked($email);
        }

        throw ValidationException::withMessages(['email' => __('portal.login.wrong')]);
    }
}
