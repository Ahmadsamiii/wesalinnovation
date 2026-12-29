<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\LinkPurpose;
use App\Mail\PasswordResetMail;
use App\Models\AccountLink;
use App\Models\User;
use App\Support\AccountLinks;
use App\Support\Audit;
use App\Support\CompanyEmail;
use App\Support\LoginThrottle;
use App\Support\NewPassword;
use App\Support\SafeMail;
use App\Support\SignIn;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class PasswordResetController extends Controller
{
    private const PER_WINDOW = 3;

    public function request(): View
    {
        return view('auth.forgot');
    }

    /** الرد واحد سواء وُجد الحساب أم لم يوجد، والبريد يُرسل بعد الرد فلا يكشفه الزمن. */
    public function email(Request $request): RedirectResponse
    {
        $email = CompanyEmail::normalize($request->validate(
            ['email' => CompanyEmail::signInRules()],
            CompanyEmail::signInMessages(),
        )['email']);
        $limiter = 'password-reset:'.sha1($email);

        if (! RateLimiter::tooManyAttempts($limiter, self::PER_WINDOW)) {
            RateLimiter::hit($limiter, config('portal.lock_minutes') * 60);
            $this->sendLink($email);
        } else {
            Audit::record(AuditAction::PasswordResetRequested, email: $email, meta: ['sent' => false]);
        }

        return redirect()->route('password.request')->with('sent_to', $email);
    }

    public function edit(string $token): View
    {
        $link = $this->link($token);

        return $link === null
            ? $this->invalid()
            : view('auth.reset', ['user' => $link->user, 'token' => $token]);
    }

    public function update(Request $request, string $token): View
    {
        if (($link = $this->link($token)) === null) {
            return $this->invalid();
        }

        $user = $link->user;
        $password = NewPassword::validate($request, $user);
        $changed = DB::transaction(function () use ($link, $user, $password): bool {
            if (! AccountLinks::consume($link)) {
                return false;
            }

            $user->forceFill(['password' => $password])->save();
            SignIn::endAllSessions($user);

            return true;
        });

        if (! $changed) {
            return $this->invalid();
        }

        LoginThrottle::clear($user->email);
        Audit::record(AuditAction::PasswordChanged, $user);

        return view('auth.password-changed');
    }

    /** لا يعمل رابط صدر لحساب أُوقف بعده. */
    private function link(string $token): ?AccountLink
    {
        $link = AccountLinks::find($token, LinkPurpose::Reset);

        return $link?->user->isActive() ? $link : null;
    }

    private function invalid(): View
    {
        Audit::record(AuditAction::LinkRejected, meta: ['purpose' => LinkPurpose::Reset->value]);

        return view('auth.link-invalid', ['purpose' => LinkPurpose::Reset]);
    }

    private function sendLink(string $email): void
    {
        $user = User::where('email', $email)->first();

        if ($user === null || ! $user->isActive()) {
            Audit::record(AuditAction::PasswordResetRequested, $user, $email, ['sent' => false]);

            return;
        }

        $expires = now()->addMinutes(config('portal.reset_minutes'));
        $token = AccountLinks::issue($user, LinkPurpose::Reset, $expires);
        $url = route('password.reset', $token);
        $locale = $user->locale ?: app()->getLocale();
        Audit::record(AuditAction::PasswordResetRequested, $user);

        defer(fn () => SafeMail::send($user->inbox(), (new PasswordResetMail($url))->greet($user), $locale, $user->id));
    }
}
