<?php

namespace App\Support\Contracts;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** غيّر أحد نص المادة بعد فتحها، فلا يُحفظ فوقه ما كُتب على نصها القديم. */
class PartMoved extends StepMoved
{
    public function __construct(private readonly string $url)
    {
        parent::__construct();
    }

    /**
     * @param  array<string, mixed>|null  $part  الجزء كما هو محفوظ الآن
     * @param  string  $loaded  بصمته حين فُتح
     */
    public static function unlessSame(?array $part, string $loaded, string $url): void
    {
        if ($part !== null && ! hash_equals(Document::fingerprint($part), $loaded)) {
            throw new self($url);
        }
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => __('contracts.server.part_moved')], 409)
            : redirect()->to($this->url)->with('error', __('contracts.server.part_moved'));
    }
}
