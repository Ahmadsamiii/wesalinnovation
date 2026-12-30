{{-- أول ما يراه من يفتح المشروع: أين وصل، وما المطلوب الآن، ومن ينجزه. ونقطة الاعتماد المفتوحة معها مهلتها. --}}
@php($step = App\Support\Projects\NextStep::of($project, $user, $role))
@if ($step)
    <section @class(['panel', 'next-card', 'mine' => $step['mine']]) aria-labelledby="next-title" data-tour="next">
        <ol class="track" aria-label="{{ __('guide.stages') }}">
            @foreach (App\Support\Projects\NextStep::stages($project) as $stage)
                <li class="{{ $stage['state'] }}" @if ($stage['state'] === 'now') aria-current="step" @endif>
                    <i aria-hidden="true">@if ($stage['state'] === 'done')<x-icon name="check" />@else{{ $loop->iteration }}@endif</i>
                    <span>{{ $stage['label'] }}@if ($stage['state'] === 'done')<span class="vh"> {{ __('contracts.ui.step_done') }}</span>@endif</span>
                </li>
            @endforeach
        </ol>
        <div class="next-now">
            <span class="ph-icon"><x-icon :name="$step['mine'] ? 'flag' : 'clock'" /></span>
            <div class="next-text">
                <p class="next-eye">{{ __($step['mine'] ? 'guide.now' : 'guide.waiting') }}</p>
                <h2 id="next-title">{{ $step['title'] }}</h2>
                <p class="muted">{{ $step['about'] }}</p>
            </div>
            @if ($waiting->isEmpty())
                <a class="button {{ $step['mine'] ? 'primary' : 'secondary' }}" href="{{ $step['url'] }}"><span>{{ $step['action'] }}</span><x-icon name="next" /></a>
            @endif
        </div>
        @foreach ($waiting as $gate)
            <x-countdown :window="App\Support\Projects\ReplyWindow::of($project, $gate)" :small="$role !== 'owner'" :name="$gate->text('name')">
                <a class="button {{ $step['mine'] ? 'primary' : '' }}" href="{{ route('projects.approvals', $project) }}"><x-icon :name="$role === 'owner' ? 'approve' : 'eye'" /><span>{{ __($role === 'owner' ? 'projects.window.open_page' : 'projects.show.view') }}</span></a>
            </x-countdown>
        @endforeach
    </section>
@endif
