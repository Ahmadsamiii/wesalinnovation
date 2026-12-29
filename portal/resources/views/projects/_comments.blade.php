{{-- $items تعليقات عنصر واحد، و$field اسمه في النموذج، و$id رقمه. --}}
<details class="talk">
    <summary>{{ __('projects.comments.title', ['count' => $items->count()]) }}</summary>
    <ul class="list">
        @foreach ($items as $comment)
            <li>
                <div><strong><bdi>{{ $comment->user->displayName() }}</bdi></strong><p>{{ $comment->body }}</p></div>
                @if ($comment->internal)
                    <span class="tag">{{ __('projects.comments.internal') }}</span>
                @endif
            </li>
        @endforeach
    </ul>
    @if ($role !== 'viewer')
        <form class="inline-form" method="post" action="{{ route('projects.comments.store', $project) }}">
            @csrf
            <input type="hidden" name="{{ $field }}" value="{{ $id }}">
            <label class="field">{{ __('projects.comments.new') }}
                <textarea class="input area" name="body" maxlength="2000" rows="2" required></textarea>
            </label>
            @if ($manages)
                <label class="check"><input type="checkbox" name="visible" value="1"> {{ __('projects.comments.visible') }}</label>
            @endif
            <button class="button secondary">{{ __('projects.comments.send') }}</button>
        </form>
    @endif
</details>
