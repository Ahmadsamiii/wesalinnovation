<?php

namespace Tests\Feature\Contracts;

use App\Models\ContractNote;
use App\Support\Contracts\Document;
use Illuminate\Testing\TestResponse;

/** بيانات الجهة تتغير بعد إنشاء المسودة، فلا يوقّع أحد على بيانات قديمة. */
class PartyDataTest extends ContractTestCase
{
    public function test_corrected_details_reach_the_draft_before_it_is_sent(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $this->complete();
        $this->savePart($this->lawyer, 'a6', ['blocks' => ['b1' => $this->unit('a6.b1').' نص أضافه المحامي.']])->assertOk();
        $this->savePart($this->lawyer, 'parties', ['blocks' => ['b3' => 'السادة '.$this->unit('parties.b3')]])->assertOk();
        $this->correct(['signatory_name' => 'نورة الجديدة', 'signatory_title' => 'الأمين العام', 'signatory_email' => 'new@example.sa', 'entity_name' => 'جهة تجريبية ثانية']);

        $this->draftAndSend()->assertSessionHas('error', __('contracts.server.refused.party_changed'));
        $this->on($this->lawyer)->get($this->to('draft'))->assertOk()
            ->assertViewHas('party', fn (array $party): bool => array_column($party['changes'], 'new', 'key')['csign'] === 'نورة الجديدة' && $party['parts'] === []);
        $this->refresh();

        $text = $this->unit('parties.b3');
        $this->assertStringStartsWith('السادة جهة تجريبية ثانية', $text);
        $this->assertStringContainsString('نورة الجديدة بصفة الأمين العام', $text);
        $this->assertStringEndsWith('نص أضافه المحامي.', $this->unit('a6.b1'));
        $this->assertContains('جهة تجريبية ثانية', array_column($this->contract()->current()->document['summary'], 1));
        $this->on($this->lawyer)->get($this->to('draft'))->assertViewHas('party', null);
        $this->signedBy('نورة الجديدة', 'الأمين العام', 'جهة تجريبية ثانية');
    }

    public function test_party_data_changed_in_the_text_alone_is_caught(): void
    {
        $this->reach('client_review');
        $text = $this->unit('parties.b3');
        $at = mb_strpos($text, 'خالد التجريبي');
        // الاسم الجديد يحوي القديم كاملًا، ومع ذلك يُعرف الاختلاف.
        $this->note($this->owner, ['kind' => 'edit', 'body' => 'خالد التجريبي الثاني', 'segments' => [['u' => 'parties.b3', 'a' => $at, 'b' => $at + mb_strlen('خالد التجريبي')]]])->assertCreated();
        $this->sendNotes($this->owner);
        $this->on($this->lawyer)->postJson($this->to('notes.resolve', [ContractNote::sole()->id]), ['action' => 'apply'])->assertOk();
        $this->draftAndSend()->assertSessionHas('error', __('contracts.server.refused.party_text', ['parts' => 'طرفا العقد']));

        // التصحيح في البيانات نفسها: يعيدها المدير إلى العميل، ثم تنتقل إلى المسودة.
        $this->on($this->pm)->get($this->to('show'))->assertViewHas('canReturn', true);
        $this->on($this->pm)->post($this->to('details.return'), ['step' => 'drafting', 'note' => 'اسم المفوّض'])->assertSessionHas('notice');
        $this->on($this->owner)->post($this->to('details'), $this->details(['signatory_name' => 'خالد التجريبي الثاني']))->assertSessionHasNoErrors();
        $this->on($this->pm)->post($this->to('request'), ['step' => 'request']);
        $this->refresh();
        $this->signedBy('خالد التجريبي الثاني', 'رئيس مجلس الإدارة', 'جهة تجريبية');
    }

    public function test_the_refresh_restores_a_text_that_lost_the_data(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $this->complete();
        $before = $this->unit('parties.b3');
        $this->savePart($this->lawyer, 'parties', ['blocks' => ['b3' => 'الطرف الثاني.']])->assertOk();
        $this->on($this->lawyer)->get($this->to('draft'))->assertViewHas('party', ['changes' => [], 'parts' => ['طرفا العقد'], 'written' => []]);
        $this->refresh();
        $this->assertSame($before, $this->unit('parties.b3'));
    }

