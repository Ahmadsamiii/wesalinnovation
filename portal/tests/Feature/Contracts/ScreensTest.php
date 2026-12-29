<?php

namespace Tests\Feature\Contracts;

use App\Models\ContractNote;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;

/** شاشات العقد: تُعرض لصاحب كل خطوة باللغتين، بلا نص برمجي داخل الصفحة ولا مفتاح ترجمة ظاهر. */
class ScreensTest extends ContractTestCase
{
    public function test_each_step_shows_its_screen_in_both_languages(): void
    {
        $screens = [
            'details' => [$this->owner, 'details-form'], 'request' => [$this->pm, 'request'], 'drafting' => [$this->lawyer, 'template'],
            'pm_review' => [$this->pm, 'review'], 'ceo_approval' => [$this->ceo, 'review'], 'client_review' => [$this->owner, 'review'],
            'ceo_sign' => [$this->ceo, 'sign'], 'done' => [$this->owner, 'status'],
        ];

        foreach ($screens as $step => [$user, $view]) {
            $this->reach($step);
            $page = ['template' => 'template', 'sign' => 'sign'][$view] ?? 'show';
            $this->shows($user, $this->to($page), $view);
        }
    }

    public function test_staff_pages_open_in_both_languages(): void
    {
        $this->reach('pm_review');

        foreach (['contracts.index', 'contracts.templates'] as $name) {
            $this->shows($this->lawyer, route($name), str_replace('contracts.', '', $name));
        }

        $this->shows($this->lawyer, route('contracts.templates.edit', ['platform-en', 'part' => 'x4']), 'template-edit');
        $this->shows($this->pm, $this->to('show', ['view' => 'status']), 'status');
        $this->shows($this->pm, $this->to('read'), 'read');
    }

    public function test_the_draft_page_lists_the_articles_and_marks_the_blank_ones(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer)->assertRedirect();
        $this->shows($this->lawyer, $this->to('draft', ['part' => 'a9']), 'draft')
            ->assertSee('name="blocks[b1]"', false)->assertSee('data-save=', false);
    }

    public function test_the_client_page_has_no_internal_note_or_version(): void
    {
        $this->reach('pm_review');
        $this->note($this->pm, ['body' => 'ملاحظة داخلية سرية'])->assertCreated();
        $this->sendNotes($this->pm)->assertSessionMissing('error');
        ContractNote::all()->each(fn (ContractNote $note) => $this->on($this->lawyer)->postJson($this->to('notes.resolve', [$note]), ['action' => 'done'])->assertOk());
        $this->reach('client_review');

        $this->on($this->owner)->get($this->to('show'))->assertOk()
            ->assertDontSee('ملاحظة داخلية سرية')->assertDontSee('view=status', false);
    }

    public function test_the_signature_field_starts_empty_and_needs_consent(): void
    {
        $this->reach('client_sign');
        $signer = $this->signer();
        $this->shows($signer, $this->to('sign'), 'sign')->assertSee('name="strokes" value=""', false)->assertSee('name="consent"', false);
    }

    public function test_texts_match_in_both_languages(): void
    {
        [$ar, $en] = [Arr::dot(__('contracts.ui', [], 'ar')), Arr::dot(__('contracts.ui', [], 'en'))];

        $this->assertSame(array_keys($ar), array_keys($en));
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', implode(' ', $en));
        $this->assertDoesNotMatchRegularExpression('/[—–]|[٠-٩]/u', implode(' ', [...$ar, ...$en]));
    }

    private function shows(User $user, string $url, string $view): TestResponse
    {
        foreach (['ar', 'en'] as $locale) {
            $user->forceFill(['locale' => $locale])->save();
            $page = $this->on($user)->withUnencryptedCookie('portal_locale', $locale)->get($url)->assertOk()->assertViewIs('contracts.'.$view)->assertSee('<html lang="'.$locale.'"', false);
            $this->assertSafeMarkup($page->getContent(), $view.' '.$locale);
        }

        return $page;
    }

    /** سياسة المحتوى تمنع النصوص البرمجية والأنماط داخل الصفحة، فلا تعمل لو كُتبت. */
    private function assertSafeMarkup(string $html, string $screen): void
    {
        $this->assertDoesNotMatchRegularExpression('/<[^>]+\s(?:on[a-z]+|style)=/i', $html, $screen);
        $this->assertDoesNotMatchRegularExpression('/<style|<script(?![^>]*(?:\ssrc=|application\/json))/i', $html, $screen);
        $this->assertDoesNotMatchRegularExpression('/contracts\.(?:ui|server)\.[a-z]/', $html, $screen);
    }
}
