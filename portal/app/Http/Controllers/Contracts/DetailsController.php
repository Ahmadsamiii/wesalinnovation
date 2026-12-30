<?php

namespace App\Http\Controllers\Contracts;

use App\Models\Project;
use App\Support\Contracts\ClientSeal;
use App\Support\Contracts\ContractAccess;
use App\Support\Contracts\Details;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** بيانات الجهة: حفظها وإرسالها من مالك المشروع، وإعادتها من مديره. */
class DetailsController extends ContractBaseController
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        $contract = $this->contract($request, $project, 'client');
        $intent = $request->validate(['intent' => ['required', 'in:save,send,unseal']])['intent'];
        $send = $intent === 'send';
        $same = $request->boolean('same_person');
        $rules = Details::rules($send, $same, $contract->details?->auth_path !== null) + ['seal' => ClientSeal::rules('nullable')];
        $data = $request->validate($rules, $this->messages());
        $email = $same ? 'rep_email' : 'signatory_email';

        if (isset($data[$email]) && ! Details::canSign($data[$email])) {
            throw ValidationException::withMessages([$email => __('contracts.server.invalid.signer')]);
        }

        $seal = Arr::pull($data, 'seal');
        $contract = Details::save($contract, $request->user(), $this->seen($request), ['intent' => $send ? 'send' : 'save'] + $data);

        if ($intent === 'unseal') {
            ClientSeal::remove($contract, $request->user());
        } elseif ($seal !== null) {
            ClientSeal::store($contract, $request->user(), $seal);
        }

        return $this->toContract($contract, ['save' => 'saved', 'send' => 'details_sent', 'unseal' => 'seal_removed'][$intent]);
    }

    public function giveBack(Request $request, Project $project): RedirectResponse
    {
        $contract = $this->contract($request, $project, 'pm', 'admin');
        Details::giveBack($contract, $request->user(), $this->seen($request), $this->note($request));

        return $this->toContract($contract, 'returned');
    }

    public function reopen(Request $request, Project $project): RedirectResponse
    {
        $contract = $this->contract($request, $project, 'pm', 'admin');
        Details::reopen($contract, $request->user(), $this->seen($request), $this->note($request));

        return $this->toContract($contract, 'returned');
    }

    public function change(Request $request, Project $project): RedirectResponse
    {
        $contract = $this->contract($request, $project, 'client');
        Details::requestChange($contract, $request->user(), $this->note($request));

        return $this->toContract($contract, 'change');
    }

    /** سند التفويض: لمن يعمل على العقد، ولمن أرسله من العميل. */
    public function authorization(Request $request, Project $project): StreamedResponse
    {
        $contract = $this->contract($request, $project);
        $details = $contract->details;
        $capacities = ContractAccess::capacities($request->user(), $contract);
        $sender = in_array('client', $capacities, true) && in_array($details?->sent_by, [null, $request->user()->id], true);
        abort_unless($sender || ContractAccess::isInternal($capacities), 403);
        abort_unless($details?->auth_path !== null && Storage::disk('local')->exists($details->auth_path), 404);

        return Storage::disk('local')->download($details->auth_path, $details->auth_name);
    }

    private function note(Request $request): string
    {
        return $request->validate(['note' => ['required', 'string', 'max:2000']])['note'];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        $email = __('contracts.server.invalid.email');
        $phone = __('contracts.server.invalid.phone');

        return [
            'auth_date.before' => __('contracts.server.invalid.future'), 'auth_date.*' => __('contracts.server.invalid.date'),
            'signatory_email.regex' => $email, 'rep_email.regex' => $email,
            'signatory_phone.regex' => $phone, 'rep_phone.regex' => $phone, 'authorization.*' => __('contracts.server.invalid.file'), 'seal.*' => __('contracts.server.invalid.seal'),
        ];
    }
}
