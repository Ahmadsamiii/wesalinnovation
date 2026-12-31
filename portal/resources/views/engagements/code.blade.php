<x-engagement :engagement="$engagement" :project="$project" :user="$user" :internal="$internal" :role="$role" :title="$title" :tag="$tag">
    @if ($track !== [])
        @include('contracts._track', ['track' => ['steps' => $track]])
    @endif
    @include('contracts._code-panel', [
        'confirm' => route('engagements.code.confirm', $engagement), 'resend' => route('engagements.code.resend', $engagement), 'back' => route('engagements.sign', $engagement),
    ])
</x-engagement>
