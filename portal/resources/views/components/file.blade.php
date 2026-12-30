{{-- سطر ملف: السطر كله رابط تحميل. --}}
@props(['file', 'project', 'version' => false])
<a class="file" href="{{ route('projects.download', [$project, $file->id]) }}">
    <span class="file-kind" aria-hidden="true">{{ $file->kind() }}</span>
    <span class="file-text">
        <bdi>{{ $file->displayName() }}</bdi>
        <span class="muted">@if ($version){{ __('projects.upload.version', ['number' => $file->version]) }} <i aria-hidden="true">·</i> @endif @include('projects._date', ['date' => $file->created_at->timezone('Asia/Riyadh')]) <i aria-hidden="true">·</i> <bdi>{{ $file->sizeText() }}</bdi></span>
    </span>
    <x-icon name="down" />
</a>
