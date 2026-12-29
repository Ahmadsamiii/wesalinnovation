<x-project :project="$project" :user="$user" :role="$role" tab="needs">
    <section class="panel">
        <ul class="list">
            @foreach ($needs as $need)
                <li>
                    <div>
                        <strong>{{ $need->text('name') }}</strong>
                        @foreach ($files->get($need->id, collect()) as $file)
                            <p><a class="link" href="{{ route('projects.download', [$project, $file->id]) }}"><bdi>{{ $file->original_name }}</bdi></a></p>
                        @endforeach
                        @if ($role !== 'viewer' && $need->done_at === null)
                            @include('projects._upload', ['action' => route('projects.needs.upload', [$project, $need->id]), 'label' => __('projects.upload.attach')])
                            <form method="post" action="{{ route('projects.needs.done', [$project, $need->id]) }}">
                                @csrf
                                <button class="button primary">{{ __('projects.need.mark') }}</button>
                            </form>
                        @endif
                    </div>
                    <span class="tag">{{ __($need->done_at ? 'projects.need.done' : 'projects.need.open') }}</span>
                </li>
            @endforeach
        </ul>
    </section>
</x-project>
