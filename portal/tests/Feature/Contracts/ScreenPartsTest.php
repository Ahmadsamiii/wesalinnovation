<?php

namespace Tests\Feature\Contracts;

use App\Models\Contract;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/** أجزاء شاشات العقد: رسائل الحقول، والأسماء، والأزرار، وبيانات العقد بعد توقيعه. */
class ScreenPartsTest extends ContractTestCase
{
    public function test_the_authorization_date_is_refused_in_the_language_of_the_page(): void
    {
        $this->reach('details');
        $cases = [now()->addMonth()->toDateString() => 'future', '1980-01-01' => 'date', 'xx' => 'date'];

        foreach (['ar', 'en'] as $locale) {
            foreach ($cases as $date => $key) {
                $this->speaking($this->owner, $locale)->from($this->to('show'))->post($this->to('details'), $this->details(['auth_date' => $date]))
                    ->assertSessionHasErrors(['auth_date' => __('contracts.server.invalid.'.$key, [], $locale)]);
            }
        }
    }

    public function test_a_name_written_in_latin_letters_is_kept_for_the_english_pages(): void
    {
        $this->reach('details');
        $this->on($this->owner)->post($this->to('details'), $this->details(['signatory_name' => 'Khalid Sample', 'signatory_email' => 'chairman@example.sa']));
        $this->reach('client_sign');

        $this->assertSame('Khalid Sample', User::where('email', 'chairman@example.sa')->sole()->name_en);
    }

    public function test_no_name_is_made_from_the_mailbox_of_a_client(): void
    {
        $this->owner->forceFill(['name_en' => null, 'email' => 'chairman@example.sa'])->save();

        $this->speaking($this->owner, 'en')->get(route('projects.show', $this->project))->assertOk()->assertSee('chairman@example.sa')->assertDontSee('Chairman');
    }

    public function test_the_first_waiting_contract_alone_has_the_main_button(): void
    {
        $this->reach('request');
        $this->on($this->pm)->get(route('home'))->assertSee('<a class="button primary" href="'.$this->to('show').'"><span>', false);
        $this->get(route('projects.show', $this->project))->assertSee('<a class="button primary" href="'.$this->to('show').'"><span>'.__('contracts.server.task_action.request'), false);

        $second = Contract::of($this->newProject('TESTOFF2'));
        $second->update(['step' => 'request', 'step_since' => now()]);
        $home = $this->get(route('home'))->assertSee('<a class="button secondary" href="', false)->getContent();
        $this->assertSame(1, substr_count($home, '<a class="button primary" href="'));
    }

    public function test_the_signed_contract_shows_its_number_and_date(): void
    {
        $this->reach('ceo_sign');
        $this->track($this->pm)->assertDontSee(__('contracts.server.summary.effective'));
        $contract = $this->reach('done');

        foreach ([$this->pm, $this->owner] as $user) {
            $this->track($user)->assertSeeInOrder([__('contracts.server.summary.number'), $contract->number, __('contracts.server.summary.effective')])
                ->assertSee('data-signed="'.$contract->id.'"', false);
        }
    }

    public function test_the_draft_carries_the_fingerprint_of_the_text_it_shows(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);

