@props(['title', 'step' => null])
<div class="heading">
    <h2>{{ $title }}</h2>
    {{ $slot }}
    @if ($step)
        <p class="vh">{{ __('portal.setup.step', ['step' => $step]) }}</p>
        <div class="progress progress-{{ $step }}" aria-hidden="true"><i></i></div>
    @endif
</div>
