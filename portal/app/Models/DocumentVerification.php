<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/** رمز التحقق من وثيقة: عقد مشروع أو عقد خدمات. يُنشأ عند أول ملف يخرج منها، ولا يتغير بعد ذلك. */
#[Fillable(['code', 'kind', 'subject_id'])]
class DocumentVerification extends Model
{
    public const CONTRACT = 'contract';

    public const ENGAGEMENT = 'engagement';

    /** حروف بلا ما يشتبه بغيره (0 وO و1 وI)، ليسهل نقل الرمز باليد. */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function kindOf(Model $subject): string
    {
        return $subject instanceof Engagement ? self::ENGAGEMENT : self::CONTRACT;
    }

    public static function codeFor(Model $subject): string
    {
        $kind = self::kindOf($subject);
        $found = self::where(['kind' => $kind, 'subject_id' => $subject->getKey()])->value('code');

        return $found ?? self::issue($kind, $subject->getKey());
    }

    /** الوثيقة التي يخصها هذا الرمز، أو لا شيء. */
    public function subject(): Contract|Engagement|null
    {
        return $this->kind === self::ENGAGEMENT ? Engagement::find($this->subject_id) : Contract::find($this->subject_id);
    }

    private static function issue(string $kind, int $subject, int $attempt = 1): string
    {
        try {
            return self::create(['code' => self::random(), 'kind' => $kind, 'subject_id' => $subject])->code;
        } catch (QueryException $error) {
            // رمز مكرر أو وثيقة سبقتها عملية أخرى: يُقرأ ما كُتب، وتتوقف المحاولات عند الثالثة.
            $found = self::where(['kind' => $kind, 'subject_id' => $subject])->value('code');

            return $found ?? ($attempt < 3 ? self::issue($kind, $subject, $attempt + 1) : throw $error);
        }
    }

    private static function random(): string
    {
        $text = '';

        for ($i = 0; $i < 10; $i++) {
            $text .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return substr($text, 0, 5).'-'.substr($text, 5);
    }
}
