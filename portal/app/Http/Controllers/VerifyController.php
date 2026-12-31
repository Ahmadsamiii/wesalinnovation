<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\DocumentVerification;
use App\Models\Engagement;
use App\Support\Verification\Mark;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** صفحة التحقق التي يفتحها رمز QR في الوثيقة. بلا حساب، وبلا أسماء الأطراف ولا بيانات المشروع. */
class VerifyController extends Controller
{
    public function __invoke(Request $request, string $code): Response
    {
        $record = DocumentVerification::where('code', self::normal($code))->first();
        $subject = $record?->subject();

        if ($subject === null) {
            return response()->view('verify.missing', status: 404);
        }

        in_array($request->query('l'), ['ar', 'en'], true) && app()->setLocale($request->query('l'));

        return response()->view('verify.show', $this->facts($record, $subject, $request->boolean('d')));
    }

    /** الرمز بلا شرطة أو بحروف صغيرة يُقرأ كما لو كُتب على أصله. */
    private static function normal(string $code): string
    {
        $text = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));

        return strlen($text) === 10 ? substr($text, 0, 5).'-'.substr($text, 5) : strtoupper($code);
    }

    /**
     * @return array<string, mixed>
     */
    private function facts(DocumentVerification $record, Contract|Engagement $subject, bool $draftFile): array
    {
        $signed = $subject->isDone();
        $outside = $subject instanceof Contract && $subject->isOutside();
        $cancelled = $subject instanceof Engagement && $subject->isCancelled();
        $ended = $subject instanceof Engagement && $subject->ended_at !== null;
        // ملف المسودة يبقى مسودة في نظر من يمسحه، ولو وُقّع العقد بعده.
        $state = match (true) {
            $draftFile => 'draft', $cancelled => 'cancelled', $ended => 'ended', $signed => 'signed', default => 'draft',
        };

        return [
            'kind' => $record->kind,
            'code' => $record->code,
            'state' => $state,
            'about' => $draftFile && $signed ? 'copy' : ($outside && $state === 'signed' ? 'outside' : $state),
            'signedNumber' => $signed ? $subject->number : null,
            'number' => $state === 'draft' ? Mark::reference($record->code) : $subject->number,
            'date' => $signed && $state !== 'draft' && $subject->effective_at !== null ? Mark::date($subject->effective_at, app()->getLocale()) : null,
            'dateLabel' => $outside ? 'registered' : 'date',
            'fingerprint' => $signed && $state !== 'draft' ? $subject->signed_hash : null,
        ];
    }
}
