@push('head')
    <script src="{{ asset('js/contract-common.js') }}" defer></script>
@endpush
@php($t = fn (string $key): string => __('engagements.show.'.$key))
<x-engagement :engagement="$engagement" :project="$project" :user="$user" :internal="$internal" :role="$role" :title="$title" :tag="$tag">
    {{-- من وقّع لا يبقى رسم توقيعه في المتصفح. --}}
    @if (! $can['sign'])<span data-signed="s{{ $engagement->id }}" hidden></span>@endif
    @if ($track !== [] && ! $engagement->isCancelled())
        @include('contracts._track', ['track' => ['steps' => $track]])
    @endif
    @if ($document === null)
        @include('engagements._state')
        @include('engagements._summary')
        @include('engagements._notes')
    @else
        <div @class(['rv', 'with-bar' => $decides, 'flip' => ! $decides])>
            <div class="reading">
                @include('engagements._summary')
                @include('contracts._document')
            </div>
            <aside class="sidecol col" aria-label="{{ $t($decides ? 'decision' : 'status') }}">
                @include($decides ? 'engagements._decision' : 'engagements._state')
                @include('engagements._notes')
                @if ($log !== [])
                    @include('engagements._log')
                @endif
                {{-- زر النسخة الموقّعة لمقدم الخدمة في بطاقة الحالة. --}}
                @if ($internal || ! $engagement->isDone())
                    <a class="lk" href="{{ route('engagements.pdf', $engagement) }}"><x-icon name="down" /><span>{{ $t($engagement->isDone() ? 'copy' : 'pdf') }}</span></a>
                @endif
            </aside>
        </div>
        @includeWhen($decides, 'engagements._bar')
    @endif
</x-engagement>
