<?php

namespace App\Support\Templates;

use Illuminate\Http\Request;

/** ما اختير في قائمة القوالب: كلمة البحث، والمستلم، والحالة، والنظام المعروض كاملًا. وما لا يُعرف يُهمل. */
final class TemplateFilter
{
    public const STATES = ['draft', 'edited', 'off'];

    private function __construct(
        public readonly string $q = '', public readonly string $who = '', public readonly string $state = '', public readonly string $system = '',
    ) {}

    public static function of(Request $request): self
    {
        $read = fn (string $name): string => is_string($value = $request->query($name)) ? trim(mb_substr(mb_scrub($value), 0, 100)) : '';
        $audiences = array_unique(array_merge(...array_values(config('message_templates.audiences'))));
        $known = fn (string $name, array $values): string => in_array($read($name), $values, true) ? $read($name) : '';

        return new self($read('q'), $known('who', $audiences), $known('state', self::STATES), $known('system', array_keys(__('message_templates.systems'))));
    }

    /** بحث أو تصفية، فتظهر النتائج كلها بلا اختصار. */
    public function isActive(): bool
    {
        return $this->q !== '' || $this->who !== '' || $this->state !== '';
    }

    /**
     * ما يبقى في الرابط، وقد يُغيَّر منه شيء.
     *
     * @param  array<string, string>  $change
     * @return array<string, string>
     */
    public function query(array $change = []): array
    {
        return array_filter($change + get_object_vars($this), fn (string $value): bool => $value !== '');
    }
}
