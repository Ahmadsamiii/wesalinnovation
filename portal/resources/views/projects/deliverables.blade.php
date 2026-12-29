<x-project :project="$project" :user="$user" :role="$role" tab="deliverables">
    @foreach ($project->phases->sortBy('position') as $phase)
        <section class="panel" aria-labelledby="phase-{{ $phase->id }}">
            <h2 id="phase-{{ $phase->id }}">{{ $phase->text('name') }}</h2>
            <ul class="list">
                @foreach ($project->deliverables->where('project_phase_id', $phase->id) as $item)
                    <li>
                        <div>
                            <strong>{{ $item->text('name') }}</strong>
                            @foreach ($files->get($item->id, collect()) as $file)
                                <p><a class="link file-line" href="{{ route('projects.download', [$project, $file->id]) }}"><span>{{ __('projects.upload.version', ['number' => $file->version]) }}</span><bdi>{{ $file->original_name }}</bdi></a></p>
                            @endforeach
                            @if ($manages && App\Support\Projects\ProjectFiles::accepts($item))
                                @include('projects._upload', ['action' => route('projects.deliverables.upload', [$project, $item->id]), 'label' => __('projects.upload.new_version')])
                            @endif
                            @include('projects._comments', ['items' => $comments->get($item->id, collect()), 'field' => 'deliverable', 'id' => $item->id])
                        </div>
                        <span class="tag">{{ __('projects.deliverable.'.$item->status) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
</x-project>
