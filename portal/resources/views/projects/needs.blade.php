@php([$open, $done] = $needs->partition(fn ($need) => $need->done_at === null))
<x-project :project="$project" :user="$user" :role="$role" tab="needs" :title="$role === 'team' ? __('projects.tabs.client_needs') : null">
    <section class="panel" aria-labelledby="needs-title">
        <x-panel-head icon="list" id="needs-title" :title="__($open->isEmpty() ? 'projects.need.all_done' : 'projects.need.left')" :about="__('projects.need.sum', ['done' => $done->count(), 'total' => $needs->count()])" />
        <progress class="bar-line" max="{{ max(1, $needs->count()) }}" value="{{ $done->count() }}" aria-labelledby="needs-title"></progress>
    </section>
    <ul class="cards">
        {{-- المطلوب أولًا، ثم ما تم. --}}
        @foreach ($open->concat($done) as $need)
            <li class="item panel-item">
                <span @class(['item-mark', 'ok' => $need->done_at])><x-icon :name="$need->done_at ? 'check' : 'inbox'" /></span>
                <div class="item-body">
                    <div class="item-top"><strong>{{ $need->text('name') }}</strong><x-state :of="$need->done_at ? 'done' : 'open'" :text="__($need->done_at ? 'projects.need.done' : 'projects.need.open')" /></div>
                    @foreach ($files->get($need->id, collect()) as $file)
                        <x-file :file="$file" :project="$project" />
                    @endforeach
                    @if (in_array($role, ['manager', 'owner'], true) && $need->done_at === null)
                        @include('projects._upload', ['action' => route('projects.needs.upload', [$project, $need->id]), 'label' => __('projects.upload.attach')])
                        <form method="post" action="{{ route('projects.needs.done', [$project, $need->id]) }}">
                            @csrf
                            <button class="button primary"><x-icon name="check" /><span>{{ __('projects.need.mark') }}</span></button>
                        </form>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
</x-project>
