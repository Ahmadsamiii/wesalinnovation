<x-contract :project="$project" :contract="$contract" :user="$user" :role="$role" :title="$title" :tag="$tag">
    <div class="row between">
        <a class="lk" href="{{ $back ?? route('contract.show', $project) }}"><x-icon name="back" /><span>{{ __('contracts.ui.back') }}</span></a>
        <a class="pill" href="{{ route('contract.pdf', $project) }}"><x-icon name="down" /><span>{{ __('contracts.ui.pdf') }}</span></a>
    </div>
    @include('contracts._document')
</x-contract>
