<?php

namespace App\Support\Intake;

use Illuminate\Http\Request;

/** HMAC-SHA256 بالسر المشترك على «الوقت.الجسم الخام»، وبنافذة خمس دقائق. */
class Signature
{
    public static function valid(Request $request): bool
    {
        $secret = (string) config('intake.secret');
        $time = (string) $request->header('X-Wesal-Timestamp');
        $given = (string) $request->header('X-Wesal-Signature');

        if ($secret === '' || preg_match('/\A[0-9]{9,11}\z/', $time) !== 1) {
            return false;
        }

        if (abs(now()->getTimestamp() - (int) $time) > config('intake.tolerance_seconds')) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $time.'.'.$request->getContent(), $secret), $given);
    }
}
