<section class="panel" aria-labelledby="track-title">
    <h2 id="track-title">{{ __('contracts.ui.track') }}</h2>
    <ol class="track">
        @foreach ($track['steps'] as $step)
            <li class="{{ $step['state'] }}" @if ($step['state'] === 'now') aria-current="step" @endif>
                <i aria-hidden="true">@if ($step['state'] === 'done')<x-icon name="check" />@else{{ $loop->iteration }}@endif</i>
                <span>{{ $step['label'] }}@if ($step['state'] === 'done')<span class="vh"> {{ __('contracts.ui.step_done') }}</span>@endif
                    @if (! empty($step['date']))<small>{{ $step['date'] }}</small>@endif</span>
            </li>
        @endforeach
    </ol>
</section>
