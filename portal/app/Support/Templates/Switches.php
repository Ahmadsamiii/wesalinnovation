<?php

namespace App\Support\Templates;

use App\Enums\AuditAction;
use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Models\MessageChange;
use App\Models\MessageSwitch;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/** إيقاف الإرسال وتشغيله: لكل قالب، ولكل قناة مفتاح رئيسي. */
final class Switches
{
    /** هل تُرسل رسائل هذا القالب الآن؟ اللازم للدخول والأمان يُرسل دائمًا، وكذلك ما لم يُسجَّل في الفهرس. */
    public static function sends(MessageChannel $channel, ?string $template): bool
    {
        if ($template === null || ! Catalog::has($channel, $template) || Catalog::isLocked($template)) {
            return true;
        }

        return self::isChannelOn($channel) && Overrides::isOn($channel, $template);
    }

    /** هل يصل خبر هذا القالب إلى صاحبه، بالبريد أو في مركز الإشعارات؟ */
    public static function reaches(string $template): bool
    {
        return self::sends(MessageChannel::Mail, $template) || self::sends(MessageChannel::Notice, $template);
    }

    public static function isChannelOn(MessageChannel $channel): bool
    {
        return Overrides::isOn($channel, MessageSwitch::EVERY);
    }

    /**
     * @param  string|null  $template  لا قالب: القناة كلها
     *
     * @throws PublishRefused إن كانت الرسالة لا تتوقف
     */
    public static function set(User $by, MessageChannel $channel, ?string $template, bool $on): void
    {
        if ($template !== null && (! in_array($template, Catalog::keys($channel), true) || Catalog::isLocked($template))) {
            throw new PublishRefused(__('message_templates.errors.locked'));
        }

        $place = ['channel' => $channel, 'template' => $template ?? MessageSwitch::EVERY];

        DB::transaction(function () use ($by, $place, $on): void {
            $before = MessageSwitch::where($place)->lockForUpdate()->first()?->is_on ?? true;

            if ($before === $on) {
                return;
            }

            MessageSwitch::updateOrCreate($place, ['is_on' => $on, 'updated_by' => $by->id]);
            MessageChange::create($place + ['variant' => MessageVariant::All, 'action' => $on ? 'start' : 'stop', 'user_id' => $by->id]);
            Audit::record($on ? AuditAction::MessagesStarted : AuditAction::MessagesStopped, $by, meta: ['channel' => $place['channel']->value, 'template' => $place['template']]);
        }, Publisher::ATTEMPTS);

        Overrides::forget();
    }
}
