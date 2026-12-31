@push('head')
    <link rel="stylesheet" href="{{ asset('css/countdown.css') }}">
    <script src="{{ asset('js/countdown.js') }}" defer></script>
@endpush
@php
    $updateIcons = [
        'approved' => 'approve', 'contract_details_sent' => 'send', 'contract_shared' => 'contract', 'contract_client_approved' => 'contract',
        'contract_client_signed' => 'pen', 'contract_signed' => 'contract', 'kickoff_set' => 'cal', 'file_uploaded' => 'up', 'gate_opened' => 'flag',
        'gate_approved' => 'approve', 'gate_changes' => 'pen', 'gate_implicit' => 'approve', 'need_done' => 'check', 'payment_paid' => 'pay',
        'delivered' => 'box', 'support' => 'system-it', 'closed' => 'check',
    ];
@endphp
<x-project :project="$project" :user="$user" :role="$role" tab="show">
    @include('meetings._upcoming')
    @include('projects._next')
    <section class="panel" aria-labelledby="summary-title">
        <x-panel-head icon="overview" id="summary-title" :title="__('projects.show.summary')" />
        <label class="meter">{{ __('projects.show.progress', ['percent' => $progress]) }}
            <progress max="100" value="{{ $progress }}">{{ $progress }}%</progress>
        </label>
        <dl class="facts">
            <div><span class="item-mark"><x-icon name="route" /></span><dt>{{ __('projects.show.phase') }}</dt><dd><a href="{{ route('projects.roadmap', $project) }}">{{ $phase ? $phase->text('name') : __('projects.show.all_done') }}</a></dd></div>
            <div><span class="item-mark"><x-icon name="cal" /></span><dt>{{ __('projects.show.day') }}</dt><dd>{{ $day === null ? __('projects.show.not_started') : __('projects.show.day_of', ['day' => $day, 'total' => $project->duration_days]) }}</dd></div>
            {{-- قيمة المشروع بين الشركة والعميل، فلا تُعرض لمقدم الخدمة. --}}
            @if ($role !== 'team')
                <div><span class="item-mark"><x-icon name="pay" /></span><dt>{{ __('projects.show.total') }}</dt><dd><a href="{{ route('projects.files', $project) }}">{{ \App\Support\Riyal::html(__('projects.show.sar', ['amount' => number_format($project->total_halalas / 100)])) }}</a></dd></div>
            @endif
            <div><span class="item-mark"><x-icon name="phone" /></span><dt>{{ __('projects.show.manager') }}</dt><dd>@if ($project->manager_phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $project->manager_phone) }}">{{ $project->text('manager_name') }} <bdi dir="ltr">{{ $project->manager_phone }}</bdi></a>@else{{ $project->text('manager_name') }}@endif</dd></div>
        </dl>
    </section>
    <div class="board">
        {{-- أثناء العقد لا إجراء هنا إلا لمدير النظام، فلا تظهر لوحة فارغة. --}}
        @if ($manages && ($project->status !== 'awaiting_contract' || App\Support\Access::isAdmin($user)))
            @include('projects._manage')
        @endif
        @if ($updates->isNotEmpty())
            <section class="panel" aria-labelledby="updates-title">
                <x-panel-head icon="history" id="updates-title" :title="__('projects.show.updates')" />
                <ul class="steps">
                    @foreach ($updates as $event)
                        <li><span class="step-mark"><x-icon :name="$updateIcons[$event->type] ?? 'check'" /></span><strong>{{ __('projects.event.'.$event->type) }}</strong><span class="muted">@include('projects._date', ['date' => $event->created_at->timezone('Asia/Riyadh')])</span></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
    <x-tour :user="$user" :name="$role" />
</x-project>
