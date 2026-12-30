{{-- مهلة قبل الخروج التلقائي: عد تنازلي، وزر للبقاء، وزر للخروج. يعرضها portal.js، والخادم ينهي الجلسة بنفسه إن لم يصله نشاط. --}}
<dialog class="idle" role="alertdialog" data-idle="{{ config('portal.idle_minutes') * 60 }}" data-warn="{{ config('portal.idle_warning_seconds') }}" data-ping="{{ route('session.ping') }}" aria-labelledby="idle-title" aria-describedby="idle-time idle-body">
    <div class="idle-ring" role="timer" aria-live="off">
        <svg viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="53" /><circle class="idle-left" cx="60" cy="60" r="53" pathLength="100" stroke-dasharray="100" /></svg>
        <b data-left>{{ config('portal.idle_warning_seconds') }}</b>
        <span>{{ __('portal.session.seconds') }}</span>
    </div>
    <h2 id="idle-title">{{ __('portal.session.warning_title') }}</h2>
    <p class="vh" id="idle-time">{{ __('portal.session.time', ['seconds' => config('portal.idle_warning_seconds')]) }}</p>
    <p id="idle-body">{{ __('portal.session.warning_body') }}</p>
    <p class="alert alert-error offline" role="alert" hidden>{{ __('portal.offline') }}</p>
    <div class="idle-end">
        <button type="button" class="button primary" data-stay><x-icon name="check" /><span>{{ __('portal.session.stay') }}</span></button>
        <button class="button secondary" form="idle-exit"><x-icon name="exit" /><span>{{ __('portal.sign_out') }}</span></button>
    </div>
    <p class="vh" role="status" data-soon="{{ __('portal.session.soon') }}"></p>
</dialog>
<form id="idle-exit" method="post" action="{{ route('logout') }}" hidden>@csrf</form>
<form id="expire" method="post" action="{{ route('session.expire') }}" hidden>@csrf</form>
