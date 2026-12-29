{{-- في الرئيسية: العقود التي تنتظر صاحب الحساب. --}}
@php($waiting = class_exists(App\Support\Contracts\Tasks::class) ? App\Support\Contracts\Tasks::for($user) : collect())
@if ($waiting->isNotEmpty())
    @push('head')
        <link rel="stylesheet" href="{{ asset('css/contract.css') }}">
    @endpush
    <section class="page" aria-labelledby="tasks-title">
        <h2 id="tasks-title">{{ __('contracts.ui.tasks.title') }}</h2>
        <div class="panel">
            <ul class="list">
                @foreach ($waiting as $task)
                    <li>
                        <div>
                            <strong>{{ $task['title'] }}</strong>
                            <p class="muted">{{ $task['project'] }}</p>
                            <p class="muted small">{{ __('contracts.ui.tasks.since', ['date' => $task['since']]) }}</p>
                        </div>
                        <a class="button {{ $waiting->count() > 1 ? 'secondary' : 'primary' }} auto" href="{{ $task['url'] }}"><x-icon name="doc" /><span>{{ $task['action'] }}</span></a>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
