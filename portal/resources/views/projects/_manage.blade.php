<section class="panel" aria-labelledby="manage-title">
    <h2 id="manage-title">{{ __('projects.manage.title') }}</h2>
    @if (in_array($project->status, ['awaiting_contract', 'delivered', 'support'], true))
        <form method="post" action="{{ route('projects.advance', $project) }}">
            @csrf
            <input type="hidden" name="from" value="{{ $project->status }}">
            <button class="button secondary">{{ __('projects.manage.advance.'.$project->status) }}</button>
        </form>
    @endif
    @if (in_array($project->status, ['contract_signed', 'in_progress'], true) && ! $project->gates()->whereNotNull('opened_at')->exists())
        <form class="inline-form" method="post" action="{{ route('projects.kickoff', $project) }}">
            @csrf
            <label class="field">{{ __('projects.manage.kickoff') }}
                <input class="input" type="date" name="date" value="{{ $project->kickoff_date?->toDateString() }}" required>
            </label>
            <button class="button secondary">{{ __('projects.manage.save') }}</button>
        </form>
    @endif
    @if ($project->kickoff_date)
        <p>{{ __('projects.manage.kickoff') }}: @include('projects._date', ['date' => $project->kickoff_date])</p>
    @endif
</section>
