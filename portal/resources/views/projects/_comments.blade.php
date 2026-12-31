{{-- $items تعليقات عنصر واحد، و$field اسمه في النموذج، و$id رقمه. وهي بين الشركة والعميل، فلا تظهر لمقدم الخدمة. --}}
@if ($role !== 'team')
<details class="fold talk">
    <summary><x-icon name="note" /><span>{{ __('projects.comments.title', ['count' => $items->count()]) }}</span></summary>
    @if ($items->isNotEmpty())
        <ul class="talks">
            @foreach ($items as $comment)
                <li>
                    <span class="avatar" aria-hidden="true">{{ mb_substr($comment->user->displayName(), 0, 1) }}</span>
                    <div><strong><bdi>{{ $comment->user->displayName() }}</bdi></strong> @if ($comment->internal)<span class="tag">{{ __('projects.comments.internal') }}</span>@endif<p>{{ $comment->body }}</p></div>
                </li>
            @endforeach
        </ul>
    @endif
    @if (in_array($role, ['manager', 'owner'], true))
        <form class="inline-form" method="post" action="{{ route('projects.comments.store', $project) }}">
            @csrf
            <input type="hidden" name="{{ $field }}" value="{{ $id }}">
            <label class="field">{{ __('projects.comments.new') }}
                <textarea class="input area" name="body" maxlength="2000" rows="2" required></textarea>
            </label>
            @if ($manages)
                <label class="check"><input type="checkbox" name="visible" value="1"> {{ __('projects.comments.visible') }}</label>
            @endif
            <button class="button secondary"><x-icon name="send" /><span>{{ __('projects.comments.send') }}</span></button>
        </form>
    @endif
</details>
@endif
