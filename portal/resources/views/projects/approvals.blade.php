@push('head')
    <link rel="stylesheet" href="{{ asset('css/countdown.css') }}">
    <script src="{{ asset('js/countdown.js') }}" defer></script>
@endpush
@php($historyIcons = ['gate_opened' => 'flag', 'gate_approved' => 'check', 'gate_changes' => 'pen', 'gate_implicit' => 'clock'])
<x-project :project="$project" :user="$user" :role="$role" tab="approvals">
    {{-- المهلة المفتوحة تذكر قاعدتها بنفسها للمالك. --}}
    @unless ($role === 'owner' && $gates->contains('status', 'open'))
        <p class="muted">{{ __('projects.approvals.rule') }}</p>
    @endunless
    {{-- ما ينتظر الرد أولًا، ثم بقية النقاط بترتيب المشروع. --}}
    @foreach ($gates->sortBy(fn ($gate) => $gate->status !== 'open') as $gate)
        <section class="panel gate-{{ $gate->status }}" aria-labelledby="gate-{{ $gate->id }}">
            <x-panel-head icon="flag" id="gate-{{ $gate->id }}" :title="$gate->text('name')" :about="$gate->text('criteria')">
                <x-state :of="$gate->status" :text="__('projects.gate.'.$gate->status)" />
            </x-panel-head>
            @if ($attached[$gate->id]->isNotEmpty())
                <div class="links">
                    @foreach ($attached[$gate->id] as $item)
                        <a class="chip-button" href="{{ route('projects.deliverables', $project) }}"><x-icon name="box" />{{ $item->text('name') }}</a>
                    @endforeach
                </div>
            @endif
            @if ($gate->status === 'open')
                <x-countdown :window="App\Support\Projects\ReplyWindow::of($project, $gate)" :small="$role !== 'owner'" />
                @if ($role === 'owner')
                    <form class="inline-form" method="post" action="{{ route('projects.gates.decide', [$project, $gate->id]) }}">
                        @csrf
                        <label class="field">{{ __('projects.approvals.note') }}
                            <textarea class="input area" name="note" maxlength="2000" rows="3"></textarea>
                        </label>
                        <div class="decide">
                            <button class="button primary" name="decision" value="approved"><x-icon name="check" /><span>{{ __('projects.approvals.approve') }}</span></button>
                            <button class="button secondary" name="decision" value="changes"><x-icon name="pen" /><span>{{ __('projects.approvals.request') }}</span></button>
                        </div>
                    </form>
                @endif
            @elseif ($manages && in_array($gate->status, ['pending', 'changes'], true))
                @if ($blockers[$gate->id] === null)
                    <form method="post" action="{{ route('projects.gates.open', [$project, $gate->id]) }}">
                        @csrf
                        <button class="button primary"><x-icon name="flag" /><span>{{ __('projects.approvals.open') }}</span></button>
                    </form>
                @else
                    <p class="calm"><x-icon name="clock" /><span>{{ __('projects.approvals.blocker.'.$blockers[$gate->id]) }}</span></p>
                @endif
            @endif
        </section>
    @endforeach
    <section class="panel" aria-labelledby="history-title">
        <x-panel-head icon="history" id="history-title" :title="__('projects.approvals.history')" />
        <ul class="steps">
            @forelse ($history as $event)
                <li>
                    <span class="step-mark"><x-icon :name="$historyIcons[$event->type]" /></span>
                    <div>
                        <strong>{{ __('projects.event.'.$event->type) }}: {{ $gates->firstWhere('code', $event->meta['gate'])?->text('name') }}</strong>
                        <p class="muted">
                            <bdi>{{ $event->user?->displayName() ?? __('projects.approvals.system') }}</bdi>
                            <time datetime="{{ $event->created_at->toIso8601String() }}">{{ $event->created_at->timezone('Asia/Riyadh')->locale(app()->getLocale())->isoFormat(\App\Support\DayFormat::moment()) }}</time>
                        </p>
                        @isset($event->meta['note'])
                            <p class="said" dir="auto">{{ $event->meta['note'] }}</p>
                        @endisset
                    </div>
                </li>
            @empty
                <li class="muted">{{ __('projects.approvals.no_history') }}</li>
            @endforelse
        </ul>
    </section>
</x-project>
