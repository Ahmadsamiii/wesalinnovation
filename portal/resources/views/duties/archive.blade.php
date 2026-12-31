@push('head')
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
@endpush
<x-duties :user="$user" :title="__('duties.archive.title')" :about="__('duties.archive.about')" tab="archive">
    <section class="panel" aria-labelledby="archive-title">
        <x-panel-head icon="history" id="archive-title" :title="__('duties.archive.title')" />
        @if ($entries->isEmpty())
            <p class="muted">{{ __('duties.archive.empty') }}</p>
        @else
            <ul class="cards duty-list">
                @foreach ($entries as $duty)
                    <li class="item duty">
                        <span class="item-mark ok"><x-icon name="check" /></span>
                        <div class="item-body">
                            <strong><a href="{{ route('duties.show', $duty->id) }}"><bdi>{{ $duty->title() }}</bdi></a></strong>
                            <p class="muted">{{ $duty->rule->text('authority') }}<span aria-hidden="true"> · </span>{{ __('duties.archive.by', ['name' => $duty->doneBy?->displayName() ?? '-', 'date' => \App\Support\Contracts\ContractFacts::date($duty->done_at->timezone('Asia/Riyadh'))]) }}</p>
                        </div>
                        <div class="item-end"><span class="tag soft">{{ trans_choice('duties.archive.proofs', $duty->proofs_count, ['count' => $duty->proofs_count]) }}</span></div>
                    </li>
                @endforeach
            </ul>
            @include('admin._pages', ['pages' => $entries])
        @endif
    </section>
</x-duties>
