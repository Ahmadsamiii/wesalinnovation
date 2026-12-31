<?php

namespace App\Support\Templates;

use App\Enums\MessageChannel;

/** نصوص الرسائل النصية وWhatsApp، وأصلها نص البريد نفسه مختصرًا. لا تُرسل قبل ربط المزود. */
final class ShortTemplate
{
    /**
     * @return list<Field>
     */
    public static function fields(MessageRef $ref): array
    {
        return $ref->channel === MessageChannel::Sms ? [new Field('text', 'text', 600, true)] : [
            new Field('heading', 'line', 60), new Field('text', 'text', 1000, true), new Field('foot', 'line', 60), new Field('action', 'line', 25),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function original(MessageRef $ref): array
    {
        $mail = Catalog::original(new MessageRef(MessageChannel::Mail, $ref->template, $ref->variant));
        $brand = app('translator')->original('message_templates.brand', $ref->variant->locale());
        $heading = rtrim(Wording::flat($mail['subject']), '.');
        $end = '{'.self::extra($ref)[0].'}';

        return $ref->channel === MessageChannel::Sms ? ['text' => $brand.': '.$heading.': '.$end] : [
            'heading' => $heading, 'text' => $mail['lines'].($end === '{code}' ? "\n*{code}*" : ''), 'foot' => $brand, 'action' => $mail['action'] ?? '',
        ];
    }

    /**
     * الرمز أو الرابط، وليسا من بيانات البريد.
     *
     * @return list<string>
     */
    public static function extra(MessageRef $ref): array
    {
        return $ref->channel->isConnected() ? [] : [in_array($ref->template, ['account.code', 'contract.sign_code', 'engagement.sign_code'], true) ? 'code' : 'link'];
    }

    /**
     * زر WhatsApp يفتح الرابط، فلا يلزم ذكره في نصه.
     *
     * @return array<string, string>
     */
    public static function required(MessageRef $ref): array
    {
        $name = self::extra($ref)[0];

        return $ref->channel === MessageChannel::Sms || $name === 'code' ? [$name => 'text'] : [];
    }
}
