<?php

namespace App\Support\Templates;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Mail\PortalMail;
use App\Models\Project;
use App\Support\Riyal;
use Closure;

/**
 * بناء رسالة واحدة: مفتوح أثناءه وحده، فلا يتأثر نص الصفحات. فيه يعيد المترجم النص المنشور
 * للقالب بدل نص ملف اللغة، وتُملأ متغيراته من الرسالة نفسها.
 */
final class MessageScope
{
    /** حقول تقبل أكثر من سطر وكلمة بخط غامق. */
    private const BODY = ['lines', 'after'];

    /** @var list<self|null> */
    private static array $open = [];

    /** @var array<string, array{string, string, int}> */
    private readonly array $places;

    private readonly ?string $template;

    /** @var array<string, ?string>|null */
    private ?array $values = null;

    /**
     * @param  (Closure(MessageRef): array<string, mixed>)|null  $contents  نصوص المعاينة بدل المنشور
     * @param  array<string, string>  $samples  قيم المعاينة
     */
    private function __construct(
        private readonly PortalMail $mail, private readonly MessageChannel $channel, private readonly ?Closure $contents = null, private readonly array $samples = [],
    ) {
        $this->template = $channel === MessageChannel::Notice ? $mail->noticeTemplate() : $mail->template();
        $this->places = Catalog::places($channel, $this->template);
    }

