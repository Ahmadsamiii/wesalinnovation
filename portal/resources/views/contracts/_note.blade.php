{{-- قالب بطاقة الملاحظة. يملؤه contract-review.js بالنص وحده. --}}
<template id="note-card">
    <article class="note" tabindex="-1">
        <header>
            <span class="avatar" aria-hidden="true" data-f="initial"></span>
            <span><b data-f="name"></b><span class="muted" data-f="title"></span></span>
            <span class="tag" data-f="kind"></span>
        </header>
        <p class="muted" data-f="place"></p>
        <blockquote class="q" data-f="quote"></blockquote>
        <p class="t" data-f="body"></p>
        <p class="muted small" data-f="inside">{{ $t('inside') }}</p>
        <p class="settled" data-f="settled"><x-icon name="check" /><span></span></p>
        <footer>
            <button type="button" class="lk" data-do="show"><x-icon name="eye" /><span>{{ $t('show') }}</span></button>
            <button type="button" class="lk" data-do="change"><x-icon name="pen" /><span>{{ $t('change') }}</span></button>
            <button type="button" class="lk" data-do="delete"><x-icon name="trash" /><span>{{ $t('delete') }}</span></button>
            <button type="button" class="lk" data-do="apply"><x-icon name="check" /><span>{{ $t('apply') }}</span></button>
            <button type="button" class="lk" data-do="done"><x-icon name="check" /><span>{{ $t('done') }}</span></button>
            <a class="lk" data-do="part"><x-icon name="pen" /><span>{{ $t('open_part') }}</span></a>
        </footer>
    </article>
</template>
