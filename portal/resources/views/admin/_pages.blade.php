@if ($pages->hasPages())
    <nav class="pages" aria-label="{{ __('admin.pages') }}">
        @if (! $pages->onFirstPage())
            <a class="lk" rel="prev" href="{{ $pages->previousPageUrl() }}"><x-icon name="previous" /><span>{{ __('admin.previous') }}</span></a>
        @endif
        @if ($pages->hasMorePages())
            <a class="lk" rel="next" href="{{ $pages->nextPageUrl() }}"><span>{{ __('admin.next') }}</span><x-icon name="next" /></a>
        @endif
    </nav>
@endif
