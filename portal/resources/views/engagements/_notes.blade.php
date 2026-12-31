@if ($notes !== [])
    <section class="panel" id="notes" aria-labelledby="notes-title">
        <x-panel-head icon="note" id="notes-title" :title="__('engagements.show.notes')" />
        <ul class="list">
            @foreach ($notes as $note)
                <li>
                    <div>
                        <strong>{{ $note['kind'] }}</strong>
                        <p class="q">{{ \App\Support\Riyal::typed($note['body']) }}</p>
                        <p class="muted small">{{ $note['by'] }}</p>
                        <p class="muted small">{{ $note['date'] }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>
@endif
