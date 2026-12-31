{{-- حالة العقد لمن لا ينتظره الآن، ومعها ما يبقى له من أفعال: لمدير المشروع إرساله وإلغاؤه ومواعيده، ولمقدم الخدمة نسخته ومشروعه. --}}
@php
    $t = fn (string $key): string => __('engagements.show.'.$key);
    $icon = ['draft' => 'pen', 'returned' => 'note', 'preparing' => 'note', 'blocked' => 'warn', 'upcoming' => 'approve', 'active' => 'approve', 'cancelled' => 'stop'][$state['key']] ?? 'clock';
@endphp
<section class="panel" aria-labelledby="state-title">
    <x-panel-head :icon="$icon" id="state-title" :title="$state['title']" />
    @foreach ($state['lines'] as $line)
        <p>{{ $line }}</p>
    @endforeach
    @if ($missing !== [])
        <p><strong>{{ $t('missing') }}</strong></p>
        <ul class="needed">
            @foreach ($missing as $gap)
                <li>{{ $gap['text'] }}</li>
            @endforeach
        </ul>
    @endif
    @if ($can['send'] && $missing === [])
        <form method="post" action="{{ route('engagements.send', $engagement) }}">
            @csrf
            <input type="hidden" name="step" value="{{ $engagement->step }}">
            <input type="hidden" name="version" value="{{ $engagement->current_version_id }}">
            <button class="button primary"><x-icon name="send" /><span>{{ \App\Support\Engagements\EngagementScreen::fit('send.'.$next, $engagement) }}</span></button>
        </form>
    @endif
    @if ($can['edit'])
        <a class="{{ $missing === [] ? 'lk' : 'button primary' }}" href="{{ route('engagements.edit', $engagement) }}"><x-icon name="pen" /><span>{{ $t('edit') }}</span></a>
    @endif
    @if ($opens)
        <a class="button primary" href="{{ route('projects.show', $project) }}"><x-icon name="system-projects" /><span>{{ $t('project') }}</span></a>
    @endif
    @if (! $internal && $engagement->isDone())
        <a class="button {{ $opens ? 'secondary' : 'primary' }}" href="{{ route('engagements.pdf', $engagement) }}"><x-icon name="down" /><span>{{ $t('copy') }}</span></a>
    @endif
    @includeWhen($can['launch'], 'engagements._launch')
    @includeWhen($can['extend'], 'engagements._extend')
    @if ($can['return'])
        @include('engagements._return')
    @endif
    @include('engagements._cancel')
    @if ($can['end'])
        @include('contracts._ask', [
            'action' => route('engagements.end', $engagement), 'icon' => 'stop', 'field' => 'reason', 'seen' => ['step' => $engagement->step],
            'label' => $t('end'), 'noteLabel' => $t('end_reason'), 'send' => $t('end_send'), 'about' => $t('end_about'),
        ])
    @endif
</section>
