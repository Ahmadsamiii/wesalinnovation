<section class="panel" aria-labelledby="manage-title">
    <x-panel-head icon="system-admin" id="manage-title" :title="__('projects.manage.title')" />
    {{-- توقيع العقد يُسجَّل من شاشاته. التسجيل اليدوي لمدير النظام وحده، لعقد وُقّع خارج البوابة. --}}
    @if (in_array($project->status, ['delivered', 'support'], true) || ($project->status === 'awaiting_contract' && App\Support\Access::isAdmin($user)))
        <form method="post" action="{{ route('projects.advance', $project) }}">
            @csrf
            <input type="hidden" name="from" value="{{ $project->status }}">
            <button class="button primary"><x-icon name="check" /><span>{{ __('projects.manage.advance.'.$project->status) }}</span></button>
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
