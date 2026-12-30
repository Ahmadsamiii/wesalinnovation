@push('head')
    <link rel="stylesheet" href="{{ asset('css/countdown.css') }}">
    <script src="{{ asset('js/countdown.js') }}" defer></script>
@endpush
@php
    $contract = App\Support\Contracts\Tasks::for($user)->firstWhere('contract_id', $project->contract?->id);
    $idle = ! $contract && $waiting->isEmpty();
    $updateIcons = [
        'approved' => 'approve', 'contract_details_sent' => 'send', 'contract_shared' => 'contract', 'contract_client_approved' => 'contract',
        'contract_client_signed' => 'pen', 'contract_signed' => 'contract', 'kickoff_set' => 'cal', 'file_uploaded' => 'up', 'gate_opened' => 'flag',
        'gate_approved' => 'approve', 'gate_changes' => 'pen', 'gate_implicit' => 'approve', 'need_done' => 'check', 'payment_paid' => 'pay',
        'delivered' => 'box', 'support' => 'system-it', 'closed' => 'check',
    ];
@endphp
<x-project :project="$project" :user="$user" :role="$role" tab="show">
    {{-- ما ينتظر قرارًا يتقدم. وحين لا ينتظر شيء يتقدم الملخص. --}}
    <section @class(['panel', 'after' => $idle]) aria-labelledby="waiting-title">
        <x-panel-head icon="flag" id="waiting-title" :title="__('projects.show.waiting')" />
        @if ($contract)
            <ul class="cards">
                <li class="item hot">
                    <span class="item-mark"><x-icon name="contract" /></span>
                    <div class="item-body"><strong>{{ __('contracts.ui.overview.row') }}</strong><p class="muted">{{ $contract['title'] }}</p></div>
                    <div class="item-end"><a class="button primary" href="{{ $contract['url'] }}"><x-icon name="doc" /><span>{{ $contract['action'] }}</span></a></div>
                </li>
            </ul>
        @endif
        @foreach ($waiting as $gate)
            <x-countdown :window="App\Support\Projects\ReplyWindow::of($project, $gate)" :small="$role !== 'owner'" :name="$gate->text('name')">
                <a class="button" href="{{ route('projects.approvals', $project) }}"><x-icon :name="$role === 'owner' ? 'app' : 'eye'" /><span>{{ __($role === 'owner' ? 'projects.window.open_page' : 'projects.show.view') }}</span></a>
            </x-countdown>
        @endforeach
        @if ($idle)
            <p class="calm"><x-icon name="check" /><span>{{ __('projects.show.nothing_waiting') }}</span></p>
        @endif
    </section>
    <section class="panel" aria-labelledby="summary-title">
        <x-panel-head icon="overview" id="summary-title" :title="__('projects.show.summary')" />
        <label class="meter">{{ __('projects.show.progress', ['percent' => $progress]) }}
            <progress max="100" value="{{ $progress }}">{{ $progress }}%</progress>
        </label>
        <dl class="facts">
            <div><span class="item-mark"><x-icon name="route" /></span><dt>{{ __('projects.show.phase') }}</dt><dd><a href="{{ route('projects.roadmap', $project) }}">{{ $phase ? $phase->text('name') : __('projects.show.all_done') }}</a></dd></div>
            <div><span class="item-mark"><x-icon name="cal" /></span><dt>{{ __('projects.show.day') }}</dt><dd>{{ $day === null ? __('projects.show.not_started') : __('projects.show.day_of', ['day' => $day, 'total' => $project->duration_days]) }}</dd></div>
            <div><span class="item-mark"><x-icon name="pay" /></span><dt>{{ __('projects.show.total') }}</dt><dd><a href="{{ route('projects.files', $project) }}">{{ \App\Support\Riyal::html(__('projects.show.sar', ['amount' => number_format($project->total_halalas / 100)])) }}</a></dd></div>
            <div><span class="item-mark"><x-icon name="phone" /></span><dt>{{ __('projects.show.manager') }}</dt><dd>@if ($project->manager_phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $project->manager_phone) }}">{{ $project->text('manager_name') }} <bdi dir="ltr">{{ $project->manager_phone }}</bdi></a>@else{{ $project->text('manager_name') }}@endif</dd></div>
        </dl>
    </section>
    <div class="board">
        @if ($manages)
            @include('projects._manage')
        @endif
        <section class="panel" aria-labelledby="updates-title">
            <x-panel-head icon="history" id="updates-title" :title="__('projects.show.updates')" />
            <ul class="steps">
                @foreach ($updates as $event)
                    <li><span class="step-mark"><x-icon :name="$updateIcons[$event->type] ?? 'check'" /></span><strong>{{ __('projects.event.'.$event->type) }}</strong><span class="muted">@include('projects._date', ['date' => $event->created_at->timezone('Asia/Riyadh')])</span></li>
                @endforeach
            </ul>
        </section>
    </div>
</x-project>