        $this->on($this->lawyer)->get($this->to('draft', ['part' => 'a9']))->assertOk()
            ->assertSee('name="loaded" value="'.$this->loaded('a9').'"', false)->assertSee('data-key="draft.', false)->assertDontSee('data-party', false);
    }

    public function test_changed_details_offer_an_update_in_the_draft(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $this->contract()->details->update(['address' => '2 شارع التجربة، أبها']);

        foreach (['ar', 'en'] as $locale) {
            $this->speaking($this->lawyer, $locale)->get($this->to('draft'))->assertSee('data-party', false)->assertSee('2 شارع التجربة، أبها')
                ->assertSee(__('contracts.ui.party.refresh', [], $locale));
        }

        $this->post($this->to('draft.party'), ['step' => 'drafting'])->assertSessionMissing('error');
        $this->get($this->to('draft'))->assertDontSee('data-party', false);
    }

    public function test_a_changed_value_without_the_contract_language_is_written_by_the_drafter(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer, 'en', ['client' => 'Sample organisation', 'caddr' => '1 Sample Street, Abha', 'csign' => 'Khalid Sample', 'ctitle' => 'Chairman', 'crep' => 'Salma Sample']);
        $this->contract()->details->update(['address' => '2 شارع التجربة، أبها']);

        $this->speaking($this->lawyer, 'en')->get($this->to('draft'))->assertSee('name="values[caddr]"', false)->assertDontSee('شارع التجربة');
        $this->post($this->to('draft.party'), ['step' => 'drafting', 'values' => ['caddr' => '2 Sample Street, Abha']])->assertSessionMissing('error');
        $this->get($this->to('draft', ['part' => 'parties']))->assertSee('2 Sample Street, Abha');
    }

    public function test_the_manager_can_return_the_contract_from_the_client_signature(): void
    {
        $this->reach('client_sign');
        $this->track($this->pm)->assertSee(__('contracts.ui.status.reopen'))->assertSee('action="'.$this->to('sign.return').'"', false);
        $this->track($this->lawyer)->assertDontSee(__('contracts.ui.status.reopen'));
        $this->reach('ceo_sign');
        $this->track($this->pm)->assertDontSee(__('contracts.ui.status.reopen'));
    }

    public function test_a_contract_signed_outside_says_that_no_copy_is_here(): void
    {
        $this->reach('drafting');
        $this->on($this->admin())->post(route('projects.advance', $this->project), ['from' => 'awaiting_contract']);

        foreach ([$this->pm, $this->owner] as $user) {
            $this->track($user)->assertSee(__('contracts.ui.status.outside'))->assertDontSee(__('contracts.server.summary.effective'))->assertDontSee($this->to('pdf'), false)->assertDontSee($this->to('read'), false);
        }
    }

    public function test_the_drafter_reaches_the_text_from_the_bar_of_the_phone(): void
    {
        $this->reach('pm_review');
        $this->note($this->pm)->assertCreated();
        $edit = '<a class="lk" data-edit href="'.$this->to('draft').'"><svg class="icon"';
        $this->assertStringNotContainsString($edit, $this->bar($this->pm));

        $this->sendNotes($this->pm);
        $this->assertStringContainsString($edit, $this->bar($this->lawyer));
    }

    public function test_the_first_article_leads_to_the_next_at_the_end_of_the_line(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $page = $this->on($this->lawyer)->get($this->to('draft', ['part' => 'parties']))->assertSee('rel="next"', false);
        $page->assertDontSee('rel="prev"', false)->assertDontSee('data-following', false);
        $this->assertStringContainsString('.pager [rel=next]{margin-inline-start:auto}', file_get_contents(public_path('css/contract.css')));
    }

    public function test_links_of_words_alone_carry_an_icon(): void
    {
        $page = $this->on($this->admin())->get(route('home'))->assertOk()->getContent();

        foreach (['/<a class="open"[^>]*><span>[^<]+<\/span><svg class="icon"/u', '/<a class="bell-all"[^>]*><svg class="icon"/u'] as $link) {
            $this->assertMatchesRegularExpression($link, $page);
        }
    }

    public function test_every_template_names_the_codes_the_portal_sends(): void
    {
        $phrases = ['ar' => 'ورموز التحقق المرسلة إلى البريد أو الجوال المسجل', 'en' => 'the codes sent to the registered email or mobile'];

        foreach (glob(resource_path('contracts/*.json')) as $file) {
            $this->assertStringContainsString($phrases[str_contains($file, '.en.') ? 'en' : 'ar'], file_get_contents($file), $file);
        }
    }

    /** شريط الجوال وحده من صفحة المراجعة. */
    private function bar(User $user): string
    {
        $html = $this->on($user)->get($this->to('show'))->assertOk()->assertViewIs('contracts.review')->getContent();

        return strstr(strstr($html, '<div class="bar"'), '</div>', true);
    }

    private function track(User $user): TestResponse
    {
        return $this->on($user)->get($this->to('show', ['view' => 'status']))->assertOk()->assertViewIs('contracts.status');
    }

    private function speaking(User $user, string $locale): static
    {
        $user->forceFill(['locale' => $locale])->save();

        return $this->on($user)->withUnencryptedCookie('portal_locale', $locale);
    }
}
