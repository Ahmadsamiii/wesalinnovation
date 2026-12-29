{!! $title !!}

@foreach ($lines as $line)
{!! $line !!}
@endforeach
@if ($code)

{!! $code !!}
@endif
@if ($actionUrl)

{!! $actionLabel !!}
{!! $actionUrl !!}
@endif
@if (! empty($note))
{!! $note !!}
@endif
@if (! empty($secondUrl))

{!! $secondLabel !!}
{!! $secondUrl !!}
@endif

{!! $footer !!}
