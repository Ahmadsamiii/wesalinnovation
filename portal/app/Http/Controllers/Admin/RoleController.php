<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Roles\RoleBackups;
use App\Support\Roles\RoleHolders;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** كل دور: من يحمله، ومن يقوم به حين يشغر. */
class RoleController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.roles', [
            'user' => $request->user(),
            'systems' => RoleBackups::overview(),
            'seen' => RoleBackups::fingerprint(),
            'staff' => RoleHolders::activeStaff()->orderBy('name')->get(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'seen' => ['present', 'nullable', 'string', 'max:5000'],
            'backup' => ['array'],
            'backup.*' => ['array'],
            'backup.*.*' => ['nullable', 'integer'],
        ]);
        $reason = RoleBackups::save($data['backup'] ?? [], $request->user(), $data['seen'] ?? '');

        return redirect()->route('admin.roles')
            ->with($reason === null ? 'notice' : 'error', __('admin.backups.'.($reason ?? 'saved')));
    }
}
