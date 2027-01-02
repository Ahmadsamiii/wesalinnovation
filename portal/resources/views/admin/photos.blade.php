@push('head')
    <link rel="stylesheet" href="{{ asset('css/account.css') }}">
@endpush
<x-admin tab="photos" :user="$user" :about="__('photos.review.about')">
    <section class="panel" aria-label="{{ __('photos.review.title') }}">
        @forelse ($photos as $photo)
            <article class="acc-review" aria-label="{{ $photo->user->displayName() }}">
                <img src="{{ route('account.photo.show', $photo) }}" alt="{{ $photo->user->displayName() }}" width="160" height="160">
                <div>
                    <h3><bdi>{{ $photo->user->displayName() }}</bdi></h3>
                    <p class="muted">{{ __('photos.review.sent') }} @include('admin._time', ['date' => $photo->created_at->timezone('Asia/Riyadh')])</p>
                    <p><strong>{{ __('photos.review.check') }}</strong></p>
                    <ul class="acc-rules">
                        @foreach (array_slice(__('photos.rules.items'), 0, 6) as $rule)
                            <li><x-icon name="check" /><span>{{ $rule }}</span></li>
                        @endforeach
                    </ul>
                    @if (App\Support\Photos\Photos::mayReview($user, $photo))
                        <div class="acc-review-actions">
                        <form method="post" action="{{ route('admin.photos.approve', $photo) }}">@csrf<button class="button primary"><x-icon name="approve" />{{ __('photos.review.approve') }}</button></form>
                        <form method="post" action="{{ route('admin.photos.reject', $photo) }}">
                            @csrf
                            <label class="reason"><span class="muted">{{ __('photos.review.reason') }}</span>
                                <input class="input" name="reason" maxlength="300" required aria-describedby="reason-hint-{{ $photo->id }}">
                                <small id="reason-hint-{{ $photo->id }}" class="muted">{{ __('photos.review.reason_hint') }}</small>
                            </label>
                            <button class="button"><x-icon name="warn" />{{ __('photos.review.reject') }}</button>
                        </form>
                        </div>
                    @endif
                </div>
            </article>
        @empty
            <p class="muted">{{ __('photos.review.empty') }}</p>
        @endforelse
    </section>
</x-admin>
