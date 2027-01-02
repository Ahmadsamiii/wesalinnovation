<?php

namespace App\Http\Controllers\Support;

use App\Enums\TicketCategory;
use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Support\Help\Tickets;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** تذاكر الدعم الفني لصاحب الحساب. يدخل التذكرة صاحبها ومن يتولى التذاكر، وغيرهم يُجاب 404. */
class SupportController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('support.index', [
            'user' => $user,
            'counts' => Tickets::counts($user),
            'tickets' => SupportTicket::where('user_id', $user->id)->orderByDesc('updated_at')->orderByDesc('id')->simplePaginate(15),
        ]);
    }

    /** تتبع تذكرة برقمها: WS-00001 أو 1. ما ليس لصاحبه يُجاب كغير الموجود، فلا يُعرف برقم غيره. */
    public function track(Request $request): RedirectResponse
    {
        $request->validate(['ref' => ['required', 'string', 'max:20']]);
        $id = (int) preg_replace('/\D/', '', (string) $request->query('ref'));
        $ticket = $id > 0 ? SupportTicket::find($id) : null;

        if ($ticket === null || ! Tickets::canOpen($request->user(), $ticket)) {
            return back()->withInput()->withErrors(['ref' => __('support.track.none')]);
        }

        return redirect()->route('support.show', $ticket);
    }

    public function create(Request $request): View
    {
        $category = TicketCategory::tryFrom((string) $request->query('category')) ?? TicketCategory::Data;

        return view('support.create', ['user' => $request->user(), 'category' => $category, 'topic' => $request->query('topic')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::enum(TicketCategory::class)],
            'topic' => ['nullable', 'required_if:category,data', Rule::in(TicketCategory::topics())],
            'subject' => ['nullable', 'string', 'min:4', 'max:120'],
            'body' => ['required', 'string', 'min:10', 'max:3000'],
        ]);
        $category = TicketCategory::from($data['category']);
        $subject = trim((string) ($data['subject'] ?? ''));

        $ticket = Tickets::open($request->user(), [
            'category' => $category->value,
            'topic' => $category === TicketCategory::Data ? $data['topic'] : null,
            'subject' => $subject === '' ? null : $subject,
            'body' => trim($data['body']),
        ]);

        return redirect()->route('support.show', $ticket)->with('notice', __('support.sent', ['ref' => $ticket->reference()]));
    }

    public function show(Request $request, SupportTicket $ticket): View
    {
        $this->authorizeTicket($request, $ticket);

        return view('support.show', [
            'user' => $request->user(), 'ticket' => $ticket->load('user'), 'replies' => $ticket->replies()->with('user')->get(),
            'staff' => $ticket->user_id !== $request->user()->id,
        ]);
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->authorizeTicket($request, $ticket);

        if ($ticket->isClosed()) {
            return redirect()->route('support.show', $ticket)->with('error', __('support.closed_no_reply'));
        }

        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:3000']]);
        Tickets::reply($ticket, $request->user(), trim($data['body']));

        return redirect()->route('support.show', $ticket)->with('notice', __('support.replied'));
    }

    public function close(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->authorizeTicket($request, $ticket);
        $ticket->isClosed() || Tickets::close($ticket, $request->user());

        return redirect()->route('support.show', $ticket)->with('notice', __('support.closed'));
    }

    public function reopen(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->authorizeTicket($request, $ticket);
        $ticket->isClosed() && Tickets::reopen($ticket, $request->user());

        return redirect()->route('support.show', $ticket)->with('notice', __('support.reopened'));
    }

    private function authorizeTicket(Request $request, SupportTicket $ticket): void
    {
        abort_unless(Tickets::canOpen($request->user(), $ticket), 404);
    }
}
