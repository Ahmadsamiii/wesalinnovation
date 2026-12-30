@php($icons = ['contract' => 'contract', 'offer' => 'template', 'invoice' => 'system-finance', 'report' => 'overview', 'minutes' => 'cal'])
<x-project :project="$project" :user="$user" :role="$role" tab="files">
    {{-- ما ينتظر إجراءً أولًا، ثم الملفات الموجودة، ثم الأقسام الفارغة. --}}
    @if ($payments->isNotEmpty())
        @php($paid = $payments->where('status', 'paid')->sum('amount_halalas'))
        <section class="panel" aria-labelledby="payments-title">
            <x-panel-head icon="pay" id="payments-title" :title="__('projects.show.payments')"
                          :about="\App\Support\Riyal::html(__('projects.payment.sum', ['paid' => number_format($paid / 100), 'total' => number_format($payments->sum('amount_halalas') / 100)]))" />
            <progress class="bar-line" max="{{ max(1, $payments->sum('amount_halalas')) }}" value="{{ $paid }}" aria-labelledby="payments-title"></progress>
            <ul class="cards">
                @foreach ($payments as $payment)
                    <li @class(['item', 'hot' => $payment->status === 'due'])>
                        <span class="item-mark" aria-hidden="true">{{ $loop->iteration }}</span>
                        <div class="item-body"><strong class="amount">{{ \App\Support\Riyal::html(__('projects.show.sar', ['amount' => number_format($payment->amount_halalas / 100)])) }}</strong><p class="muted">{{ $payment->text('condition') }}</p></div>
                        <div class="item-end">
                            <x-state :of="$payment->status" :text="__('projects.payment.'.$payment->status)" />
                            @if ($manages && $payment->status === 'due')
                                <form method="post" action="{{ route('projects.payments.paid', [$project, $payment->id]) }}">
                                    @csrf
                                    <button class="button pay"><x-icon name="pay" /><span>{{ __('projects.payment.mark') }}</span></button>
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    <div class="tiles">
        @if ($approval)
            <section class="panel" aria-labelledby="approval-title">
                <x-panel-head icon="approve" id="approval-title" :title="__('projects.files.approval')" />
                <p>{{ __('projects.show.ref') }}: <strong><bdi>{{ $approval->ref }}</bdi></strong></p>
                @if ($approval->document_url)
                    <a class="file" href="{{ $approval->document_url }}" rel="noreferrer"><span class="file-kind" aria-hidden="true">PDF</span><span class="file-text"><bdi>{{ __('projects.mail.document') }}</bdi></span><x-icon name="down" /></a>
                @endif
            </section>
        @endif
        @foreach (collect(App\Support\Projects\ProjectFiles::CATEGORIES)->sortBy(fn (string $category): bool => ! $files->has($category)) as $category)
            @php($group = $files->get($category, collect()))
            <section @class(['panel', 'bare' => $group->isEmpty()]) aria-labelledby="files-{{ $category }}">
                <x-panel-head :icon="$icons[$category]" id="files-{{ $category }}" :title="__('projects.files.'.$category)" :count="$group->count() > 1 ? $group->count() : null" />
                @forelse ($group as $file)
                    <x-file :file="$file" :project="$project" />
                @empty
                    <p class="muted">{{ __('projects.files.none') }}</p>
                @endforelse
            </section>
        @endforeach
    </div>
    @if ($manages)
        <section class="panel" aria-labelledby="add-title">
            <x-panel-head icon="up" id="add-title" :title="__('projects.files.add')" />
            <form class="upload" method="post" action="{{ route('projects.documents.upload', $project) }}" enctype="multipart/form-data">
                @csrf
                <fieldset class="kinds">
                    <legend>{{ __('projects.files.category') }}</legend>
                    @foreach (App\Support\Projects\ProjectFiles::CATEGORIES as $category)
                        <label class="kind"><input type="radio" name="category" value="{{ $category }}" required @checked($loop->first)><span><x-icon :name="$icons[$category]" />{{ __('projects.files.'.$category) }}</span></label>
                    @endforeach
                </fieldset>
                @include('projects._drop', ['label' => __('projects.files.pick')])
                <button class="button upload-go"><x-icon name="up" /><span>{{ __('projects.upload.submit') }}</span></button>
            </form>
        </section>
    @endif
</x-project>