    public static function current(): ?self
    {
        return end(self::$open) ?: null;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $build
     * @return T
     */
    public static function run(PortalMail $mail, MessageChannel $channel, Closure $build): mixed
    {
        $open = self::current();

        // الإرسال يفتح النطاق، ثم يطلبه متن الرسالة نفسها.
        return $open?->mail === $mail && $open->channel === $channel ? $build() : self::within(new self($mail, $channel), $build);
    }

    /**
     * @template T
     *
     * @param  Closure(MessageRef): array<string, mixed>  $contents
     * @param  Closure(): T  $build
     * @return T
     */
    public static function preview(PortalMail $mail, MessageChannel $channel, Closure $contents, Closure $build): mixed
    {
        return self::within(new self($mail, $channel, $contents, Samples::values($mail->recipient?->look() ?? 'm')), $build);
    }

    private static function within(?self $scope, Closure $build): mixed
    {
        self::$open[] = $scope;

        try {
            return $build();
        } finally {
            array_pop(self::$open);
        }
    }

    /**
     * نص المفتاح بعد التعديل، أو كما هو.
     *
     * @param  string|array<array-key, mixed>  $line
     * @param  array<string, mixed>  $replace
     * @return string|array<array-key, mixed>
     */
    public function text(string $key, string|array $line, array $replace, string $locale): string|array
    {
        if (is_array($line)) {
            $child = fn (mixed $text, int|string $name): mixed => is_string($text) ? $this->text($key.'.'.$name, $text, $replace, $locale) : $text;

            return $this->covers($key) ? array_combine(array_keys($line), array_map($child, $line, array_keys($line))) : $line;
        }

        [$template, $field, $place] = $this->places[$key] ?? [null, null, 0];
        $value = $template === null ? null : $this->content($template, $locale)[$field] ?? null;

        return match (true) {
            $value === null, $value === true => $line,
            // السطر الأول محذوف. والنص المعدّل كله في موضع أول سطر، والبقية خالية.
            $value === false, $place > 0 => '',
            default => $this->write((string) $value, $field, $replace),
        };
    }

    /**
     * الرسالة بعد ما لا يُكتب في ملف لغة: أسطر زادت أو نقصت، وبيانات تغيّر ترتيبها أو اسمها، وملاحظة أُضيفت.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function shape(array $body): array
    {
        $content = $this->template === null ? [] : $this->content($this->template, app()->getLocale());

        foreach (array_intersect(self::BODY, array_keys($content)) as $field) {
            $body[$field] = array_values(array_filter(explode("\n", implode("\n", $body[$field] ?? [])), filled(...)));
        }

        if (isset($content['facts'])) {
            $body['facts'] = $this->facts($content['facts'], $body['facts'] ?? []);
        }

        if (isset($content['note'])) {
            $body['footer'] = $this->write($content['note'], 'note');
        }

        return $body;
    }

    /**
     * السطر الثاني من الإشعار.
     *
     * @param  array{place: ?string}  $notice
     * @return array{place: ?string}
     */
    public function placed(array $notice): array
    {
        $place = $this->template === null ? null : $this->content($this->template, app()->getLocale())['place'] ?? null;

        return $place === null ? $notice : array_replace($notice, ['place' => $this->write($place, 'place') ?: null]);
    }

    /** حقل من القالب العام بعد تعديله، أو لا شيء إن بقي على أصله. */
    public function general(string $field): mixed
    {
        return $this->content(Catalog::GENERAL, app()->getLocale())[$field] ?? null;
    }

    /** اسم المرسل بلغة الرسالة. */
    public function sender(): string
    {
        return Wording::flat($this->general('sender') ?? GeneralTemplate::sender(app()->getLocale()));
    }

    /** هل كُتب نص هذا المفتاح من «قوالب الرسائل»؟ بياناته مملوءة إذًا، فلا يُعالج كنص ملف اللغة. */
    public static function isWritten(string $key): bool
    {
        $scope = self::current();
        [$template, $field] = $scope?->places[$key] ?? [null, null];

        return $template !== null && isset($scope->content($template, app()->getLocale())[$field]);
    }

    /**
     * روابط التواصل أسفل الرسالة. ما أُخلي لا يظهر.
     *
     * @return array<string, string>
     */
    public function links(): array
    {
        $content = $this->read(new MessageRef($this->channel, Catalog::GENERAL));
        $links = config('portal.links');

        return array_filter(array_combine(array_keys($links), array_map(fn (string $name, string $url): string => $content['link_'.$name] ?? $url, array_keys($links), $links)));
    }

    /**
     * @return array<string, mixed>
     */
    private function content(string $template, string $locale): array
    {
        return $this->read(new MessageRef($this->channel, $template, MessageVariant::of($locale, $this->mail->recipient?->gender?->look() ?? 'x')));
    }

    /**
     * @return array<string, mixed>
     */
    private function read(MessageRef $ref): array
    {
        return $this->contents === null ? Overrides::of($ref) : ($this->contents)($ref);
    }

    private function covers(string $key): bool
    {
        return array_any(array_keys($this->places), fn (string $place): bool => str_starts_with($place, $key.'.'));
    }

    /**
     * @param  array<string, mixed>  $replace
     */
    private function write(string $text, string $field, array $replace = []): string
    {
        $body = in_array($field, self::BODY, true);
        $text = $this->mail->fitted($text);
        $filled = Wording::fill($body ? Wording::bold($text) : Wording::flat($text), function (string $name) use ($replace, $body): string {
            $value = trim((string) preg_replace('/\s+/u', ' ', (string) ($replace[$name] ?? $this->values()[$name] ?? '')));

            // شعار الريال يُرسم في المتن وحده.
            return $body ? $value : Riyal::words($value);
        });

        return implode("\n", array_map(Project::tidy(...), explode("\n", $filled)));
    }

    /**
     * @return array<string, ?string>
     */
    private function values(): array
    {
        return $this->values ??= $this->samples ?: self::within(null, fn (): array => $this->mail->values());
    }

    /**
     * @param  list<array{key: string, label: string}>  $wanted
     * @param  list<array{0: string, 1: ?string, 2?: string}>  $facts
     * @return list<array{string, ?string, string}>
     */
    private function facts(array $wanted, array $facts): array
    {
        // بيان من بيانات الرسالة خلا في هذه المرة لا يُملأ من غيره.
        $own = array_fill_keys(Catalog::factNames((string) $this->template), null);
        $values = $this->samples + array_column($facts, 1, 2) + $own + $this->values();

        return array_map(fn (array $fact): array => [$this->mail->fitted($fact['label']), $values[$fact['key']] ?? null, $fact['key']], $wanted);
    }
}
