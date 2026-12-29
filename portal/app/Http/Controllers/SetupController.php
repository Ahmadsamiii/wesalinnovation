<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\TwoFactorMethod;
use App\Support\AttemptResult;
use App\Support\Audit;
use App\Support\BackupCodes;
use App\Support\CodeAttempt;
use App\Support\CodeInput;
use App\Support\EmailCode;
use App\Support\LoginThrottle;
use App\Support\QrCode;
use App\Support\Totp;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * إعداد التحقق الثنائي أول مرة: اختيار الطريقة الأساسية، ثم التأكد من تطبيق
 * التحقق ومن البريد، ثم الرموز الاحتياطية. الخطوة المنجزة تُحفظ في الجلسة.
 */
class SetupController extends Controller
{
    public function methods(Request $request): View|RedirectResponse
    {
        return $this->guard($request) ?? view('setup.methods', ['user' => $request->user()]);
    }

    public function saveMethods(Request $request): RedirectResponse
    {
        if ($done = $this->guard($request)) {
            return $done;
        }

        $data = $request->validate(
            ['primary' => ['required', Rule::in([TwoFactorMethod::Mail->value, TwoFactorMethod::App->value])]],
            ['primary.*' => __('portal.setup.primary_required')],
        );
        $request->session()->put('setup', ['primary' => $data['primary']]);

        return redirect()->route('setup.app');
    }

    public function app(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard($request, 'primary')) {
            return $redirect;
        }

        $secret = $request->session()->get('setup.secret') ?? Totp::generateSecret();
        $request->session()->put('setup.secret', $secret);

        return view('setup.app', [
            'key' => trim(chunk_split($secret, 4, ' ')),
            'qr' => QrCode::svg(Totp::uri($secret, $request->user()->email)),
        ]);
    }

    public function verifyApp(Request $request): RedirectResponse
    {
        if ($redirect = $this->guard($request, 'secret')) {
            return $redirect;
        }

        $code = CodeInput::read($request, 6);
        $step = null;
        $result = CodeAttempt::run($request->user(), 'app', function () use ($request, $code, &$step): bool {
            return ($step = Totp::matchingStep($request->session()->get('setup.secret'), $code)) !== null;
        });

        if ($result !== AttemptResult::Passed) {
            return $this->rejected($request, $result, 'app');
        }

        $request->session()->put('setup.step', $step);

        return redirect()->route('setup.mail');
    }

    public function mail(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard($request, 'step')) {
            return $redirect;
        }

        if (! EmailCode::hasActive($request->user()) && ($reason = EmailCode::send($request->user())) !== null) {
            session()->now('notice', __('portal.two_factor.'.$reason));
        }

        return view('setup.mail', ['user' => $request->user()]);
    }

    public function resendMail(Request $request): RedirectResponse
    {
        if ($redirect = $this->guard($request, 'step')) {
            return $redirect;
        }

        $reason = EmailCode::send($request->user());

        return redirect()->route('setup.mail')
            ->with('notice', __('portal.two_factor.'.($reason ?? 'resent')));
    }

    public function verifyMail(Request $request): RedirectResponse
    {
        if ($redirect = $this->guard($request, 'step')) {
            return $redirect;
        }

        $user = $request->user();
        $code = CodeInput::read($request, 6);
        $result = CodeAttempt::run($user, 'mail', fn (): bool => EmailCode::check($user, $code));

        if ($result !== AttemptResult::Passed) {
            return $this->rejected($request, $result, 'mail');
        }

        $request->session()->put('setup.codes', BackupCodes::generate($request->user()));

        return redirect()->route('setup.codes');
    }

    public function codes(Request $request): View|RedirectResponse
    {
        return $this->guard($request, 'codes')
            ?? view('setup.codes', ['codes' => $request->session()->get('setup.codes')]);
    }

    public function confirmCodes(Request $request): RedirectResponse
    {
        if ($redirect = $this->guard($request, 'codes')) {
            return $redirect;
        }

        $request->validate(['saved' => ['accepted']], ['saved.*' => __('portal.setup.confirm_saved')]);
        $setup = $request->session()->pull('setup');

        $request->user()->forceFill([
            'two_factor_secret' => $setup['secret'],
            'two_factor_primary' => $setup['primary'],
            'two_factor_last_step' => $setup['step'],
            'two_factor_setup_at' => now(),
        ])->save();
        Audit::record(AuditAction::TwoFactorEnabled, $request->user(), meta: ['primary' => $setup['primary']]);

        return redirect()->route('setup.done');
    }

    public function done(Request $request): View|RedirectResponse
    {
        return $request->user()->needsSetup()
            ? redirect()->route('setup.methods')
            : view('setup.done', ['user' => $request->user()]);
    }

    /** بعد خمس محاولات خاطئة يُقفل الحساب وتنتهي الجلسة، فالرابط المسرَّب لا يكفي للتخمين. */
    private function rejected(Request $request, AttemptResult $result, string $method): RedirectResponse
    {
        if ($result === AttemptResult::Wrong) {
            throw ValidationException::withMessages(['code' => __('portal.two_factor.wrong_'.$method)]);
        }

        $minutes = max(1, (int) ceil(LoginThrottle::secondsLeft($request->user()->email) / 60));
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['email' => trans_choice('portal.login.locked', $minutes)]);
    }

    /** من أكمل الإعداد لا يعيده من هنا، ومن تخطى خطوة يعود إلى أولها. */
    private function guard(Request $request, ?string $needs = null): ?RedirectResponse
    {
        if (! $request->user()->needsSetup()) {
            return redirect()->route('home');
        }

        if ($needs !== null && ! $request->session()->has('setup.'.$needs)) {
            return redirect()->route('setup.methods');
        }

        return null;
    }
}
