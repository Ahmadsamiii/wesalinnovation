<x-shell :title="$project->displayName()" :user="$user">
    @php($english = app()->getLocale() === 'en')
    @php($day = fn ($date) => $date->timezone('Asia/Riyadh')->locale(app()->getLocale())->isoFormat('D MMMM YYYY'))
    <section class="hero">
        <h1>{{ $project->displayName() }}</h1>
        <p>{{ __('projects.status.'.$project->status) }}</p>
    </section>
    <div class="page">
        @if (session('notice'))
            <p class="alert alert-success" role="status">{{ session('notice') }}</p>
        @endif
        @if ($manages)
            <p><a class="link" href="{{ route('projects.people', $project) }}">{{ __('projects.people.title') }}</a></p>
        @endif
        <section class="panel" aria-labelledby="summary-title">
            <h2 id="summary-title">{{ __('projects.show.summary') }}</h2>
            <dl class="rows">
                @if ($approval)
                    <div><dt>{{ __('projects.show.ref') }}</dt><dd><bdi>{{ $approval->ref }}</bdi></dd></div>
                    <div><dt>{{ __('projects.show.approved_on') }}</dt><dd>{{ $day($approval->approved_at) }}</dd></div>
                @endif
                <div><dt>{{ __('projects.show.duration') }}</dt><dd>{{ __('projects.show.working_days', ['days' => $project->duration_days]) }}</dd></div>
                <div><dt>{{ __('projects.show.total') }}</dt><dd>{{ __('projects.show.sar', ['amount' => number_format($project->total_halalas / 100)]) }}</dd></div>
                <div><dt>{{ __('projects.show.manager') }}</dt><dd>{{ $project->text('manager_name') }} <bdi dir="ltr">{{ $project->manager_phone }}</bdi></dd></div>
            </dl>
        </section>
        <section class="panel" aria-labelledby="path-title">
            <h2 id="path-title">{{ __('projects.show.path') }}</h2>
            @foreach ($project->phases->sortBy('position') as $phase)
                <details class="phase" @if ($loop->first) open @endif>
                    <summary><strong>{{ $phase->text('name') }}</strong> <span class="muted">{{ $phase->text('schedule') }}</span></summary>
                    <ul class="list">
                        @foreach ($project->tasks->where('project_phase_id', $phase->id)->sortBy('code') as $task)
                            <li>
                                <div><strong>{{ $task->text('name') }}</strong><p class="muted">{{ $task->text('description') }}</p></div>
                                <span class="tag">{{ __('projects.task.'.$task->status) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endforeach
        </section>
        <section class="panel" aria-labelledby="gates-title">
            <h2 id="gates-title">{{ __('projects.show.gates') }}</h2>
            <ul class="list">
                @foreach ($project->gates->sortBy('working_day') as $gate)
                    <li>
                        <div><strong>{{ $gate->text('name') }}</strong><p class="muted">{{ $gate->text('criteria') }}</p><p class="muted">{{ __('projects.show.on_day', ['day' => $gate->working_day]) }}</p></div>
                        <span class="tag">{{ __('projects.gate.'.$gate->status) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
        <section class="panel" aria-labelledby="deliverables-title">
            <h2 id="deliverables-title">{{ __('projects.show.deliverables') }}</h2>
            <ul class="list">
                @foreach ($project->deliverables as $deliverable)
                    <li><strong>{{ $deliverable->text('name') }}</strong><span class="tag">{{ __('projects.deliverable.'.$deliverable->status) }}</span></li>
                @endforeach
            </ul>
        </section>
        <section class="panel" aria-labelledby="needs-title">
            <h2 id="needs-title">{{ __('projects.show.needs') }}</h2>
            <ul class="list">
                @foreach ($project->needs->sortBy('position') as $need)
                    <li><strong>{{ $need->text('name') }}</strong><span class="tag">{{ __($need->done_at ? 'projects.need.done' : 'projects.need.open') }}</span></li>
                @endforeach
            </ul>
        </section>
        <section class="panel" aria-labelledby="payments-title">
            <h2 id="payments-title">{{ __('projects.show.payments') }}</h2>
            <ul class="list">
                @foreach ($project->payments as $payment)
                    <li>
                        <div><strong>{{ __('projects.show.sar', ['amount' => number_format($payment->amount_halalas / 100)]) }}</strong><p class="muted">{{ $payment->text('condition') }}</p></div>
                        <span class="tag">{{ __('projects.payment.'.$payment->status) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</x-shell>
