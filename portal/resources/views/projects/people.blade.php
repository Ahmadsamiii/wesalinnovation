<x-shell :title="__('projects.people.title')" :user="$user">
    <section class="hero">
        <h1>{{ __('projects.people.title') }}</h1>
        <p><a class="link" href="{{ route('projects.show', $project) }}">{{ $project->displayName() }}</a></p>
    </section>
    <div class="page">
        @if (session('notice'))
            <p class="alert alert-success" role="status">{{ session('notice') }}</p>
        @endif
        <section class="panel" aria-labelledby="members-title">
            <h2 id="members-title">{{ __('projects.people.members') }}</h2>
            <ul class="list">
                @foreach ($members as $member)
                    <li>
                        <div><strong><bdi>{{ $member->user->name }}</bdi></strong><p class="muted"><bdi dir="ltr">{{ $member->user->email }}</bdi></p></div>
                        @if ($member->stopped_at)
                            <span class="tag">{{ __('projects.people.stopped') }}</span>
                        @else
                            <details class="confirm">
                                <summary class="button secondary">{{ __('projects.people.stop') }}</summary>
                                <form method="post" action="{{ route('projects.people.stop', [$project, $member]) }}">
                                    @csrf
                                    <p>{{ __('projects.people.stop_warning') }}</p>
                                    <button class="button danger">{{ __('projects.people.stop_confirm') }}</button>
                                </form>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
        <section class="panel" aria-labelledby="approvals-title">
            <h2 id="approvals-title">{{ __('projects.people.approvals') }}</h2>
            <ul class="list">
                @foreach ($approvals as $approval)
                    <li>
                        <div>
                            <strong><bdi>{{ $approval->approver_name }}</bdi></strong>
                            <p class="muted"><bdi dir="ltr">{{ $approval->approver_email }}</bdi> <bdi dir="ltr">{{ $approval->approver_phone }}</bdi></p>
                        </div>
                        <span class="tag"><bdi>{{ $approval->ref }}</bdi></span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</x-shell>
