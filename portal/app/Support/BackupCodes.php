<?php

namespace App\Support;

use App\Models\User;

class BackupCodes
{
    /**
     * يلغي الرموز السابقة وينشئ رموزًا جديدة من ثمانية أرقام. تُعرض مرة واحدة.
     *
     * @return list<string>
     */
    public static function generate(User $user): array
    {
        $user->backupCodes()->delete();
        $codes = [];

        while (count($codes) < config('portal.backup_codes')) {
            $codes[str_pad((string) random_int(0, 99_999_999), 8, '0', STR_PAD_LEFT)] = true;
        }

        $codes = array_map(strval(...), array_keys($codes));
        $user->backupCodes()->createMany(
            array_map(fn (string $code): array => ['code_hash' => Hmac::of($code)], $codes),
        );

        return $codes;
    }

    /** كل رمز يعمل مرة واحدة: التحديث المشروط يمنع استعماله مرتين في طلبين متزامنين. */
    public static function consume(User $user, string $code): bool
    {
        return $user->backupCodes()
            ->where('code_hash', Hmac::of($code))
            ->whereNull('used_at')
            ->update(['used_at' => now()]) === 1;
    }
}
