{!! __('portal.mail.salam') !!}
@if ($greeting)
{!! $greeting !!}
@endif

@foreach ($lines as $line)
{!! \App\Support\MailText::plain($line) !!}
@endforeach
@if ($window)

{!! $window->headline() !!}
{!! __('projects.window.until') !!}: {!! $window->date() !!}{!! __('projects.window.until_end') !!}
{!! __('projects.window.rule') !!}
{!! __('projects.window.mail_sent', ['date' => $window->date(null, \App\Support\Projects\WorkingDays::today())]) !!}
@endif
@if ($facts)

@foreach ($facts as [$label, $value])
{!! $label !!}: {!! \App\Support\Riyal::words($value) !!}
@endforeach
@endif
@if ($after)

@foreach ($after as $line)
{!! \App\Support\MailText::plain($line) !!}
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
