<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class NewPassword
{
    /** شروط كلمة المرور كما تظهر على الشاشة: الطول، والاختلاف عن السابقة، والتطابق. */
    public static function validate(Request $request, User $user): string
    {
        // bcrypt يتجاهل ما بعد 72 بايت، وهي 36 حرفًا عربيًا، فيُرفض الأطول بدل قصّه.
        $bytes = function (string $attribute, mixed $value, Closure $fail): void {
            if (strlen((string) $value) > 72 || str_contains((string) $value, "\0")) {
                $fail(__('portal.password.long'));
            }
        };
        $different = function (string $attribute, mixed $value, Closure $fail) use ($user): void {
            if ($user->password !== null && Hash::check((string) $value, $user->password)) {
                $fail(__('portal.password.same'));
            }
        };
        $minimum = config('portal.password_min');

        return $request->validate([
            'password' => ['bail', 'required', 'string', $bytes, Password::min($minimum), $different, 'confirmed'],
        ], [
            'password.required' => __('portal.password.required'),
            'password.min' => __('portal.password.short', ['min' => $minimum]),
            'password.confirmed' => __('portal.password.mismatch'),
        ])['password'];
    }
}
