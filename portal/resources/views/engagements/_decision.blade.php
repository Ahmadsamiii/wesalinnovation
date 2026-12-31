{{-- قرار من ينتظره العقد: الاعتماد أو التوقيع، أو إعادته بملاحظة. وعلى الجوال زره في شريط ثابت أسفل الشاشة. --}}
@php
    $t = fn (string $key): string => __('engagements.show.'.$key);
    $seen = ['step' => $engagement->step, 'version' => $engagement->current_version_id];
@endphp
<section class="panel decision" aria-labelledby="decision-title">
    <x-panel-head :icon="$can['sign'] ? 'pen' : 'flag'" id="decision-title" :title="$t($internal ? 'decision' : 'signing')" />
    <p>{{ \App\Support\Engagements\EngagementScreen::fit('decide.'.$engagement->step, $engagement) }}</p>
    @if ($can['sign'])
        <a class="button primary" href="{{ route('engagements.sign', $engagement) }}"><x-icon name="pen" /><span>{{ $t('sign.'.($internal ? 'company' : 'person')) }}</span></a>
    @else
        <form id="decision" method="post" action="{{ route('engagements.approve', $engagement) }}">
            @csrf
            @foreach ($seen as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <button class="button primary"><x-icon name="approve" /><span>{{ $t('approve') }}</span></button>
        </form>
    @endif
    @include('engagements._return')
    @include('engagements._cancel')
</section>
