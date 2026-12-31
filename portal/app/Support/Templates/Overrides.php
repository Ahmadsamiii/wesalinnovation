<?php

namespace App\Support\Templates;

use App\Enums\MessageChannel;
use App\Models\MessageSwitch;
use App\Models\MessageText;
use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * المنشور من التعديلات ومفاتيح الإرسال، تُقرأ مرة واحدة لكل طلب. تعذّر القراءة لا يوقف رسالة:
 * يعود النص الأصلي، ويُعد كل مفتاح مشغّلًا.
 */
final class Overrides
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $texts = null;

    /** @var array<string, bool>|null */
    private ?array $switches = null;

    private bool $warned = false;

    /**
     * @return array<string, mixed> الحقول المعدلة وحدها
     */
    public static function of(MessageRef $ref): array
    {
        $store = app(self::class);
        $store->texts ??= $store->read(fn (): array => MessageText::all()->mapWithKeys(
            fn (MessageText $text): array => [implode('|', $text->ref()->toArray()) => $text->content ?? []],
        )->all());

        return $store->texts[implode('|', $ref->toArray())] ?? [];
    }

    public static function isOn(MessageChannel $channel, string $template): bool
    {
        $store = app(self::class);
        $store->switches ??= $store->read(fn (): array => MessageSwitch::all()->mapWithKeys(
            fn (MessageSwitch $switch): array => [$switch->channel->value.'|'.$switch->template => $switch->is_on],
        )->all());

        return $store->switches[$channel->value.'|'.$template] ?? true;
    }

    /** بعد النشر أو تغيير مفتاح في الطلب نفسه. */
    public static function forget(): void
    {
        app()->forgetInstance(self::class);
    }

    /**
     * @param  Closure(): array<string, mixed>  $rows
     * @return array<string, mixed>
     */
    private function read(Closure $rows): array
    {
        try {
            return $rows();
        } catch (Throwable $error) {
            $this->warned || Log::warning('Message templates unavailable', ['error' => $error::class]);
            $this->warned = true;

            return [];
        }
    }
}
