<?php

namespace App\Support\Duties;

use App\Enums\DutyKind;
use Illuminate\Http\Request;

/** ما اختاره القارئ في القائمة: التبويب، والنوع، والحالة. القيم المجهولة تعود إلى الأصل. */
final readonly class DutyFilter
{
    public const TABS = ['dated', 'events', 'standing'];

    public const STATES = ['all', 'late', 'soon', 'doing', 'done'];

    public function __construct(public string $tab = 'dated', public ?DutyKind $kind = null, public string $state = 'all') {}

    public static function from(Request $request): self
    {
        $read = fn (string $name): string => is_string($request->query($name)) ? $request->query($name) : '';

        return new self(
            in_array($read('tab'), self::TABS, true) ? $read('tab') : 'dated',
            DutyKind::tryFrom($read('kind')),
            in_array($read('state'), self::STATES, true) ? $read('state') : 'all',
        );
    }

    /**
     * رابط القائمة بهذا الترشيح، وما يُغيَّر فيه يُمرَّر.
     *
     * @param  array<string, string|null>  $change
     */
    public function url(array $change = []): string
    {
        $query = array_filter(array_replace([
            'tab' => $this->tab === 'dated' ? null : $this->tab, 'kind' => $this->kind?->value, 'state' => $this->state === 'all' ? null : $this->state,
        ], $change), fn (?string $value): bool => $value !== null && $value !== '');

        return route('duties.index', $query);
    }
}
