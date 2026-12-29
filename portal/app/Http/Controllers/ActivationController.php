<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\LinkPurpose;
use App\Enums\TwoFactorMethod;
use App\Enums\UserStatus;
use App\Mail\InvitationMail;
use App\Models\AccountLink;
use App\Models\User;
use App\Support\AccountLinks;
use App\Support\Audit;
use App\Support\CompanyEmail;
use App\Support\NewPassword;
use App\Support\SignIn;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

class ActivationController extends Controller
{
    public function show(string $token): View
    {
        $link = $this->link($token);

        return $link === null
            ? $this->invalid()
            : view('auth.activate', ['user' => $link->user, 'token' => $token]);
    }

    public function store(Request $request, string $token): View|RedirectResponse
    {
        if (($link = $this->link($token)) === null) {
            return $this->invalid();
        }

        $user = $link->user;
        $password = NewPassword::validate($request, $user);

        $activated = DB::transaction(function () use ($link, $user, $password): bool {
            if (! AccountLinks::consume($link)) {
                return false;
            }

            $user->forceFill([
                'password' => $password,
                'status' => UserStatus::Active,
                'activated_at' => now(),
                'locale' => app()->getLocale(),
                'two_factor_primary' => $user->isClient() ? TwoFactorMethod::Mail : null,
            ])->save();

            return true;
        });

        if (! $activated) {
            return $this->invalid();
        }

        Audit::record(AuditAction::Activated, $user);
        SignIn::complete($user);

        return redirect()->route($user->isClient() ? 'home' : 'setup.methods');
    }

    /** رابط العميل المنتهي: يطلب غيره ببريده. الرد واحد سواء وُجد الحساب أم لم يوجد. */
    public function resend(Request $request): RedirectResponse
    {
        $email = CompanyEmail::normalize($request->validate(
            ['email' => CompanyEmail::signInRules()],
            CompanyEmail::signInMessages(),
        )['email']);
        $limiter = 'activation:'.sha1($email);
        $user = User::where('email', $email)->first();
        $eligible = $user?->isClient() && $user->status === UserStatus::Invited;

        if ($eligible && ! RateLimiter::tooManyAttempts($limiter, 3)) {
            RateLimiter::hit($limiter, config('portal.lock_minutes') * 60);
            $expires = now()->addHours(config('portal.invite_hours'));
            $url = route('activate', AccountLinks::issue($user, LinkPurpose::Invite, $expires));
            $locale = app()->getLocale();
            Audit::record(AuditAction::Invited, $user);
            defer(fn () => Mail::to($user->email)->locale($locale)->send(new InvitationMail($user, $url)));
        }

        return redirect()->route('login')->with('notice', __('portal.link.sent'));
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