    public function test_words_added_before_a_value_are_caught(): void
    {
        $text = $this->drafted();

        foreach (['بصفة رئيس' => 'بصفة نائب رئيس', 'رقم 1234' => 'رقم 91234', 'العقد خالد' => 'العقد الوكيل خالد'] as $from => $to) {
            $this->assertStringContainsString($from, $text);
            $this->savePart($this->lawyer, 'parties', ['blocks' => ['b3' => str_replace($from, $to, $text)]])->assertOk();
            $this->draftAndSend()->assertSessionHas('error', __('contracts.server.refused.party_text', ['parts' => 'طرفا العقد']));
        }
    }

    public function test_a_title_joined_by_a_hyphen_is_another_title(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer, 'en', ['caddr' => '1 Sample Street', 'csign' => 'Khalid Sample', 'ctitle' => 'President', 'crep' => 'Salma Sample']);
        $this->complete('None');
        $text = $this->unit('parties.b3');

        foreach (['Vice-President' => false, 'Co/President' => false, 'President' => true] as $title => $passes) {
            $this->savePart($this->lawyer, 'parties', ['blocks' => ['b3' => str_replace(', President', ', '.$title, $text)]])->assertOk();
            $sent = $this->draftAndSend();
            $passes ? $sent->assertSessionMissing('error') : $sent->assertSessionHas('error');
        }
    }

    public function test_an_honorific_or_a_bracket_beside_a_name_is_kept(): void
    {
        $text = $this->drafted();
        $edited = str_replace('العقد خالد التجريبي بصفة', 'العقد السيد/ خالد التجريبي (هوية رقم 1010) بصفة', $text);
        $this->assertNotSame($text, $edited);
        $this->savePart($this->lawyer, 'parties', ['blocks' => ['b3' => $edited]])->assertOk();
        $this->draftAndSend()->assertSessionMissing('error');
    }

    public function test_hidden_direction_marks_in_the_details_do_not_block_the_draft(): void
    {
        $text = $this->drafted(['entity_name' => "\u{202B}جهة\u{202C} تجريبية"]);
        $this->assertStringContainsString('جهة تجريبية', $text);
        $this->savePart($this->lawyer, 'parties', ['blocks' => ['b3' => $text]])->assertOk();
        $this->draftAndSend()->assertSessionMissing('error');
    }

    public function test_punctuation_and_text_after_a_value_do_not_block_the_draft(): void
    {
        $text = $this->drafted();
        $edited = str_replace(['خالد التجريبي بصفة', '. ويمثلها'], ['خالد التجريبي، هوية رقم 1010، بصفة', '، ويمثلها'], $text);
        $this->assertNotSame($text, $edited);
        $this->savePart($this->lawyer, 'parties', ['blocks' => ['b3' => $edited]])->assertOk();
        $this->draftAndSend()->assertSessionMissing('error');
    }

    public function test_the_refresh_leaves_other_numbers_alone(): void
    {
        $text = $this->drafted(['license' => '30']);
        $this->savePart($this->lawyer, 'parties', ['blocks' => ['b3' => $text.' تأسست عام 1430 ولها 30 فرعًا، ويتابع العقد خالد التجريبي.']])->assertOk();
        $this->correct(['license' => '775', 'signatory_name' => 'نورة الجديدة']);
        $this->refresh();
        $this->assertStringContainsString('رقم 775', $this->unit('parties.b3'));
        $this->assertStringEndsWith('عام 1430 ولها 30 فرعًا، ويتابع العقد نورة الجديدة.', $this->unit('parties.b3'));
    }

    public function test_the_notice_names_the_text_that_was_restored(): void
    {
        $text = $this->drafted();
        $this->savePart($this->lawyer, 'parties', ['blocks' => ['b3' => str_replace('بصفة رئيس', 'بصفة نائب رئيس', $text)]])->assertOk();
        $this->refresh()->assertSessionHas('notice', __('contracts.server.notice.party_restored', ['parts' => 'طرفا العقد']));
        $this->assertSame($text, $this->unit('parties.b3'));
    }

    public function test_an_english_contract_asks_for_the_new_name_in_english(): void
    {
        $values = ['caddr' => '1 Sample Street', 'csign' => 'Khalid Sample', 'ctitle' => 'Board chairman', 'crep' => 'Salma Sample'];
        $this->reach('drafting');
        $this->draft($this->lawyer, 'en', $values);
        $this->complete('None');
        $this->correct(['signatory_name' => 'نورة الجديدة']);
        $this->draftAndSend()->assertSessionHas('error', __('contracts.server.refused.party_changed'));
        $this->on($this->lawyer)->get($this->to('draft'))
            ->assertViewHas('party', fn (array $party): bool => array_column($party['changes'], 'new', 'key') === ['csign' => null]);
        $this->refresh(['csign' => 'Noura Sample']);
        $this->signedBy('Noura Sample', 'Board chairman', 'Sample organisation');
    }

    public function test_a_value_the_drafter_wrote_is_checked_and_can_be_corrected(): void
    {
        $values = ['caddr' => '1 Sample Street', 'csign' => 'Khalid Sampel', 'ctitle' => 'Board chairman', 'crep' => 'Salma Sample'];
        $this->reach('drafting');
        $this->draft($this->lawyer, 'en', ['csign' => 'خالد'] + $values)->assertSessionHasErrors(['values.csign' => __('contracts.server.invalid.foreign')]);
        $this->draft($this->lawyer, 'en', ['csign' => "Khalid \u{1F600}"] + $values)->assertSessionHasErrors(['values.csign' => __('contracts.server.invalid.characters')]);
        $this->draft($this->lawyer, 'en', $values);
        $this->complete('None');
        $this->savePart($this->lawyer, 'parties', ['blocks' => ['b3' => str_replace('Sampel', 'Sample', $this->unit('parties.b3'))]])->assertOk();
        $this->on($this->lawyer)->get($this->to('draft'))
            ->assertViewHas('party', fn (array $party): bool => $party['changes'] === [] && array_column($party['written'], 'value', 'key')['csign'] === 'Khalid Sampel');
        $this->on($this->lawyer)->post($this->to('draft.party'), ['step' => 'drafting', 'values' => ['csign' => 'خالد']])->assertSessionHasErrors('values.csign');
        $this->refresh(['csign' => 'Khalid Sample']);
        $this->signedBy('Khalid Sample', 'Board chairman', 'Sample organisation');
    }

    public function test_only_the_drafter_refreshes_the_draft(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);

        foreach ([$this->pm, $this->ceo, $this->owner] as $user) {
            $this->on($user)->post($this->to('draft.party'), ['step' => 'drafting'])->assertForbidden();
        }

        $this->on($this->client('stranger@example.sa'))->post($this->to('draft.party'), ['step' => 'drafting'])->assertNotFound();
        $this->assertNotContains('contract_party_refreshed', $this->logged());
    }

    /**
     * مسودة مكتملة، ونص طرفي العقد فيها.
     *
     * @param  array<string, mixed>  $details
     */
    private function drafted(array $details = []): string
    {
        $this->reach('drafting');

        if ($details !== []) {
            $this->correct($details);
        }

        $this->draft($this->lawyer);
        $this->complete();

        return $this->unit('parties.b3');
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function correct(array $changes): void
    {
        $this->on($this->owner)->post($this->to('details.change'), ['note' => 'تغيّر المفوّض'])->assertSessionHas('notice');
        $this->on($this->pm)->post($this->to('details.return'), ['step' => $this->contract()->step, 'note' => 'تم فتح البيانات'])->assertSessionHas('notice');
        $this->on($this->owner)->post($this->to('details'), $this->details($changes))->assertSessionHasNoErrors();
        $this->on($this->pm)->post($this->to('request'), ['step' => 'request'])->assertSessionMissing('error');
        $this->assertSame('drafting', $this->contract()->step);
    }

    /**
     * @param  array<string, string>  $values
     */
    private function refresh(array $values = []): TestResponse
    {
        return $this->on($this->lawyer)->post($this->to('draft.party'), ['step' => 'drafting', 'values' => $values])->assertSessionHas('notice');
    }

    private function signedBy(string $name, string $title, string $entity): void
    {
        $this->draftAndSend()->assertSessionMissing('error');
        $this->reach('client_sign');
        $signer = $this->contract()->signatory;
        $signer->forceFill(['status' => 'active', 'activated_at' => now()])->save();
        $this->on($signer)->get($this->to('sign'))->assertViewHas('signer', ['name' => $name, 'title' => $title, 'entity' => $entity]);
        $this->sign($signer);
        $contract = $this->contract();
        $signature = $contract->signatureOf('client');
        $this->assertSame([$name, $title, $entity], [$signature->name, $signature->title, $signature->entity]);
        $this->assertStringContainsString($name, Document::unit($contract->shared()->document, 'parties.b3'));
    }
}
