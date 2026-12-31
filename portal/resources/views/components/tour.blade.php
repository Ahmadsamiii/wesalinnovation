{{-- جولة تعريفية: كل خطوة تضيء عنصرها وتشير إليه. تظهر مرة لكل حساب، وتُعاد من قائمة الحساب. يعرضها tour.js. --}}
@props(['user', 'name'])
@if (App\Support\Tour::offered($user))
@push('head')
    <link rel="stylesheet" href="{{ asset('css/tour.css') }}">
    <script src="{{ asset('js/tour.js') }}" defer></script>
@endpush
<dialog class="tour" data-tour-name="{{ $name }}" data-url="{{ route('tour') }}" aria-label="{{ __('guide.tour.label') }}" @if (App\Support\Tour::starts($user, $name)) data-start @endif>
    <div class="tour-spot" aria-hidden="true"></div>
    @foreach (App\Support\Tour::steps($name) as $step)
        <div class="tour-card" data-target="{{ $step['target'] }}" tabindex="-1" hidden>
            <span class="tour-arrow" aria-hidden="true"></span>
            <button class="tool tour-close" type="button" data-do="end" aria-label="{{ __('guide.tour.close') }}"><x-icon name="close" /></button>
            <p class="tour-count" data-text="{{ __('guide.tour.step') }}"></p>
            <h2>{{ $step['title'] }}</h2>
            <p>{{ $step['body'] }}</p>
            <div class="tour-dots" aria-hidden="true"></div>
            <div class="tour-end">
                <button class="lk" type="button" data-do="end" data-skip><x-icon name="close" /><span>{{ __('guide.tour.skip') }}</span></button>
                <button class="button secondary" type="button" data-do="back"><x-icon name="previous" /><span>{{ __('guide.tour.back') }}</span></button>
                <button class="button primary" type="button" data-do="next"><span data-next>{{ __('guide.tour.next') }}</span><span data-finish>{{ __('guide.tour.finish') }}</span><x-icon name="next" /></button>
            </div>
        </div>
    @endforeach
</dialog>
@endif
