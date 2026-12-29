<dialog class="idle" data-idle="{{ config('portal.idle_minutes') * 60 }}" data-ping="{{ route('session.ping') }}" aria-labelledby="idle-title">
    <h2 id="idle-title">{{ __('portal.session.warning_title') }}</h2>
    <p>{{ __('portal.session.warning_body') }}</p>
    <button type="button" class="button primary" data-stay>{{ __('portal.session.stay') }}</button>
</dialog>
<form id="expire" method="post" action="{{ route('session.expire') }}" hidden>@csrf</form>
