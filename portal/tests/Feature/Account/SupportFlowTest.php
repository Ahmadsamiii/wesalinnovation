<?php

namespace Tests\Feature\Account;

use App\Enums\PortalSystem;
use App\Enums\TicketStatus;
use App\Mail\SupportTicketMail;
use App\Models\Notice;
use App\Models\RoleAssignment;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Help\Tickets;
use Illuminate\Support\Facades\Mail;

class SupportFlowTest extends AccountTestCase
{
    private function officer(): User
    {
        $officer = User::factory()->create(['name' => 'مسؤول دعم تجريبي', 'name_en' => 'Sample Officer']);
        RoleAssignment::create(['user_id' => $officer->id, 'system' => PortalSystem::It, 'role' => 'support_officer']);

        return $officer;
    }

    private function ticket(): SupportTicket
    {
        return Tickets::open($this->person, $this->request());
    }

    /** @return list<string> */
    private function sentTo(): array
    {
        return Mail::sent(SupportTicketMail::class)->map(fn (SupportTicketMail $mail): string => $mail->audience.':'.$mail->event)->sort()->values()->all();
    }

    public function test_opening_a_ticket_mails_its_owner_and_the_admin_when_there_is_no_support_officer(): void
    {
        Mail::fake();
        $this->ticket();

        Mail::assertSent(SupportTicketMail::class, fn (SupportTicketMail $mail): bool => $mail->hasTo($this->person->inbox()) && $mail->audience === 'owner');
        Mail::assertSent(SupportTicketMail::class, fn (SupportTicketMail $mail): bool => $mail->hasTo($this->admin->inbox()) && $mail->audience === 'staff');
        $this->assertSame(['owner:opened', 'staff:opened'], $this->sentTo());
    }

    public function test_the_support_officer_gets_the_ticket_instead_of_the_admin(): void
    {
        Mail::fake();
        $officer = $this->officer();
        $this->ticket();

        Mail::assertSent(SupportTicketMail::class, fn (SupportTicketMail $mail): bool => $mail->hasTo($officer->inbox()));
        Mail::assertNotSent(SupportTicketMail::class, fn (SupportTicketMail $mail): bool => $mail->hasTo($this->admin->inbox()));
        $this->assertSame(1, Notice::where('user_id', $officer->id)->count());
        $this->assertSame(0, Notice::where('user_id', $this->admin->id)->count());
    }

    public function test_every_move_on_the_ticket_reaches_the_other_side_by_mail(): void
    {
        $officer = $this->officer();
        $ticket = $this->ticket();
        Mail::fake();

        Tickets::reply($ticket, $officer, 'تم التعديل.');
        Tickets::reply($ticket, $this->person, 'شكرًا لكم.');
        Tickets::close($ticket, $officer);
        Tickets::reopen($ticket, $this->person);

        $this->assertSame(['owner:closed', 'owner:reply', 'staff:reopened', 'staff:reply'], $this->sentTo());
    }

    public function test_the_mail_names_the_ticket_and_never_carries_the_reply(): void
    {
        $ticket = $this->ticket();
        $mail = (new SupportTicketMail($ticket, 'reply', 'owner'))->greet($this->person);

        $html = $mail->render();
        $this->assertStringContainsString($ticket->reference(), $html);
        $this->assertStringContainsString(route('support.show', $ticket), $html);
        $this->assertFalse($mail->copied());
    }

    public function test_the_support_officer_handles_tickets_and_sees_the_queue(): void
    {
        $officer = $this->officer();
        $ticket = $this->ticket();

        $this->signedIn($officer)->get(route('admin.support'))->assertOk()->assertSee('تحديث رقم الجوال');
        $this->get(route('support.show', $ticket))->assertOk();
        $this->post(route('support.reply', $ticket), ['body' => 'تم التعديل بنجاح.'])->assertRedirect();
        $this->assertSame(TicketStatus::Answered, $ticket->fresh()->status);
        $this->get(route('admin.users'))->assertNotFound();
        $this->get(route('home'))->assertOk()->assertSee(route('admin.support'), false);
    }

    public function test_an_ordinary_person_does_not_see_the_queue_or_other_tickets(): void
    {
        $this->signedIn($this->person)->get(route('admin.support'))->assertNotFound();
        $this->get(route('home'))->assertOk()->assertDontSee(route('admin.support'), false)->assertSee(route('support.index'), false);
    }

    public function test_a_person_tracks_their_ticket_by_its_number(): void
    {
        $ticket = $this->ticket();

        $this->signedIn($this->person)->get(route('support.track', ['ref' => $ticket->reference()]))->assertRedirect(route('support.show', $ticket));
        $this->get(route('support.track', ['ref' => (string) $ticket->id]))->assertRedirect(route('support.show', $ticket));
        $this->get(route('support.track', ['ref' => 'ws-'.str_pad((string) $ticket->id, 5, '0', STR_PAD_LEFT)]))->assertRedirect(route('support.show', $ticket));
    }

    public function test_tracking_does_not_reveal_anyone_elses_ticket(): void
    {
        $ticket = $this->ticket();
        $stranger = User::factory()->create();

        $this->signedIn($stranger)->from(route('support.index'))->get(route('support.track', ['ref' => $ticket->reference()]))
            ->assertRedirect(route('support.index'))->assertSessionHasErrors(['ref' => __('support.track.none')]);
        $this->from(route('support.index'))->get(route('support.track', ['ref' => 'WS-99999']))->assertSessionHasErrors(['ref' => __('support.track.none')]);
        $this->get(route('support.track', ['ref' => 'abc']))->assertSessionHasErrors('ref');
        $this->get(route('support.track'))->assertSessionHasErrors('ref');
    }

    public function test_the_support_entry_is_in_the_side_menu_of_every_page(): void
    {
        $ticket = $this->ticket();

        foreach ([route('home'), route('notices.index'), route('account'), route('support.show', $ticket)] as $url) {
            $this->signedIn($this->person)->get($url)->assertOk()->assertSee('data-tip="الدعم الفني"', false);
        }

        $this->signedIn($this->admin)->get(route('admin.users'))->assertOk()->assertSee('data-tip="الدعم الفني"', false);
    }

    public function test_the_role_is_named_and_assignable_in_the_it_system(): void
    {
        $this->assertContains('support_officer', PortalSystem::It->assignableRoles());
        $this->assertSame('مسؤول الدعم الفني', __('portal.role.support_officer.m'));
        $this->assertSame('Technical support officer', trans('portal.role.support_officer.m', [], 'en'));
    }
}
