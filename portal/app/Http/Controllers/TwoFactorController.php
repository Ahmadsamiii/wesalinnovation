<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\TwoFactorMethod;
use App\Models\User;
use App\Support\AttemptResult;
use App\Support\Audit;
use App\Support\BackupCodes;
use App\Support\CodeAttempt;
use App\Support\CodeInput;
use App\Support\EmailCode;
use App\Support\LoginThrottle;
use App\Support\PendingLogin;
use App\Support\SignIn;
use App\Support\Totp;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TwoFactorController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if (($user = PendingLogin::user()) === null) {
            return $this->restart();
        }

        $method = $this->method($user);

        if ($method === TwoFactorMethod::Mail && ! EmailCode::hasActive($user) && ($reason = EmailCode::send($user)) !== null) {
            session()->now('notice', __('portal.two_factor.'.$reason));
        }

        return view('auth.two-factor', ['user' => $user, 'method' => $method]);
    }

    public function options(): View|RedirectResponse
    {
        if (($user = PendingLogin::user()) === null) {
            return $this->restart();
        }

        return view('auth.two-factor-options', ['user' => $user, 'methods' => $this->methods($user)]);
    }

    public function choose(Request $request): RedirectResponse
    {
        if (($user = PendingLogin::user()) === null) {
            return $this->restart();
        }

        $allowed = array_map(fn (TwoFactorMethod $method) => $method->value, $this->methods($user));
        $data = $request->validate(['method' => ['required', Rule::in($allowed)]]);
        $request->session()->put('two_factor_method', $data['method']);

        return redirect()->route('two-factor');
    }

    public function resend(): RedirectResponse
    {
        if (($user = PendingLogin::user()) === null) {
            return $this->restart();
        }

        if (! in_array(TwoFactorMethod::Mail, $this->methods($user), true)) {
            return redirect()->route('two-factor');
        }

        $reason = EmailCode::send($user);

        return redirect()->route('two-factor')
            ->with('notice', __('portal.two_factor.'.($reason ?? 'resent')));
    }

    public function verify(Request $request): RedirectResponse
    {
        if (($user = PendingLogin::user()) === null) {
            return $this->restart();
        }

        $method = $this->method($user);
        $code = CodeInput::read($request, $method === TwoFactorMethod::Backup ? 8 : 6);
        $result = CodeAttempt::run($user, $method->value, fn (): bool => $this->codeMatches($user, $method, $code));

        return match ($result) {
            AttemptResult::Passed => $this->signIn($user),
            AttemptResult::Wrong => back()->withErrors(['code' => __('portal.two_factor.wrong_'.$method->value)]),
            AttemptResult::Locked => $this->locked(LoginThrottle::secondsLeft($user->email)),
        };
    }

    private function signIn(User $user): RedirectResponse
    {
        SignIn::complete($user);

        return $user->needsSetup() ? redirect()->route('setup.methods') : redirect()->intended(route('home'));
    }

    /**
     * ما اختاره صاحب الحساب من الطرق. من لم يكمل الإعداد يتحقق برمز البريد وحده قبل أن يكمله.
     *
     * @return list<TwoFactorMethod>
     */
    private function methods(User $user): array
    {
        if ($user->needsSetup() || ! $user->isStaff()) {
            return [TwoFactorMethod::Mail];
        }

        return array_values(array_filter([
            $user->two_factor_mail ? TwoFactorMethod::Mail : null,
            $user->two_factor_secret !== null ? TwoFactorMethod::App : null,
            TwoFactorMethod::Backup,
        ]));
    }

    private function method(User $user): TwoFactorMethod
    {
        $chosen = TwoFactorMethod::tryFrom((string) session('two_factor_method'));
        $primary = $user->needsSetup() || ! $user->isStaff() ? TwoFactorMethod::Mail : $user->two_factor_primary;

        return in_array($chosen, $this->methods($user), true) ? $chosen : $primary;
    }

    private function codeMatches(User $user, TwoFactorMethod $method, string $code): bool
    {
        return match ($method) {
            TwoFactorMethod::Mail => EmailCode::check($user, $code),
            TwoFactorMethod::App => $this->appCodeMatches($user, $code),
            TwoFactorMethod::Backup => $this->backupCodeMatches($user, $code),
        };
    }

    private function appCodeMatches(User $user, string $code): bool
    {
        $step = Totp::matchingStep((string) $user->two_factor_secret, $code, $user->two_factor_last_step);

        if ($step === null) {
            return false;
        }

        // تحديث مشروط: الرمز الواحد لا يُقبل مرتين ولو وصل طلبان معًا.
        return User::whereKey($user->id)
            ->where(fn ($query) => $query->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $step))
            ->update(['two_factor_last_step' => $step]) === 1;
    }

    private function backupCodeMatches(User $user, string $code): bool
    {
        if (! BackupCodes::consume($user, $code)) {
            return false;
        }

        Audit::record(AuditAction::BackupCodeUsed, $user);

        return true;
    }

    private function locked(int $seconds): RedirectResponse
    {
        PendingLogin::forget();

        return redirect()->route('login')->withErrors([
            'email' => trans_choice('portal.login.locked', max(1, (int) ceil($seconds / 60))),
        ]);
    }

    private function restart(): RedirectResponse
    {
        PendingLogin::forget();

        return redirect()->route('login');
    }
}
