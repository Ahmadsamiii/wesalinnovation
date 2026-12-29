<?php

namespace App\Support\Contracts;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** انتقل العقد إلى خطوة أخرى أو صدرت نسخة أحدث، فلا يُنفَّذ ما طُلب من صفحة قديمة. */
class StepMoved extends RuntimeException
{
    /** حالة متوقعة لا تُسجَّل خطأ. */
    public function report(): void {}

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $text = __('contracts.server.stale');

        return $request->expectsJson()
            ? response()->json(['message' => $text], 409)
            : redirect()->route('contract.show', $request->route('project'))->with('error', $text);
    }
}
