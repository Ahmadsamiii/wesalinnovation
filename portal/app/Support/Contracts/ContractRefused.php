<?php

namespace App\Support\Contracts;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** سبب يمنع الخطوة، ويظهر لمن طلبها. رسالته مفتاح في lang/contracts.server.refused. */
class ContractRefused extends RuntimeException
{
    /**
     * @param  array<string, string|int>  $with
     */
    public function __construct(public readonly string $reason, public readonly array $with = [])
    {
        parent::__construct($reason);
    }

    public function text(): string
    {
        return __('contracts.server.refused.'.$this->reason, $this->with);
    }

    /** حالة متوقعة لا تُسجَّل خطأ. */
    public function report(): void {}

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $this->text()], 422)
            : back()->withInput($request->except('authorization', 'strokes'))->with('error', $this->text());
    }
}
