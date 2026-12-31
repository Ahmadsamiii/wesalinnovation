@php
    $channel = $ref->channel;
    $isMail = $channel === \App\Enums\MessageChannel::Mail;
    $icon = $isGeneral ? 'tune' : ($about['system'] === 'account' ? 'user' : 'system-'.$about['system']);
    $word = $channel === \App\Enums\MessageChannel::Notice ? 'notice' : 'message';
@endphp
{{-- أول زر في النموذج هو ما يعمله مفتاح الإدخال، فيحفظ ولا يرسل تجربة. --}}
<button form="editor" hidden></button>
<section class="panel tpl-head">
    <a class="lk back-lk" href="{{ route('templates.index', $channel) }}"><x-icon name="back" /><span>{{ __('template_editor.all.'.$channel->value) }}</span></a>
    <x-panel-head :icon="$icon" :title="$about['name']" :about="$about['when']">
        @if ($isGeneral)
        @elseif (! $channel->isConnected())
            <span class="fixed"><x-icon name="plug" />{{ __('templates.unconnected') }}</span>
        @elseif ($about['locked'])
            <span class="fixed"><x-icon name="lock" />{{ __('templates.locked.'.$word) }}</span>
        @elseif (! $isChannelOn)
            <span class="fixed"><x-icon name="stop" />{{ __('templates.master.'.$channel->value.'.off') }}</span>
        @else
            <x-templates.switch :action="route('templates.toggle', [$channel, $ref->template])" :on="$on" :text="__('template_editor.sending')"><input type="hidden" name="variant" value="{{ $ref->variant->value }}"></x-templates.switch>
        @endif
    </x-panel-head>
    <div class="head-end">
        @if ($about['recipient'])<span class="tag">{{ __('template_editor.reaches', ['name' => $about['recipient']]) }}</span>@endif
        <div>
            @if ($isMail)
                <button class="lk" form="editor" formaction="{{ route('templates.test', $ref->toArray()) }}"><x-icon name="send" /><span>{{ __('template_editor.test.button') }}</span></button>
            @elseif (! $channel->isConnected())
                <span class="fixed"><x-icon name="send" />{{ __('template_editor.test.later') }}</span>
            @endif
            <a class="lk" href="{{ route('templates.history', [$channel, 'template' => $ref->template]) }}"><x-icon name="history" /><span>{{ __('templates.history') }}</span></a>
            <button type="button" class="lk" popovertarget="ask-restore"><x-icon name="undo" /><span>{{ __('template_editor.restore.button') }}</span></button>
        </div>
    </div>
</section>
