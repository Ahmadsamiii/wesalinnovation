<?php

namespace App\Support\Engagements;

use App\Support\Contracts\StepMoved;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** انتقل عقد الخدمات إلى خطوة أخرى أو صدرت نسخة أحدث، فلا يُنفَّذ ما طُلب من صفحة قديمة. */
class EngagementMoved extends StepMoved
{
    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $text = __('engagements.server.stale');

        return $request->expectsJson()
            ? response()->json(['message' => $text], 409)
            : redirect()->route('engagements.show', $request->route('engagement'))->with('error', $text);
    }
}
