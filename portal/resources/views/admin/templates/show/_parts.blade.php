{{-- ما يتغير في الصفحة بعد كل حفظ. يستبدله templates-editor.js في مكانه، ولا يمس ما يُكتب. --}}
@include('admin.templates.show._stale')
@include('admin.templates.show._versions')
@foreach ($fields as $name => $field)
    @if ($name !== 'honorific')@include('admin.templates.show._top')@endif
    @include('admin.templates.show._foot')
@endforeach
@switch($ref->channel)
    @case(\App\Enums\MessageChannel::Mail) @include('admin.templates.show._mailhead') @break
    @case(\App\Enums\MessageChannel::Notice) @include('admin.templates.show._bell') @break
    @default @include('admin.templates.show._screen')
@endswitch
<x-templates.publish :channel="$ref->channel" :pending="$pending" :template="$ref->template" />
