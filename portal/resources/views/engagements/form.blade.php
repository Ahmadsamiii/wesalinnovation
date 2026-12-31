@push('head')
    <link rel="stylesheet" href="{{ asset('css/contract.css') }}">
    <link rel="stylesheet" href="{{ asset('css/engagements.css') }}">
    <script src="{{ asset('js/contract-common.js') }}" defer></script>
    <script src="{{ asset('js/engagement-form.js') }}" defer></script>
@endpush
@if ($engagement === null)
    <x-project :project="$project" :user="$user" role="manager" tab="team" :title="__('engagements.ui.team.new')">
        @include('engagements._form')
    </x-project>
@else
    <x-engagement :engagement="$engagement" :project="$project" :user="$user" :internal="true" :role="$role"
                  :title="__('engagements.ui.form.edit_title', ['name' => $engagement->displayName()])" :tag="\App\Support\Engagements\EngagementFacts::status($engagement)['label']">
        @include('engagements._form')
    </x-engagement>
@endif
