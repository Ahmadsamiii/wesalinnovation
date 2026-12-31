{{--
    لوحة التوقيع: رسمه أو صورته مع الموافقة. لعقد المشروع وعقد الخدمات.
    $action و$heading و$submit، و$hidden ما رآه الموقّع، و$key مفتاح ما يبقى من الرسم في التبويب.
--}}
@php($t = fn (string $key): string => __('contracts.ui.sign.'.$key))
@push('head')
    <script src="{{ asset('js/contract-common.js') }}" defer></script>
    <script src="{{ asset('js/signature-ink.js') }}" defer></script>
    <script src="{{ asset('js/signature-photo.js') }}" defer></script>
    <script src="{{ asset('js/contract-sign.js') }}" defer></script>
@endpush
<section class="panel" aria-labelledby="pad-title">
    <x-panel-head icon="pen" id="pad-title" :title="$heading" />
    <noscript><p class="alert alert-error">{{ $t('scripts') }}</p></noscript>
    <form class="col" id="sign-form" method="post" action="{{ $action }}" data-key="sign.{{ $key }}">
        @csrf
        @foreach ($hidden as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <input type="hidden" name="strokes" value="{{ old('strokes') }}">
        <input type="hidden" name="image" disabled>
        @include('contracts._signing')
        <p class="alert alert-error" role="alert" data-sign-error data-empty="{{ $t('empty') }}" data-empty-photo="{{ $t('photo_empty') }}" data-full="{{ $t('full') }}" hidden></p>
        <label class="check"><input class="ok" type="checkbox" name="consent" value="1" required @checked(old('consent'))>{{ $t('consent') }}</label>
        <button class="button primary"><x-icon name="pen" /><span>{{ $submit }}</span></button>
        <p class="muted small">{{ $t('code_next') }}</p>
    </form>
</section>
