<x-project :project="$project" :user="$user" :role="$role" tab="show">
    <section class="panel" aria-labelledby="summary-title">
        <h2 id="summary-title">{{ __('projects.show.summary') }}</h2>
        <label class="meter">{{ __('projects.show.progress', ['percent' => $progress]) }}
            <progress max="100" value="{{ $progress }}">{{ $progress }}%</progress>
        </label>
        <dl class="rows">
            <div><dt>{{ __('projects.show.phase') }}</dt><dd>{{ $phase ? $phase->text('name') : __('projects.show.all_done') }}</dd></div>
            <div><dt>{{ __('projects.show.day') }}</dt><dd>{{ $day === null ? __('projects.show.not_started') : __('projects.show.day_of', ['day' => $day, 'total' => $project->duration_days]) }}</dd></div>
            <div><dt>{{ __('projects.show.total') }}</dt><dd>{{ __('projects.show.sar', ['amount' => number_format($project->total_halalas / 100)]) }}</dd></div>
            <div><dt>{{ __('projects.show.manager') }}</dt><dd>{{ $project->text('manager_name') }} <bdi dir="ltr">{{ $project->manager_phone }}</bdi></dd></div>
        </dl>
    </section>
    <div class="board lead">
    <section class="panel" aria-labelledby="waiting-title">
        <h2 id="waiting-title">{{ __('projects.show.waiting') }}</h2>
        @php($contract = App\Support\Contracts\Tasks::for($user)->firstWhere('contract_id', $project->contract?->id))
        <ul class="list">
            @if ($contract)
                <li>
                    <div><strong>{{ __('contracts.ui.overview.row') }}</strong><p class="muted">{{ $contract['title'] }}</p></div>
                    <a class="button primary" href="{{ $contract['url'] }}"><x-icon name="doc" /><span>{{ $contract['action'] }}</span></a>
                </li>
            @endif
            @forelse ($waiting as $gate)
                <li>
                    <div><strong>{{ $gate->text('name') }}</strong><p class="muted">{{ __('projects.approvals.due') }} @include('projects._date', ['date' => $gate->due_on])</p></div>
                    <a class="button {{ $contract ? 'secondary' : 'primary' }}" href="{{ route('projects.approvals', $project) }}">{{ __($role === 'owner' ? 'projects.show.decide' : 'projects.show.view') }}</a>
                </li>
            @empty
                @if (! $contract)<li>{{ __('projects.show.nothing_waiting') }}</li>@endif
            @endforelse
        </ul>
    </section>
    @if ($manages)
        @include('projects._manage')
    @endif
    <section class="panel" aria-labelledby="updates-title">
        <h2 id="updates-title">{{ __('projects.show.updates') }}</h2>
        <ul class="list">
            @foreach ($updates as $event)
                <li><strong>{{ __('projects.event.'.$event->type) }}</strong><span class="muted">@include('projects._date', ['date' => $event->created_at->timezone('Asia/Riyadh')])</span></li>
            @endforeach
        </ul>
    </section>
    </div>
</x-project>
