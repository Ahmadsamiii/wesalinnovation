<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Support\Help\Tickets;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** طابور تذاكر الدعم الفني لمن يتولاها: مسؤول الدعم الفني ومدير النظام. ما ينتظر الرد أولًا. */
class SupportQueueController extends Controller
{
    public function __invoke(Request $request): View
    {
        abort_unless(Tickets::handles($request->user()), 404);

        $filter = TicketStatus::tryFrom((string) $request->query('status'));
        $all = $request->query('status') === 'all';
        $status = $filter ?? ($all ? null : TicketStatus::Open);
        $counts = SupportTicket::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.support', [
            'user' => $request->user(),
            'status' => $status,
            'counts' => $counts,
            'tickets' => SupportTicket::with('user')->when($status, fn ($query) => $query->where('status', $status))
                ->orderByDesc('updated_at')->orderByDesc('id')->simplePaginate(20)->withQueryString(),
        ]);
    }
}
