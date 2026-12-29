{!! __('portal.mail.salam') !!}
@if ($greeting)
{!! $greeting !!}
@endif

@foreach ($lines as $line)
{!! $line !!}
@endforeach
@if ($facts)

@foreach ($facts as [$label, $value])
{!! $label !!}: {!! $value !!}
@endforeach
@endif
@if ($after)

@foreach ($after as $line)
{!! $line !!}
@endforeach
@endif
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
@if (! empty($footer))

{!! $footer !!}
@endif

{!! $signoff !!}
{!! $signer !!}

{!! $rights !!}
@foreach (config('portal.links') as $name => $url)
{!! __('portal.mail.links.'.$name) !!}: {!! preg_replace('/^(mailto|tel):/', '', $url) !!}
@endforeach
