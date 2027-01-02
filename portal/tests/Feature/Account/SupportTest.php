<?php

namespace Tests\Feature\Account;

use App\Enums\AuditAction;
use App\Enums\TicketStatus;
use App\Http\Middleware\SetLocale;
use App\Models\AuditLog;
use App\Models\Notice;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Help\Tickets;

class SupportTest extends AccountTestCase
{
    private function ticket(?User $by = null): SupportTicket
    {
        return Tickets::open($by ?? $this->person, ['category' => 'data', 'topic' => 'phone', 'subject' => 'تحديث رقم الجوال', 'body' => 'رقم الجوال الجديد هو 0511111111 من فضلكم.']);
    }

    public function test_a_person_opens_a_request_and_the_admin_is_told(): void
    {
        $this->signedIn($this->person)->post(route('support.store'), $this->request())->assertRedirect();

        $ticket = SupportTicket::firstOrFail();
        $this->assertSame($this->person->id, $ticket->user_id);
        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertSame('WS-'.str_pad((string) $ticket->id, 5, '0', STR_PAD_LEFT), $ticket->reference());
        $notice = Notice::where('user_id', $this->admin->id)->firstOrFail();
        $this->assertSame('support', $notice->kind);
        $this->assertSame(route('support.show', $ticket, false), $notice->path);
        $this->assertSame(1, Notice::where('user_id', $this->person->id)->count());
        $this->assertSame(1, AuditLog::where('action', AuditAction::SupportOpened)->count());
    }

    public function test_the_kind_of_request_and_the_detail_are_checked(): void
    {
        $this->signedIn($this->person)->post(route('support.store'), $this->request(['category' => 'nonsense']))->assertSessionHasErrors('category');
        $this->post(route('support.store'), $this->request(['topic' => null]))->assertSessionHasErrors('topic');
        $this->post(route('support.store'), $this->request(['topic' => 'salary']))->assertSessionHasErrors('topic');
        $this->post(route('support.store'), $this->request(['body' => 'قصير']))->assertSessionHasErrors('body');
        $this->post(route('support.store'), $this->request(['body' => str_repeat('ا', 3001)]))->assertSessionHasErrors('body');
        $this->assertSame(0, SupportTicket::count());
    }

    public function test_an_empty_title_takes_the_name_of_the_kind_in_the_readers_language(): void
    {
        $this->signedIn($this->person)->post(route('support.store'), $this->request(['subject' => '']))->assertRedirect();
        $ticket = SupportTicket::firstOrFail();

        $this->assertNull($ticket->subject);
        $this->assertSame('تعديل بياناتي', $ticket->title('ar'));
        $this->assertSame('Change my details', $ticket->title('en'));
    }

    public function test_only_the_owner_and_the_admin_open_a_ticket(): void
    {
        $ticket = $this->ticket();
        $stranger = User::factory()->create();

        $this->signedIn($this->person)->get(route('support.show', $ticket))->assertOk()->assertSee('تحديث رقم الجوال');
        $this->signedIn($this->admin)->get(route('support.show', $ticket))->assertOk()->assertSee('موظفة تجريبية');
        $this->signedIn($stranger)->get(route('support.show', $ticket))->assertNotFound();
        $this->post(route('support.reply', $ticket), ['body' => 'محاولة رد'])->assertNotFound();
        $this->post(route('support.close', $ticket))->assertNotFound();
        $this->assertSame(0, $ticket->replies()->count());
    }

    public function test_a_person_sees_only_their_own_requests_in_the_list(): void
    {
        $mine = $this->ticket();
        $theirs = $this->ticket($this->admin);
        $theirs->update(['subject' => 'طلب المدير الخاص']);

        $this->signedIn($this->person)->get(route('support.index'))->assertOk()
            ->assertSee($mine->reference())->assertDontSee('طلب المدير الخاص');
    }

