{{-- في الرئيسية: العقود التي تنتظر صاحب الحساب. --}}
@php($waiting = class_exists(App\Support\Contracts\Tasks::class) ? App\Support\Contracts\Tasks::for($user) : collect())
@if ($waiting->isNotEmpty())
    @push('head')
        <link rel="stylesheet" href="{{ asset('css/contract.css') }}">
    @endpush
    <section class="page" data-tour="tasks" aria-labelledby="tasks-title">
        <div class="panel">
            <x-panel-head icon="contract" id="tasks-title" :title="__('contracts.ui.tasks.title')" :count="$waiting->count()" />
            <ul class="cards">
                @foreach ($waiting as $task)
                    <li class="item hot">
                        <span class="item-mark"><x-icon name="flag" /></span>
                        <div class="item-body">
                            <strong>{{ $task['title'] }}</strong>
                            <p class="muted">{{ $task['project'] }}</p>
                            <p class="muted small">{{ __('contracts.ui.tasks.since', ['date' => $task['since']]) }}</p>
                        </div>
                        <div class="item-end"><a class="button {{ $waiting->count() > 1 ? 'secondary' : 'primary' }} auto" href="{{ $task['url'] }}"><x-icon name="doc" /><span>{{ $task['action'] }}</span></a></div>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
