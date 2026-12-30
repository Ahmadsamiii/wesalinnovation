<section class="panel" aria-labelledby="manage-title">
    <x-panel-head icon="system-admin" id="manage-title" :title="__('projects.manage.title')" />
    @php($admin = App\Support\Access::isAdmin($user))
    @if (in_array($project->status, ['delivered', 'support'], true))
        <form method="post" action="{{ route('projects.advance', $project) }}">
            @csrf
            <input type="hidden" name="from" value="{{ $project->status }}">
            <button class="button primary"><x-icon name="check" /><span>{{ __('projects.manage.advance.'.$project->status) }}</span></button>
        </form>
    @endif
    {{-- توقيع العقد يُسجَّل من شاشاته. التسجيل اليدوي لمدير النظام وحده، لعقد وُقّع خارج البوابة، وبعد تأكيد. --}}
    @if ($admin && $project->status === 'awaiting_contract')
        <p class="muted">{{ __('projects.manage.outside.hint') }}</p>
        <details class="confirm">
            <summary class="button secondary"><x-icon name="contract" /><span>{{ __('projects.manage.outside.open') }}</span></summary>
            <form method="post" action="{{ route('projects.advance', $project) }}">
                @csrf
                <input type="hidden" name="from" value="awaiting_contract">
                <p>{{ __('projects.manage.outside.warning') }}</p>
                <button class="button danger"><x-icon name="check" /><span>{{ __('projects.manage.outside.confirm') }}</span></button>
            </form>
        </details>
    @endif
    @if ($admin && $project->status === 'contract_signed' && $project->kickoff_date === null && $project->contract && App\Support\Contracts\Flow::before($project->contract))
        <form method="post" action="{{ route('projects.contract.undo', $project) }}">
            @csrf
            <button class="button secondary"><x-icon name="undo" /><span>{{ __('projects.manage.outside.undo') }}</span></button>
        </form>
    @endif
    @if (in_array($project->status, ['contract_signed', 'in_progress'], true) && ! $project->gates()->whereNotNull('opened_at')->exists())
        <form class="inline-form" method="post" action="{{ route('projects.kickoff', $project) }}">
            @csrf
            <label class="field">{{ __('projects.manage.kickoff') }}
                <input class="input" type="date" name="date" value="{{ $project->kickoff_date?->toDateString() }}" required>
            </label>
            <button class="button save"><x-icon name="save" /><span>{{ __('projects.manage.save') }}</span></button>
        </form>
    @endif
    @if ($project->kickoff_date)
        <p>{{ __('projects.manage.kickoff') }}: @include('projects._date', ['date' => $project->kickoff_date])</p>
    @endif
</section>
