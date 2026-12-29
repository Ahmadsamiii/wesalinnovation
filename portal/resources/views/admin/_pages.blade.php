@if ($pages->hasPages())
    <nav class="pages" aria-label="{{ __('admin.pages') }}">
        @if (! $pages->onFirstPage())
            <a class="lk" rel="prev" href="{{ $pages->previousPageUrl() }}">{{ __('admin.previous') }}</a>
        @endif
        @if ($pages->hasMorePages())
            <a class="lk" rel="next" href="{{ $pages->nextPageUrl() }}">{{ __('admin.next') }}</a>
        @endif
    </nav>
@endif
