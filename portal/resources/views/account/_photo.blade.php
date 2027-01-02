@php
    $locale = app()->getLocale();
    $state = $pending ? 'pending' : ($rejected ? 'rejected' : ($photo ? 'approved' : 'none'));
@endphp
<div class="acc-photo" id="photo">
    <span class="acc-avatar" aria-hidden="{{ $photo ? 'false' : 'true' }}">
        @if ($photo)<img src="{{ route('account.photo.show', $photo) }}" alt="{{ __('photos.alt') }}" width="96" height="96">@else{{ mb_substr($user->displayName(), 0, 1) }}@endif
    </span>
    <div class="acc-photo-main">
        <strong>{{ __('photos.title') }}</strong>
        <p>{{ __('photos.state.'.$state, ['reason' => $rejected?->reason]) }}@if ($photo && $state === 'pending') <span class="muted">{{ __('photos.state.approved') }}</span>@endif</p>
        <x-error field="photo" id="photo-error" />
        @if ($pending)
            <form method="post" action="{{ route('account.photo.withdraw') }}">@csrf @method('delete')<button class="button">{{ __('photos.withdraw') }}</button></form>
        @elseif ($next)
            <p>{{ __('photos.next', ['date' => $next->timezone('Asia/Riyadh')->locale($locale)->translatedFormat('j F Y')]) }}</p>
        @else
            <form class="acc-photo-form" method="post" action="{{ route('account.photo.store') }}" enctype="multipart/form-data">
                @csrf
                <input type="file" name="photo" accept="image/jpeg,image/png" required aria-label="{{ __('photos.choose') }}" @error('photo') aria-invalid="true" aria-describedby="photo-error" @enderror>
                <button class="button primary"><x-icon name="send" />{{ __('photos.upload') }}</button>
            </form>
        @endif
        <p class="muted">{{ __('photos.private') }} {{ __('photos.limit') }}</p>
    </div>
    <ul class="acc-rules" aria-label="{{ __('photos.rules.title') }}">
        <h3>{{ __('photos.rules.title') }}</h3>
        @foreach (__('photos.rules.items') as $rule)
            <li><x-icon name="check" /><span>{{ $rule }}</span></li>
        @endforeach
    </ul>
</div>
