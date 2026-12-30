<x-project :project="$project" :user="$user" :role="$role" tab="approvals">
    <p class="muted">{{ __('projects.approvals.rule') }}</p>
    @foreach ($gates as $gate)
        <section class="panel" aria-labelledby="gate-{{ $gate->id }}">
            <div class="panel-head">
                <h2 id="gate-{{ $gate->id }}">{{ $gate->text('name') }}</h2>
                <span class="tag">{{ __('projects.gate.'.$gate->status) }}</span>
            </div>
            <p>{{ $gate->text('criteria') }}</p>
            @foreach ($attached[$gate->id] as $item)
                <p><a class="link" href="{{ route('projects.deliverables', $project) }}">{{ $item->text('name') }}</a></p>
            @endforeach
            @if ($gate->status === 'open')
                {{-- أيام العمل بعد اليوم. --}}
                @php($left = App\Support\Projects\WorkingDays::count(App\Support\Projects\WorkingDays::today()->addDay(), $gate->due_on))
                <p><strong>{{ $left > 0 ? __('projects.approvals.left', ['days' => $left]) : __('projects.approvals.last_day') }}</strong> {{ __('projects.approvals.due') }} @include('projects._date', ['date' => $gate->due_on])</p>
                @if ($role === 'owner')
                    <form class="inline-form" method="post" action="{{ route('projects.gates.decide', [$project, $gate->id]) }}">
                        @csrf
                        <label class="field">{{ __('projects.approvals.note') }}
                            <textarea class="input area" name="note" maxlength="2000" rows="3"></textarea>
                        </label>
                        <div class="decide">
                            <button class="button primary" name="decision" value="approved">{{ __('projects.approvals.approve') }}</button>
                            <button class="button secondary" name="decision" value="changes">{{ __('projects.approvals.request') }}</button>
                        </div>
                    </form>
                @endif
            @elseif ($manages && in_array($gate->status, ['pending', 'changes'], true))
                @if ($blockers[$gate->id] === null)
                    <form method="post" action="{{ route('projects.gates.open', [$project, $gate->id]) }}">
                        @csrf
                        <button class="button primary">{{ __('projects.approvals.open') }}</button>
                    </form>
                @else
                    <p class="muted">{{ __('projects.approvals.blocker.'.$blockers[$gate->id]) }}</p>
                @endif
            @endif
        </section>
    @endforeach
    <section class="panel" aria-labelledby="history-title">
        <h2 id="history-title">{{ __('projects.approvals.history') }}</h2>
        <ul class="list">
            @forelse ($history as $event)
                <li>
                    <div>
                        <strong>{{ __('projects.event.'.$event->type) }}: {{ $gates->firstWhere('code', $event->meta['gate'])?->text('name') }}</strong>
                        <p class="muted">
                            <bdi>{{ $event->user?->displayName() ?? __('projects.approvals.system') }}</bdi>
                            <time datetime="{{ $event->created_at->toIso8601String() }}">{{ $event->created_at->timezone('Asia/Riyadh')->locale(app()->getLocale())->isoFormat('D MMMM YYYY h:mm a') }}</time>
                        </p>
                        @isset($event->meta['note'])
                            <p>{{ $event->meta['note'] }}</p>
                        @endisset
                    </div>
                </li>
            @empty
                <li>{{ __('projects.approvals.no_history') }}</li>
            @endforelse
        </ul>
    </section>
</x-project>
