@php($states = $project->deliverables->countBy('status'))
<x-project :project="$project" :user="$user" :role="$role" tab="deliverables">
    {{-- التصفية تعمل بالبرمجة وحدها، فلا تظهر بلاها. --}}
    <div class="filter" data-filter hidden role="group" aria-label="{{ __('projects.deliverables.filter') }}">
        <button type="button" class="chip-button" aria-pressed="true" data-show="">{{ __('projects.deliverables.all') }} <span>{{ $project->deliverables->count() }}</span></button>
        @foreach (['review', 'changes', 'ready', 'approved', 'pending'] as $state)
            @if ($states->has($state))
                <button type="button" class="chip-button" aria-pressed="false" data-show="{{ $state }}">{{ __('projects.deliverable.'.$state) }} <span>{{ $states[$state] }}</span></button>
            @endif
        @endforeach
    </div>
    @foreach ($project->phases->sortBy('position') as $phase)
        @php($items = $project->deliverables->where('project_phase_id', $phase->id))
        @continue($items->isEmpty())
        <section class="panel" aria-labelledby="phase-{{ $phase->id }}" data-group>
            <x-panel-head icon="box" id="phase-{{ $phase->id }}" :title="$phase->text('name')" :about="__('projects.deliverables.sum', ['done' => $items->where('status', 'approved')->count(), 'total' => $items->count()])" />
            <ul class="cards">
                @foreach ($items as $item)
                    <li @class(['item', 'hot' => in_array($item->status, ['review', 'changes'], true)]) data-state="{{ $item->status }}">
                        <div class="item-body">
                            <div class="item-top"><strong>{{ $item->text('name') }}</strong><x-state :of="$item->status" :text="__('projects.deliverable.'.$item->status)" /></div>
                            @foreach ($files->get($item->id, collect()) as $file)
                                <x-file :file="$file" :project="$project" version />
                            @endforeach
                            @if ($role !== 'team')
                                <div class="folds">
                                    @if ($manages && App\Support\Projects\ProjectFiles::accepts($item))
                                        <details class="fold" @if ($item->status === 'changes') open @endif>
                                            <summary><x-icon name="up" /><span>{{ __('projects.upload.new_version') }}</span></summary>
                                            @include('projects._upload', ['action' => route('projects.deliverables.upload', [$project, $item->id]), 'label' => __('projects.files.pick')])
                                        </details>
                                    @endif
                                    @include('projects._comments', ['items' => $comments->get($item->id, collect()), 'field' => 'deliverable', 'id' => $item->id])
                                </div>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
</x-project>
