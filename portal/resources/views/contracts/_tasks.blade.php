{{-- في الرئيسية: عقود المشاريع وعقود الخدمات التي تنتظر صاحب الحساب. زر الأول بارز، وبقيتها هادئة. --}}
@php($waiting = App\Support\Contracts\Tasks::for($user)->concat(App\Support\Engagements\EngagementTasks::for($user)))
@if ($waiting->isNotEmpty())
    @push('head')
        <link rel="stylesheet" href="{{ asset('css/contract.css') }}">
    @endpush
    <section class="page" data-tour="tasks" aria-labelledby="tasks-title">
        <div class="panel">
            <x-panel-head icon="contract" id="tasks-title" :title="__('contracts.ui.tasks.title')" :count="$waiting->count()" />
            <ul class="todo">
                @foreach ($waiting as $task)
                    <li>
                        <div class="todo-text">
                            <strong>{{ $task['title'] }}</strong>
                            <p class="muted">{{ $task['project'] }}</p>
                        </div>
                        <p class="muted todo-since"><x-icon name="clock" />{{ __('contracts.ui.tasks.since', ['date' => $task['since']]) }}</p>
                        <a class="button {{ $loop->first ? 'primary' : 'secondary' }}" href="{{ $task['url'] }}"><span>{{ $task['action'] }}</span><x-icon name="next" /></a>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
