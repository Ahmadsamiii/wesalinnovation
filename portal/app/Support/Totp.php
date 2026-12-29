<?php

namespace App\Support;

/**
 * رمز تطبيق التحقق وفق RFC 6238 (SHA-1، ستة أرقام، 30 ثانية)، وهو ما تقرؤه
 * تطبيقات قوقل ومايكروسوفت وغيرها.
 */
class Totp
{
    private const PERIOD = 30;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function codeAt(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * يقبل الخطوة الحالية وما قبلها وما بعدها لفارق ساعة الجوال، ويعيد رقم الخطوة.
     * لا يُقبل رمز من خطوة استُعملت من قبل.
     */
    public static function matchingStep(string $secret, string $code, ?int $lastStep = null): ?int
    {
        $current = intdiv(now()->getTimestamp(), self::PERIOD);

        foreach ([$current, $current - 1, $current + 1] as $step) {
            if ($step > (int) $lastStep && hash_equals(self::codeAt($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    public static function uri(string $secret, string $account): string
    {
        $issuer = 'Wesal Portal';

        return 'otpauth://totp/'.rawurlencode($issuer).':'.rawurlencode($account)
            .'?secret='.$secret.'&issuer='.rawurlencode($issuer);
    }

    public static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(
            fn (string $chunk): string => self::ALPHABET[bindec(str_pad($chunk, 5, '0'))],
            str_split($bits, 5),
        ));
    }

    private static function base32Decode(string $text): string
    {
        $bits = '';
        foreach (str_split($text) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        $bytes = array_filter(str_split($bits, 8), fn (string $chunk): bool => strlen($chunk) === 8);

        return implode('', array_map(fn (string $chunk): string => chr(bindec($chunk)), $bytes));
    }
}
