<?php

namespace App\Support;

use App\Enums\LinkPurpose;
use App\Models\AccountLink;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/** روابط التفعيل واستعادة كلمة المرور: كل رابط لمرة واحدة، ولمدة محدودة، وتُحفظ بصمتها فقط. */
class AccountLinks
{
    public static function issue(User $user, LinkPurpose $purpose, CarbonInterface $expiresAt): string
    {
        self::revoke($user, $purpose);

        return self::add($user, $purpose, $expiresAt);
    }

    /** رابط إضافي لا يُبطل ما قبله: لرسائل تصل تباعًا، فيعمل زر كل رسالة منها حتى يُستعمل واحد. */
    public static function add(User $user, LinkPurpose $purpose, CarbonInterface $expiresAt): string
    {
        $token = Str::random(64);

        AccountLink::create([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'token_hash' => Hmac::of($token),
            'expires_at' => $expiresAt,
        ]);

        return $token;
    }

    public static function find(string $token, LinkPurpose $purpose): ?AccountLink
    {
        return AccountLink::with('user')
            ->where('token_hash', Hmac::of($token))
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();
    }

    /** يستهلك الرابط مرة واحدة: من سبق غيره إليه وحده يمضي. */
    public static function consume(AccountLink $link): bool
    {
        return AccountLink::whereKey($link->id)->whereNull('used_at')->update(['used_at' => now()]) === 1;
    }

    /** يُبطل كل رابط غير مستعمل من هذا النوع لهذا الحساب. */
    public static function revoke(User $user, LinkPurpose $purpose): void
    {
        AccountLink::where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);
    }
}
