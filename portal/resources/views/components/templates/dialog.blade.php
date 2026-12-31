{{-- نافذة تأكيد يفتحها زر فيه popovertarget باسمها، فتعمل بلا سكربت. وtemplates.js يفتحها فوق الصفحة ويحصر التنقل فيها. --}}
@props(['id', 'title'])
<dialog class="ask-box" id="{{ $id }}" popover role="alertdialog" aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-about">
    <h2 id="{{ $id }}-title">{{ $title }}</h2>
    <div class="ask-text" id="{{ $id }}-about">{{ $slot }}</div>
    <div class="ask-go">
        {{ $go }}
        <button type="button" class="button secondary" autofocus popovertarget="{{ $id }}" popovertargetaction="hide"><x-icon name="close" /><span>{{ __('templates.cancel') }}</span></button>
    </div>
</dialog>
