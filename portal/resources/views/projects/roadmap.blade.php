@php
    $byPhase = $project->tasks->groupBy('project_phase_id');
    $finished = fn ($phase): bool => $byPhase->get($phase->id, collect())->every(fn ($task) => $task->status === 'done');
    $phases = $project->phases->sortBy('position')->values();
    $now = $phases->first(fn ($phase) => ! $finished($phase));
@endphp
<x-project :project="$project" :user="$user" :role="$role" tab="roadmap">
    <div class="road-top" data-open-all hidden>
        <button type="button" class="chip-button" data-all="open"><x-icon name="chevron" />{{ __('projects.roadmap.open_all') }}</button>
        <button type="button" class="chip-button" data-all="close"><x-icon name="chevron" />{{ __('projects.roadmap.close_all') }}</button>
    </div>
    <ol class="road">
        @foreach ($phases as $phase)
            @php($tasks = $byPhase->get($phase->id, collect())->sortBy('code'))
            @php($state = $finished($phase) ? 'done' : ($phase->is($now) ? 'now' : 'next'))
            <li class="road-{{ $state }}">
                <span class="road-mark" aria-hidden="true">@if ($state === 'done')<x-icon name="check" />@else{{ $loop->iteration }}@endif</span>
                <details class="panel phase" @if ($state === 'now' || $now === null && $loop->last) open @endif>
                    <summary>
                        <span class="phase-text">
                            <h2 id="phase-{{ $phase->id }}">{{ $phase->text('name') }}</h2>
                            <span class="muted">{{ $phase->text('schedule') }}</span>
                        </span>
                        <span class="phase-sum">
                            <span>{{ __('projects.roadmap.sum', ['done' => $tasks->where('status', 'done')->count(), 'total' => $tasks->count()]) }}</span>
                            <progress class="bar-line" max="{{ max(1, $tasks->count()) }}" value="{{ $tasks->where('status', 'done')->count() }}" aria-hidden="true"></progress>
                        </span>
                        <x-icon name="chevron" />
                    </summary>
                    <ul class="cards">
                        @foreach ($tasks as $task)
                            <li class="item task-{{ $task->status }}">
                                <span class="item-mark"><x-icon :name="['done' => 'check', 'doing' => 'clock'][$task->status] ?? 'dash'" /></span>
                                <div class="item-body">
                                    <strong>{{ $task->text('name') }}</strong>
                                    <p class="muted">{{ $task->text('description') }}</p>
                                    @include('projects._comments', ['items' => $comments->get($task->id, collect()), 'field' => 'task', 'id' => $task->id])
                                </div>
                                <div class="item-end">
                                    @if ($manages)
                                        <form class="task-form" method="post" action="{{ route('projects.tasks.update', [$project, $task->id]) }}">
                                            @csrf
                                            <label class="field"><span class="vh">{{ __('projects.roadmap.status') }}: {{ $task->text('name') }}</span>
                                                <select class="input" name="status">
                                                    @foreach (['todo', 'doing', 'done'] as $status)
                                                        <option value="{{ $status }}" @selected($task->status === $status)>{{ __('projects.task.'.$status) }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                            <button class="button save"><x-icon name="save" /><span>{{ __('projects.manage.save') }}</span></button>
                                        </form>
                                    @else
                                        <x-state :of="$task->status" :text="__('projects.task.'.$task->status)" />
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    @foreach ($project->gates->where('phase_position', $phase->position)->sortBy('working_day') as $gate)
                        @include('projects._milestone', ['gate' => $gate])
                    @endforeach
                </details>
            </li>
        @endforeach
    </ol>
    @foreach ($project->gates->whereNull('phase_position') as $gate)
        <section class="panel">@include('projects._milestone', ['gate' => $gate])</section>
    @endforeach
</x-project>
