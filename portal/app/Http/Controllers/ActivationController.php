<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\Gender;
use App\Enums\Honorific;
use App\Enums\LinkPurpose;
use App\Enums\TwoFactorMethod;
use App\Enums\UserStatus;
use App\Mail\InvitationMail;
use App\Models\AccountLink;
use App\Models\User;
use App\Support\AccountLinks;
use App\Support\Audit;
use App\Support\CompanyEmail;
use App\Support\Contracts\ContractMails;
use App\Support\Engagements\EngagementTasks;
use App\Support\NewPassword;
use App\Support\SafeMail;
use App\Support\SignIn;
use App\Support\Staff\InviteRenewal;
use App\Support\Theme;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

class ActivationController extends Controller
{
    public function show(string $token): View
    {
        $link = $this->link($token);

        return $link === null
            ? $this->invalid()
            : view('auth.activate', ['user' => $link->user, 'token' => $token, 'askName' => self::needsLatinName($link->user)]);
    }

    public function store(Request $request, string $token): View|RedirectResponse
    {
        if (($link = $this->link($token)) === null) {
            return $this->invalid();
        }

        $user = $link->user;
        $profile = $this->profile($request, $user);
        $password = NewPassword::validate($request, $user);

        $activated = DB::transaction(function () use ($link, $user, $password, $profile): bool {
            if (! AccountLinks::consume($link)) {
                return false;
            }

            AccountLinks::revoke($user, LinkPurpose::Invite);
            $user->forceFill($profile + [
                'password' => $password,
                'status' => UserStatus::Active,
                'activated_at' => now(),
                'locale' => app()->getLocale(),
                'two_factor_primary' => $user->isStaff() ? null : TwoFactorMethod::Mail,
            ])->save();

            return true;
        }, 3);

        if (! $activated) {
            return $this->invalid();
        }

        Audit::record(AuditAction::Activated, $user);
        SignIn::complete($user);
        // بعد التفعيل يصل المالك طلب بيانات الجهة لإعداد العقد.
        ContractMails::restart($user);
        ContractMails::details($user);

        return redirect()->to($this->landing($user));
    }

    /** بعد التفعيل: مقدم الخدمة إلى العقد الذي ينتظره، ومن يعمل للشركة إلى إعداد حسابه، وغيرهما إلى الرئيسية. */
    private function landing(User $user): string
    {
        $waiting = $user->isProvider() ? EngagementTasks::for($user)->first() : null;

        return $waiting['url'] ?? route($user->isStaff() ? 'setup.methods' : 'home');
    }

    /** الرابط المنتهي: يطلب صاحبه غيره ببريد حسابه. الرد واحد سواء وُجد الحساب أم لم يوجد. */
    public function resend(Request $request): RedirectResponse
    {
        $email = CompanyEmail::normalize($request->validate(
            ['email' => CompanyEmail::signInRules()],
            CompanyEmail::signInMessages(),
        )['email']);
        $limiter = 'activation:'.sha1($email);
        $user = User::where('email', $email)->first();

        if (InviteRenewal::allows($user) && ! RateLimiter::tooManyAttempts($limiter, 3)) {
            RateLimiter::hit($limiter, config('portal.lock_minutes') * 60);
            $expires = now()->addHours(config('portal.invite_hours'));
            $url = route('activate', AccountLinks::add($user, LinkPurpose::Invite, $expires));
            $locale = app()->getLocale();
            Audit::record(AuditAction::Invited, $user, meta: ['with' => 'expired_link']);
            defer(fn () => SafeMail::send($user->inbox(), new InvitationMail($user, $url), $locale, $user->id));
        }

        return redirect()->route('login')->with('notice', __('portal.link.sent'));
    }

    /**
     * ما يختاره المدعو أول مرة: منه صيغة المخاطبة في البوابة ورسائلها.
     *
     * @return array<string, string>
     */
    private function profile(Request $request, User $user): array
    {
        $rules = [
            'gender' => ['required', Rule::enum(Gender::class)],
            'honorific' => ['required', Honorific::rule($request->input('gender'))],
            'theme' => ['nullable', Rule::in(Theme::THEMES)],
        ];

        // من اختار الإنجليزية وليس له اسم لاتيني يكتبه، وإلا خوطب بلا اسم.
        if (self::needsLatinName($user)) {
            $rules['name_en'] = ['required', 'string', 'max:100', "regex:/^\\p{Latin}[\\p{Latin} .'\\-]*$/u"];
        }

        $profile = $request->validate($rules, [
            'gender.*' => __('portal.setup.gender_required'),
            'honorific.*' => __('portal.setup.honorific_required'),
            'name_en.*' => __('portal.setup.name_en_required'),
        ]);

        return ['theme' => $profile['theme'] ?? Theme::LIGHT] + $profile;
    }

    private static function needsLatinName(User $user): bool
    {
        return app()->getLocale() === 'en' && blank($user->name_en) && preg_match('/\p{Arabic}/u', $user->name) === 1;
    }

    private function invalid(): View
    {
        Audit::record(AuditAction::LinkRejected, meta: ['purpose' => LinkPurpose::Invite->value]);

        return view('auth.link-invalid', ['purpose' => LinkPurpose::Invite]);
    }

    private function link(string $token): ?AccountLink
    {
        $link = AccountLinks::find($token, LinkPurpose::Invite);

        return $link?->user->status === UserStatus::Invited ? $link : null;
    }
}
