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
 * إعداد التحقق الثنائي أول مرة: اختيار البريد أو التطبيق أو كليهما، ثم التأكد مما
 * اختير، ثم الرموز الاحتياطية. الخطوة المنجزة تُحفظ في الجلسة.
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

        $request->session()->put('setup', $this->choice($request));

        return redirect()->route(in_array('app', $request->session()->get('setup.methods'), true) ? 'setup.app' : 'setup.mail');
    }

    /**
     * طريقة واحدة على الأقل. ومن اختار الاثنتين يحدد الأساسية منهما.
     *
     * @return array{methods: list<string>, primary: string}
     */
    private function choice(Request $request): array
    {
        $allowed = [TwoFactorMethod::Mail->value, TwoFactorMethod::App->value];
        $data = $request->validate([
            'methods' => ['required', 'array', 'min:1'],
            'methods.*' => ['distinct', Rule::in($allowed)],
        ], ['methods.*' => __('portal.setup.methods_required'), 'methods.*.*' => __('portal.setup.methods_required')]);
        $methods = array_values($data['methods']);

        if (count($methods) === 1) {
            return ['methods' => $methods, 'primary' => $methods[0]];
        }

        $primary = $request->validate(
            ['primary' => ['required', Rule::in($methods)]],
            ['primary.*' => __('portal.setup.primary_required')],
        )['primary'];

        return ['methods' => $methods, 'primary' => $primary];
    }

    public function app(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard($request, 'methods') ?? $this->unchosen($request, 'app')) {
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

        return in_array('mail', $request->session()->get('setup.methods'), true)
            ? redirect()->route('setup.mail')
            : $this->backupCodes($request);
    }

    public function mail(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->mailGuard($request)) {
            return $redirect;
        }

        if (! EmailCode::hasActive($request->user()) && ($reason = EmailCode::send($request->user())) !== null) {
            session()->now('notice', __('portal.two_factor.'.$reason));
        }

        return view('setup.mail', ['user' => $request->user()]);
    }

    public function resendMail(Request $request): RedirectResponse
    {
        if ($redirect = $this->mailGuard($request)) {
            return $redirect;
        }

        $reason = EmailCode::send($request->user());

        return redirect()->route('setup.mail')
            ->with('notice', __('portal.two_factor.'.($reason ?? 'resent')));
    }

    public function verifyMail(Request $request): RedirectResponse
    {
        if ($redirect = $this->mailGuard($request)) {
            return $redirect;
        }

        $user = $request->user();
        $code = CodeInput::read($request, 6);
        $result = CodeAttempt::run($user, 'mail', fn (): bool => EmailCode::check($user, $code));

        if ($result !== AttemptResult::Passed) {
            return $this->rejected($request, $result, 'mail');
        }

        return $this->backupCodes($request);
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
            'two_factor_secret' => $setup['secret'] ?? null,
            'two_factor_primary' => $setup['primary'],
            'two_factor_mail' => in_array('mail', $setup['methods'], true),
            'two_factor_last_step' => $setup['step'] ?? null,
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

    private function backupCodes(Request $request): RedirectResponse
    {
        $request->session()->put('setup.codes', BackupCodes::generate($request->user()));

        return redirect()->route('setup.codes');
    }

    /** خطوة البريد لمن اختاره، وبعد خطوة التطبيق إن اختارهما. */
    private function mailGuard(Request $request): ?RedirectResponse
    {
        $needs = in_array('app', (array) $request->session()->get('setup.methods'), true) ? 'step' : 'methods';

        return $this->guard($request, $needs) ?? $this->unchosen($request, 'mail');
    }

    private function unchosen(Request $request, string $method): ?RedirectResponse
    {
        return in_array($method, (array) $request->session()->get('setup.methods'), true)
            ? null
            : redirect()->route('setup.methods');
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

        // جلسة بلا اختيار محفوظ (بدأت قبل تحديث) تعود إلى أول خطوة.
        if ($needs !== null && ! $request->session()->has(['setup.methods', 'setup.'.$needs])) {
            return redirect()->route('setup.methods');
        }

        return null;
    }
}
