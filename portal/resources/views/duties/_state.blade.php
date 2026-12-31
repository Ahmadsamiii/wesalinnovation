{{-- حالة الموعد بأيقونة ونص ولون. $state واحدة من late وsoon وdoing وopen وdone. --}}
@php([$look, $icon] = ['late' => ['fix', 'warn'], 'soon' => ['wait', 'clock'], 'doing' => ['now', 'clock'], 'done' => ['ok', 'check']][$state] ?? ['off', 'dash'])
<span class="state state-{{ $look }}"><x-icon :name="$icon" />{{ __('duties.state.'.$state) }}</span>
