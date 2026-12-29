<?php

namespace App\Http\Controllers\Contracts;

use App\Models\Project;
use App\Support\Contracts\Flow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** قرار المراجع: اعتماد المسودة، أو إرسال ملاحظاته عليها. */
class ReviewController extends ContractBaseController
{
    public function __invoke(Request $request, Project $project): RedirectResponse
    {
        $contract = $this->contract($request, $project);
        $data = $request->validate([
            'intent' => ['required', 'in:approve,notes'], 'version' => ['required', 'integer'], 'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $user = $request->user();
        $seen = $this->seen($request);

        if ($data['intent'] === 'notes') {
            return $this->toContract(Flow::sendNotes($contract, $user, $seen, (int) $data['version']), 'notes');
        }

        $moved = Flow::approve($contract, $user, $seen, $data);

        return $this->toContract($moved, $moved->step === 'client_sign' ? 'client_approved' : 'approved');
    }
}
