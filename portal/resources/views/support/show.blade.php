@push('head')
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('css/account.css') }}">
@endpush
@php
    $answered = $replies->contains(fn ($reply) => $reply->user_id !== $ticket->user_id);
    $when = fn ($date) => $date->timezone('Asia/Riyadh');
@endphp
<x-shell :title="$ticket->reference()" :user="$user" :nav="App\Support\SideNav::home($user, 'account')">
    <div class="page acc">
        <a class="lk back" href="{{ $staff ? route('admin.support') : route('support.index') }}"><x-icon name="back" /><span>{{ __('support.back') }}</span></a>
        @if (session('error'))
            <p class="alert alert-error" role="alert"><x-icon name="warn" /><span>{{ session('error') }}</span></p>
        @endif
        <section class="acc-head" aria-labelledby="ticket-title">
            <span class="acc-ico big"><x-icon :name="$ticket->category->icon()" /></span>
            <div class="acc-id">
                <h2 id="ticket-title"><bdi>{{ $ticket->title() }}</bdi></h2>
                <p class="muted">{{ __('support.category.'.$ticket->category->value.'.name') }}@if ($ticket->topic) · {{ __('support.topic.'.$ticket->topic) }}@endif</p>
            </div>
            @include('support._status')
            <dl class="acc-meta">
                <div><dt>{{ __('support.reference') }}</dt><dd><bdi dir="ltr">{{ $ticket->reference() }}</bdi></dd></div>
                <div><dt>{{ __('support.opened') }}</dt><dd>@include('admin._time', ['date' => $when($ticket->created_at)])</dd></div>
                @if ($staff)
                    <div><dt>{{ __('support.by') }}</dt><dd><bdi>{{ $ticket->user->displayName() }}</bdi></dd></div>
                @endif
            </dl>
            <ol class="track" aria-label="{{ __('support.thread.steps') }}">
                <li class="done"><i><x-icon name="check" /></i>{{ __('support.thread.sent') }}</li>
                <li @class(['done' => $answered, 'now' => ! $answered && ! $ticket->isClosed()])><i>@if ($answered)<x-icon name="check" />@else<x-icon name="clock" />@endif</i>{{ __('support.thread.answered') }}</li>
                <li @class(['done' => $ticket->isClosed()])><i>@if ($ticket->isClosed())<x-icon name="check" />@else<x-icon name="dash" />@endif</i>{{ __('support.thread.closed') }}</li>
            </ol>
        </section>
        <section class="acc-thread" aria-label="{{ __('support.title') }}">
            @foreach ([$ticket, ...$replies] as $message)
                @php($mine = $message->user_id === $user->id)
                @php($author = $message->user_id === $ticket->user_id ? $ticket->user : $message->user)
                <article @class(['acc-msg', 'mine' => $mine, 'staff' => $message->user_id !== $ticket->user_id])>
                    <span class="acc-avatar small" aria-hidden="true">{{ mb_substr($author->displayName(), 0, 1) }}</span>
                    <div class="acc-bubble">
                        <header>
                            <strong><bdi>{{ $mine ? __('support.you') : $author->displayName() }}</bdi></strong>
                            @if ($message->user_id !== $ticket->user_id)<span class="tag soft">{{ __('support.staff') }}</span>@endif
                            <span class="muted">@include('admin._time', ['date' => $when($message->created_at)])</span>
                        </header>
                        <p>{!! nl2br(e($message->body)) !!}</p>
                    </div>
                </article>
            @endforeach
        </section>
        @if ($ticket->isClosed())
            <section class="panel acc-closed" aria-labelledby="reopen-title">
                <h2 id="reopen-title">{{ __('support.status.closed') }}</h2>
                <p class="muted">{{ __('support.thread.reopen_about') }}</p>
                <form method="post" action="{{ route('support.reopen', $ticket) }}">@csrf<button class="button secondary"><x-icon name="undo" /><span>{{ __('support.thread.reopen') }}</span></button></form>
            </section>
        @else
            <form class="panel" method="post" action="{{ route('support.reply', $ticket) }}" aria-labelledby="reply-title" novalidate>
                @csrf
                <h2 id="reply-title">{{ __('support.thread.reply') }}</h2>
                <div class="field">
                    <label class="vh" for="body">{{ __('support.thread.reply') }}</label>
                    <textarea class="input area" id="body" name="body" rows="4" maxlength="3000" required @error('body') aria-invalid="true" @enderror aria-describedby="body-error">{{ old('body') }}</textarea>
                    <x-error field="body" id="body-error" />
                </div>
                <button class="button primary"><x-icon name="send" /><span>{{ __('support.thread.reply_send') }}</span></button>
            </form>
            <form class="acc-close" method="post" action="{{ route('support.close', $ticket) }}">
                @csrf
                <p class="muted">{{ __('support.thread.close_about') }}</p>
                <button class="lk"><x-icon name="approve" /><span>{{ __('support.thread.close') }}</span></button>
            </form>
        @endif
    </div>
</x-shell>