    public function test_the_admin_reply_marks_it_answered_and_tells_the_owner(): void
    {
        $ticket = $this->ticket();

        $this->signedIn($this->admin)->post(route('support.reply', $ticket), ['body' => 'تم تعديل الرقم.'])->assertRedirect(route('support.show', $ticket));

        $this->assertSame(TicketStatus::Answered, $ticket->fresh()->status);
        $this->assertSame(1, $ticket->replies()->count());
        $this->assertSame(1, Notice::where('user_id', $this->person->id)->where('once', 'like', '%-reply-%')->count());
        $this->assertNotNull($ticket->fresh()->last_reply_at);
    }

    public function test_the_owner_reply_returns_it_to_the_queue_and_tells_the_admin(): void
    {
        $ticket = $this->ticket();
        Tickets::reply($ticket, $this->admin, 'هل الرقم صحيح؟');
        Notice::query()->delete();

        $this->signedIn($this->person)->post(route('support.reply', $ticket), ['body' => 'نعم، الرقم صحيح.'])->assertRedirect();

        $this->assertSame(TicketStatus::Open, $ticket->fresh()->status);
        $this->assertSame(1, Notice::where('user_id', $this->admin->id)->count());
        $this->assertSame(0, Notice::where('user_id', $this->person->id)->count());
    }

    public function test_a_closed_ticket_takes_no_reply_until_it_is_reopened(): void
    {
        $ticket = $this->ticket();

        $this->signedIn($this->person)->post(route('support.close', $ticket))->assertRedirect();
        $this->assertSame(TicketStatus::Closed, $ticket->fresh()->status);
        $this->assertNotNull($ticket->fresh()->closed_at);

        $this->post(route('support.reply', $ticket), ['body' => 'رد بعد الإغلاق'])->assertRedirect()->assertSessionHas('error');
        $this->assertSame(0, $ticket->replies()->count());

        $this->post(route('support.reopen', $ticket))->assertRedirect();
        $this->assertSame(TicketStatus::Open, $ticket->fresh()->status);
        $this->assertNull($ticket->fresh()->closed_at);
    }

    public function test_the_admin_closing_a_ticket_tells_the_owner(): void
    {
        $ticket = $this->ticket();

        $this->signedIn($this->admin)->post(route('support.close', $ticket))->assertRedirect();

        $this->assertSame(1, Notice::where('user_id', $this->person->id)->where('once', 'like', '%-closed-%')->count());
        $this->assertSame(1, AuditLog::where('action', AuditAction::SupportClosed)->count());
    }

    public function test_the_queue_is_for_the_admin_and_filters_by_status(): void
    {
        $open = $this->ticket();
        $done = $this->ticket();
        Tickets::close($done, $this->admin);
        $done->update(['subject' => 'طلب مغلق قديم']);
        $open->update(['subject' => 'طلب ينتظر الرد']);

        $this->signedIn($this->admin)->get(route('admin.support'))->assertOk()->assertSee('طلب ينتظر الرد')->assertDontSee('طلب مغلق قديم');
        $this->get(route('admin.support', ['status' => 'closed']))->assertOk()->assertSee('طلب مغلق قديم')->assertDontSee('طلب ينتظر الرد');
        $this->get(route('admin.support', ['status' => 'all']))->assertOk()->assertSee('طلب مغلق قديم')->assertSee('طلب ينتظر الرد');
        $this->signedIn($this->person)->get(route('admin.support'))->assertNotFound();
    }

    public function test_the_ticket_and_queue_pages_open_in_english_without_stray_text(): void
    {
        $ticket = $this->ticket();
        Tickets::reply($ticket, $this->admin, 'Done.');

        foreach ([route('support.show', $ticket), route('admin.support')] as $url) {
            $this->signedIn($this->admin)->withUnencryptedCookie(SetLocale::COOKIE, 'en')->get($url)->assertOk();
            $html = $this->get($url)->getContent();
            $this->assertDoesNotMatchRegularExpression('/(account|support|admin)\.[a-z_]+\.[a-z_]+/u', $html, $url);
        }
    }
}
