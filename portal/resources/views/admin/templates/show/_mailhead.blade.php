<dl class="mailhead" data-part="mailhead">
    @foreach (['from' => $sample['sender'], 'to' => $sample['to'], 'cc' => implode(', ', $sample['cc']), 'bcc' => implode(', ', $sample['bcc']), 'subject' => $sample['subject']] as $name => $value)
        @if ($value !== '')<div><dt>{{ __('template_editor.mail.'.$name) }}</dt><dd><bdi>{{ $value }}</bdi></dd></div>@endif
    @endforeach
</dl>
