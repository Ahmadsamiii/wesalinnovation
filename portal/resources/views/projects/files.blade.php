<x-project :project="$project" :user="$user" :role="$role" tab="files">
    @if ($approval)
        <section class="panel" aria-labelledby="approval-title">
            <h2 id="approval-title">{{ __('projects.files.approval') }}</h2>
            <p>{{ __('projects.show.ref') }}: <bdi>{{ $approval->ref }}</bdi></p>
            @if ($approval->document_url)
                <p><a class="link" href="{{ $approval->document_url }}" rel="noreferrer">{{ __('projects.mail.document') }}</a></p>
            @endif
        </section>
    @endif
    <div class="board">
    @foreach (App\Support\Projects\ProjectFiles::CATEGORIES as $category)
        <section class="panel" aria-labelledby="files-{{ $category }}">
            <h2 id="files-{{ $category }}">{{ __('projects.files.'.$category) }}</h2>
            <ul class="list">
                @forelse ($files->get($category, collect()) as $file)
                    <li>
                        <a class="link" href="{{ route('projects.download', [$project, $file->id]) }}"><bdi>{{ $file->original_name }}</bdi></a>
                        <span class="muted">@include('projects._date', ['date' => $file->created_at->timezone('Asia/Riyadh')])</span>
                    </li>
                @empty
                    <li class="muted">{{ __('projects.files.none') }}</li>
                @endforelse
            </ul>
        </section>
    @endforeach
    </div>
    <section class="panel" aria-labelledby="payments-title">
        <h2 id="payments-title">{{ __('projects.show.payments') }}</h2>
        <ul class="list">
            @foreach ($payments as $payment)
                <li>
                    <div><strong>{{ __('projects.show.sar', ['amount' => number_format($payment->amount_halalas / 100)]) }}</strong><p class="muted">{{ $payment->text('condition') }}</p></div>
                    <span class="tag">{{ __('projects.payment.'.$payment->status) }}</span>
                    @if ($manages && $payment->status === 'due')
                        <form method="post" action="{{ route('projects.payments.paid', [$project, $payment->id]) }}">
                            @csrf
                            <button class="button secondary">{{ __('projects.payment.mark') }}</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
    @if ($manages)
        <section class="panel" aria-labelledby="add-title">
            <h2 id="add-title">{{ __('projects.files.add') }}</h2>
            <form class="inline-form" method="post" action="{{ route('projects.documents.upload', $project) }}" enctype="multipart/form-data">
                @csrf
                <label class="field">{{ __('projects.files.category') }}
                    <select class="input" name="category">
                        @foreach (App\Support\Projects\ProjectFiles::CATEGORIES as $category)
                            <option value="{{ $category }}">{{ __('projects.files.'.$category) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">{{ __('projects.files.file') }}
                    <input class="input file" type="file" name="file" required accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.png,.jpg,.jpeg,.zip">
                </label>
                <button class="button secondary">{{ __('projects.upload.submit') }}</button>
            </form>
        </section>
    @endif
</x-project>
