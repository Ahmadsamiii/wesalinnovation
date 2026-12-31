{{-- الرسالة النصية وWhatsApp كما تظهران في الجوال. --}}
@php
    $locale = $ref->variant->locale();
    $isWhatsapp = $ref->channel === \App\Enums\MessageChannel::Whatsapp;
    [$size, $parts] = \App\Support\Templates\EditorPage::size($sample['text']);
@endphp
<div class="phone" data-part="screen">
    <div class="screen" lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
        <header><i><x-icon :name="$isWhatsapp ? 'whatsapp' : 'chat'" /></i>{{ __('message_templates.brand', [], $locale) }}</header>
        <div class="bub">
            @if (($sample['heading'] ?? '') !== '')<h3>{{ $sample['heading'] }}</h3>@endif
            <p>{{ $isWhatsapp ? \App\Support\Templates\EditorPage::phone($sample['text']) : \App\Support\Riyal::words($sample['text']) }}</p>
            @if (($sample['foot'] ?? '') !== '')<p class="foot">{{ $sample['foot'] }}</p>@endif
        </div>
        @if (($sample['action'] ?? '') !== '')<span class="bub-go"><x-icon name="enter" />{{ $sample['action'] }}</span>@endif
    </div>
    @unless ($isWhatsapp)<p class="sms-n"><x-icon name="chat" /><span>{{ trans_choice('template_editor.preview.letters', $size) }} {{ trans_choice('template_editor.preview.parts', $parts) }}</span></p>@endunless
</div>
