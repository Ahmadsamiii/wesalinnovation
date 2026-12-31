{{-- نوافذ التأكيد: إيقاف القناة، واستعادة نصوصها الأصلية. ونافذتا النشر وحذف المسودات مع شريط النشر. --}}
@if ($channel->isConnected() && $isOn)
    <x-templates.dialog id="ask-stop" :title="__('templates.master.'.$channel->value.'.ask')">
        <p>{{ __('templates.master.'.$channel->value.'.about') }}</p>
        <p>{{ __('templates.master.'.$channel->value.'.rest') }}</p>
        <x-slot:go><form method="post" action="{{ route('templates.channel', $channel) }}">@csrf<input type="hidden" name="on" value="0"><button class="button danger"><x-icon name="stop" /><span>{{ __('templates.master.stop') }}</span></button></form></x-slot:go>
    </x-templates.dialog>
@endif
@php($drafts = collect($pending)->unique(fn (array $item): string => implode('|', $item['ref']->toArray()))->count())
<x-templates.dialog id="ask-restore" :title="__('templates.restore.ask')">
    @if ($drafts || $edited)
        <p>{{ __('templates.restore.about.'.$channel->value) }} {{ $drafts ? trans_choice('templates.restore.drafts', $drafts) : '' }} {{ $edited ? trans_choice('templates.restore.edited.'.$kind, $edited) : '' }}</p>
        <p>{{ __('templates.restore.rest.'.$channel->value) }}</p>
        <x-slot:go><form method="post" action="{{ route('templates.restore', $channel) }}">@csrf<button class="button danger"><x-icon name="undo" /><span>{{ __('templates.restore.confirm') }}</span></button></form></x-slot:go>
    @else
        <p>{{ __('templates.restore.nothing') }}</p>
        <x-slot:go></x-slot:go>
    @endif
</x-templates.dialog>
