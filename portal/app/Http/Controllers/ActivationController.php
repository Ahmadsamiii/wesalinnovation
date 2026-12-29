<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\LinkPurpose;
use App\Enums\UserStatus;
use App\Models\AccountLink;
use App\Support\AccountLinks;
use App\Support\Audit;
use App\Support\NewPassword;
use App\Support\SignIn;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
            ])->save();

            return true;
        });

        if (! $activated) {
            return $this->invalid();
        }

        Audit::record(AuditAction::Activated, $user);
        SignIn::complete($user);

        return redirect()->route('setup.methods');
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
