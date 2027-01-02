<span class="state state-{{ $ticket->status->tone() }}"><x-icon :name="$ticket->status->icon()" />{{ __('support.status.'.$ticket->status->value) }}</span>
