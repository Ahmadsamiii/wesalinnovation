<x-contract :project="$project" :contract="$contract" :user="$user" :role="$role" :title="$title" :tag="$tag">
    @include('contracts._track')
    @include('contracts._code-panel', [
        'confirm' => route('contract.code.confirm', $project), 'resend' => route('contract.code.resend', $project), 'back' => route('contract.sign', $project),
    ])
</x-contract>
