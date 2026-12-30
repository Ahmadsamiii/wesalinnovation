<x-project :project="$project" :user="$user" :role="$role" tab="roadmap">
    @foreach ($project->phases->sortBy('position') as $phase)
        <section class="panel" aria-labelledby="phase-{{ $phase->id }}">
            <div class="panel-head">
                <h2 id="phase-{{ $phase->id }}">{{ $phase->text('name') }}</h2>
                <p class="muted">{{ $phase->text('schedule') }}</p>
            </div>
            <ul class="list">
                @foreach ($project->tasks->where('project_phase_id', $phase->id)->sortBy('code') as $task)
                    <li>
                        <div>
                            <strong>{{ $task->text('name') }}</strong>
                            <p class="muted">{{ $task->text('description') }}</p>
                            @include('projects._comments', ['items' => $comments->get($task->id, collect()), 'field' => 'task', 'id' => $task->id])
                        </div>
                        @if ($manages)
                            <form class="inline-form task-form" method="post" action="{{ route('projects.tasks.update', [$project, $task->id]) }}">
                                @csrf
                                <label class="field"><span class="vh">{{ __('projects.roadmap.status') }}: {{ $task->text('name') }}</span>
                                    <select class="input" name="status">
                                        @foreach (['todo', 'doing', 'done'] as $status)
                                            <option value="{{ $status }}" @selected($task->status === $status)>{{ __('projects.task.'.$status) }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <button class="button secondary">{{ __('projects.manage.save') }}</button>
                            </form>
                        @else
                            <span class="tag">{{ __('projects.task.'.$task->status) }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            @foreach ($project->gates->where('phase_position', $phase->position)->sortBy('working_day') as $gate)
                @include('projects._milestone', ['gate' => $gate])
            @endforeach
        </section>
    @endforeach
    @foreach ($project->gates->whereNull('phase_position') as $gate)
        <section class="panel">@include('projects._milestone', ['gate' => $gate])</section>
    @endforeach
</x-project>
