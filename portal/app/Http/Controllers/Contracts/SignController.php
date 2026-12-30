<?php

namespace App\Http\Controllers\Contracts;

use App\Mail\SignCodeMail;
use App\Models\Contract;
use App\Models\ContractSignature;
use App\Models\Project;
use App\Support\AttemptResult;
use App\Support\CodeAttempt;
use App\Support\CodeInput;
use App\Support\Contracts\ContractAccess;
use App\Support\Contracts\ContractFacts;
use App\Support\Contracts\Flow;
use App\Support\Contracts\SignatureImage;
use App\Support\Contracts\Signing;
use App\Support\Contracts\StepMoved;
use App\Support\Contracts\Strokes;
use App\Support\EmailCode;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** توقيع العقد: رسم التوقيع أو صورته مع الموافقة، ثم رمز البريد. */
class SignController extends ContractBaseController
{
    public function show(Request $request, Project $project): View|RedirectResponse
    {
        $contract = $this->contract($request, $project);
        $party = Signing::party($contract);

        if ($party === null || ! ContractAccess::canAct($request->user(), $contract)) {
            return redirect()->route('contract.show', $project)->with(array_filter(['notice' => session('notice'), 'error' => session('error')]));
        }

        $version = $contract->shared();
        $other = $party === 'company' ? $contract->signatureOf('client') : null;

        return $this->page('sign', 'sign', $contract, [
            'document' => $version->document, 'party' => $party, 'signer' => Signing::shown($contract),
            'version' => ['id' => $version->id, 'number' => $version->sharedNumber()], 'other' => $other === null ? null : $this->signature($other),
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $contract = $this->signing($request, $project);
        $data = $request->validate([
            'version' => ['required', 'integer'], 'seal' => ['nullable', 'string'], 'consent' => ['accepted'],
            'strokes' => ['required_without:image', 'nullable', 'string'], 'image' => ['nullable', 'string'],
        ], ['consent.*' => __('contracts.server.invalid.consent'), 'strokes.*' => __('contracts.server.invalid.strokes')]);

        if ((int) $data['version'] !== $contract->shared_version_id) {
            throw new StepMoved;
        }

        Signing::sameSeal($contract, (string) ($data['seal'] ?? ''));
        Signing::hold($contract, $contract->shared_version_id, self::ink($data));

        return $this->send($request, $contract, null);
    }

    public function code(Request $request, Project $project): View|RedirectResponse
    {
        $contract = $this->contract($request, $project);

        $held = Signing::held($contract);

        return $held === null || ! ContractAccess::canAct($request->user(), $contract)
            ? redirect()->route('contract.sign', $project)
            : $this->page('code', 'sign', $contract, [
                'inbox' => $request->user()->maskedInbox(), 'strokes' => $held['strokes'], 'signer' => Signing::shown($contract),
            ]);
    }

    public function confirm(Request $request, Project $project): RedirectResponse
    {
        $contract = $this->signing($request, $project);
        $user = $request->user();

        if (($held = Signing::held($contract)) === null) {
            return redirect()->route('contract.sign', $project);
        }

        $code = CodeInput::read($request, 6);
        $result = CodeAttempt::run($user, 'mail', fn (): bool => EmailCode::check($user, $code, self::purpose($contract)));

        if ($result !== AttemptResult::Passed) {
            return back()->withErrors(['code' => __('contracts.server.code.'.($result === AttemptResult::Wrong ? 'wrong' : 'locked'))]);
        }

        $moved = Signing::sign($contract, $user, $held, $request);
        Signing::forget();

        return $this->toContract($moved, $moved->isDone() ? 'complete' : 'signed');
    }

    public function resend(Request $request, Project $project): RedirectResponse
    {
        $contract = $this->signing($request, $project);

        return Signing::held($contract) === null
            ? redirect()->route('contract.sign', $project)
            : $this->send($request, $contract, __('portal.two_factor.resent'));
    }

    /**
     * التوقيع من صورته إن أُرسلت، وإلا فمن رسمه.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function ink(array $data): array
    {
        $field = filled($data['image'] ?? null) ? 'image' : 'strokes';
        $ink = $field === 'image' ? SignatureImage::read($data['image']) : Strokes::read($data['strokes'] ?? null);

        return $ink ?? throw ValidationException::withMessages([$field => __('contracts.server.invalid.'.($field === 'image' ? 'signature' : 'strokes'))]);
    }

    /** العقد في خطوة توقيع، وهذا المستخدم صاحبها. */
    private function signing(Request $request, Project $project): Contract
    {
        $contract = $this->contract($request, $project);
        $seen = $this->seen($request);

        if (Signing::party($contract) === null || ($seen !== null && $seen !== $contract->step)) {
            throw new StepMoved;
        }

        Flow::mustAct($request->user(), $contract);

        return $contract;
    }

    private function send(Request $request, Contract $contract, ?string $notice): RedirectResponse
    {
        $user = $request->user();
        $reason = EmailCode::send($user, self::purpose($contract), fn (string $code): SignCodeMail => new SignCodeMail($code, $contract));

        // لا رمز صالح في الطريق: يبقى في صفحة التوقيع ومعه السبب.
        if ($reason !== null && ! EmailCode::hasActive($user, self::purpose($contract))) {
            return redirect()->route('contract.sign', $contract->project_id)->with('error', __('portal.two_factor.'.$reason));
        }

        $text = $reason === null ? $notice : __('portal.two_factor.'.$reason);

        return redirect()->route('contract.code', $contract->project_id)->with(array_filter(['notice' => $text]));
    }

    /** رمز العقد يوقّعه وحده: لا يوقّعه رمز دخول ولا رمز عقد آخر. */
    private static function purpose(Contract $contract): string
    {
        return 'contract.'.$contract->id;
    }

    /**
     * @return array<string, mixed>
     */
    private function signature(ContractSignature $signature): array
    {
        return [
            'entity' => $signature->entity, 'name' => $signature->name, 'title' => $signature->title,
            'date' => ContractFacts::time($signature->signed_at), 'strokes' => $signature->strokes,
        ];
    }
}
