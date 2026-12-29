<div class="milestone">
    <div>
        <strong>{{ __('projects.roadmap.gate', ['name' => $gate->text('name')]) }}</strong>
        <p class="muted">{{ $gate->text('criteria') }}</p>
        <p class="muted">
            {{ __('projects.show.on_day', ['day' => $gate->working_day]) }}
            @if ($project->kickoff_date)
                {{ __('projects.roadmap.planned') }} @include('projects._date', ['date' => App\Support\Projects\WorkingDays::add($project->kickoff_date, $gate->working_day - 1)])
            @endif
            @if ($gate->status === 'approved')
                {{ __('projects.roadmap.actual') }} @include('projects._date', ['date' => $gate->decided_at->timezone('Asia/Riyadh')])
            @endif
        </p>
    </div>
    <span class="tag">{{ __('projects.gate.'.$gate->status) }}</span>
</div>
