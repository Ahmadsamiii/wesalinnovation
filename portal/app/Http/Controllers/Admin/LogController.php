<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Staff\ChangeLog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class LogController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('admin.log', ['user' => $request->user(), 'entries' => ChangeLog::page()]);
    }
}
