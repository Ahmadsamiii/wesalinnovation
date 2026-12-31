{{-- شريط النشر في أسفل الصفحة ونافذتاه: للقناة كلها، أو لقالب واحد إن ذُكر. pending من Drafts::pending. --}}
@props(['channel', 'pending', 'template' => null])
@php
    $count = count($pending);
    $drafts = collect($pending)->unique(fn (array $item): string => implode('|', $item['ref']->toArray()))->count();
    $wrong = array_values(array_filter($pending, fn (array $item): bool => $item['error'] !== null));
    $to = array_filter([$channel, $template]);
    $place = fn (array $item): string => __('templates.publish.item', ['field' => $item['label'], 'variant' => str_replace(['،', ','], '', $item['variant'])]);
@endphp
<section @class(['pub', 'wrong' => $wrong, 'on' => $count && ! $wrong]) aria-label="{{ __('templates.publish.label') }}">
    <p role="status">
        <x-icon :name="$wrong ? 'warn' : ($count ? 'pen' : 'check')" />
        @if ($wrong)
            <span>{{ trans_choice('templates.publish.wrong', count($wrong)) }} <a class="link-in" href="{{ $wrong[0]['ref']->template === \App\Support\Templates\Catalog::GENERAL ? route('templates.general', $wrong[0]['ref']->variant) : route('templates.show', $wrong[0]['ref']->toArray()) }}">{{ __('templates.publish.go_wrong') }}</a></span>
        @else
            <span>{{ trans_choice('templates.publish.waiting', $count) }}</span>
        @endif
    </p>
    <div>
        @if ($count)<button type="button" class="button secondary" popovertarget="ask-discard"><x-icon name="trash" /><span>{{ trans_choice('templates.discard.button', $drafts) }}</span></button>@endif
        <button type="button" class="button primary" popovertarget="ask-publish" @disabled(! $count || $wrong)><x-icon name="send" /><span>{{ __('templates.publish.button') }}</span></button>
    </div>
</section>
@if ($count)
    <x-templates.dialog id="ask-discard" :title="trans_choice('templates.discard.ask', $drafts)">
        <p>{{ trans_choice('templates.discard.about', $drafts) }}</p>
        <x-slot:go><form method="post" action="{{ route('templates.discard', $to) }}">@csrf<button class="button danger"><x-icon name="trash" /><span>{{ trans_choice('templates.discard.button', $drafts) }}</span></button></form></x-slot:go>
    </x-templates.dialog>
@endif
@if ($count && ! $wrong)
    <x-templates.dialog id="ask-publish" :title="trans_choice('templates.publish.ask', $count)">
        <ul>
            @foreach ($pending as $item)
                <li><strong>{{ $item['name'] }}</strong><span>{{ $place($item) }}</span></li>
            @endforeach
        </ul>
        <p>{{ __('templates.publish.about.'.$channel->value) }}</p>
        <x-slot:go><form method="post" action="{{ route('templates.publish', $to) }}">@csrf<button class="button primary"><x-icon name="send" /><span>{{ __('templates.publish.button') }}</span></button></form></x-slot:go>
    </x-templates.dialog>
@endif
