<?php

namespace App\Http\Controllers\Contracts;

use App\Models\Project;
use App\Support\Contracts\ClientSeal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** ختم الجهة بعد إرسال بياناتها: حفظه وحذفه. وفي نموذج البيانات يُحفظ معها. */
class SealController extends ContractBaseController
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        $contract = $this->contract($request, $project, 'client');
        $file = $request->validate(['seal' => ClientSeal::rules('required')], ['seal.*' => __('contracts.server.invalid.seal')])['seal'];
        ClientSeal::store($contract, $request->user(), $file);

        return back()->with('notice', __('contracts.server.notice.seal_saved'));
    }

    public function destroy(Request $request, Project $project): RedirectResponse
    {
        ClientSeal::remove($this->contract($request, $project, 'client'), $request->user());

        return back()->with('notice', __('contracts.server.notice.seal_removed'));
    }
}
