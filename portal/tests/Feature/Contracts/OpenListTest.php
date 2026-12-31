<?php

namespace Tests\Feature\Contracts;

use App\Support\Contracts\Blanks;
use App\Support\Contracts\Document;
use App\Support\Contracts\Templates;

class OpenListTest extends ContractTestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function annex(): array
    {
        return Document::part($this->contract()->current()->document, 'x1')['blocks'];
    }

    private function openKeys(): array
    {
        return array_column(array_filter($this->annex(), fn (array $block): bool => $block['open'] ?? false), 'key');
    }

    public function test_the_out_of_scope_list_starts_with_five_blank_clauses_and_shows_remove_and_add(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);

        $this->assertCount(5, $this->openKeys());
        $page = $this->on($this->lawyer)->get($this->to('draft', ['part' => 'x1']))->assertOk();
        $page->assertSee('data-add-clause', false)->assertSee(__('contracts.ui.draft.add_text_list', ['list' => 'خارج نطاق العمل']));
        $this->assertGreaterThanOrEqual(5, substr_count($page->getContent(), 'name="remove[]"'));
        $page->assertDontSee('data-drop-article', false);
        $this->on($this->lawyer)->get($this->to('draft', ['part' => 'a3']))->assertOk()->assertSee('data-drop-article', false);
    }

    public function test_a_clause_is_removed_and_a_new_one_enters_after_the_last_of_the_list(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $needs = array_column(array_filter($this->annex(), fn (array $block): bool => ! ($block['open'] ?? false) && $block['type'] === 'clause'), 'text');

        $this->savePart($this->lawyer, 'x1', ['remove' => array_slice($this->openKeys(), 1, 2), 'add' => 'تطبيق جوال منفصل'])->assertOk();

        $blocks = $this->annex();
        $open = array_values(array_filter($blocks, fn (array $block): bool => $block['open'] ?? false));
        $this->assertCount(4, $open);
        $this->assertSame(['1', '2', '3', '4'], array_column($open, 'number'));
        $this->assertSame('تطبيق جوال منفصل', end($open)['text']);
        $this->assertSame(['clause', 'heading'], [end($open)['type'], $blocks[array_search(end($open)['key'], array_column($blocks, 'key'), true) + 1]['type'] ?? 'heading']);
        $this->assertSame($needs, array_column(array_filter($blocks, fn (array $block): bool => ! ($block['open'] ?? false) && $block['type'] === 'clause'), 'text'));
    }

    public function test_headings_and_tables_stay_while_one_open_clause_must_stay(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $count = count($this->annex());
        $fixed = array_column(array_filter($this->annex(), fn (array $block): bool => $block['type'] !== 'clause'), 'key');

        $this->savePart($this->lawyer, 'x1', ['remove' => $fixed])->assertOk();
        $this->assertCount($count, $this->annex());

        $all = $this->openKeys();
        $this->savePart($this->lawyer, 'x1', ['remove' => $all])->assertUnprocessable()->assertJson(['message' => __('contracts.server.refused.empty_list')]);
        $this->assertCount($count, $this->annex());

        $this->savePart($this->lawyer, 'x1', ['remove' => $all, 'add' => 'بند وحيد'])->assertOk();
        $this->assertCount(1, $this->openKeys());
    }

    public function test_any_clause_of_an_annex_can_be_removed(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $needs = array_values(array_filter($this->annex(), fn (array $block): bool => $block['type'] === 'clause' && ! ($block['open'] ?? false)));
        $this->assertNotEmpty($needs);

        $this->savePart($this->lawyer, 'x1', ['remove' => [$needs[0]['key']]])->assertOk();

        $this->assertNotContains($needs[0]['key'], array_column($this->annex(), 'key'));
        $this->assertCount(5, $this->openKeys());
    }

    public function test_a_whole_article_is_deleted_and_the_following_ones_are_renumbered(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $before = $this->contract()->current()->document['parts'];
        $numbered = fn (array $parts): array => array_values(array_filter($parts, fn (array $part): bool => $part['kind'] === 'article' && $part['number'] !== null));

        $this->on($this->lawyer)->post($this->to('draft.save'), ['part' => 'a3', 'loaded' => $this->loaded('a3'), 'drop' => '1', 'step' => 'drafting'])->assertRedirect($this->to('draft'));

        $after = $this->contract()->current()->document['parts'];
        $this->assertCount(count($before) - 1, $after);
        $this->assertNull(Document::part($this->contract()->current()->document, 'a3'));
        $this->assertSame(range(1, count($numbered($after))), array_column($numbered($after), 'number'));
        $a4 = Document::part($this->contract()->current()->document, 'a4');
        $this->assertSame(3, $a4['number']);
        $this->assertSame('3.1', $a4['blocks'][0]['number']);
        $this->assertSame(['a'.'1', 'a2'], array_slice(array_column($numbered($after), 'key'), 0, 2));
    }

    public function test_only_numbered_articles_are_deleted_and_the_last_one_stays(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $count = count($this->contract()->current()->document['parts']);

        foreach (['parties', 'a0', 'x1'] as $part) {
            $this->savePart($this->lawyer, $part, ['drop' => '1'])->assertOk();
        }
        $this->assertCount($count, $this->contract()->current()->document['parts']);

        $keys = array_column(array_filter($this->contract()->current()->document['parts'], fn (array $part): bool => $part['kind'] === 'article' && $part['number'] !== null), 'key');
        foreach (array_slice($keys, 0, -1) as $key) {
            $this->savePart($this->lawyer, $key, ['drop' => '1'])->assertOk();
        }
        $this->savePart($this->lawyer, end($keys), ['drop' => '1'])->assertUnprocessable()->assertJson(['message' => __('contracts.server.refused.last_article')]);
        $this->assertNotNull(Document::part($this->contract()->current()->document, end($keys)));
    }

    public function test_unused_blank_boxes_are_removed_so_the_contract_can_go_on(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $keys = $this->openKeys();
        $this->savePart($this->lawyer, 'x1', ['blocks' => [$keys[0] => 'أي ميزة لم تُذكر في العقد.'], 'remove' => array_slice($keys, 1)])->assertOk();

        $this->assertCount(1, $this->openKeys());
        $open = array_filter($this->annex(), fn (array $block): bool => $block['open'] ?? false);
        $this->assertSame([false], array_values(array_unique(array_map(fn (array $block): bool => Blanks::isWhole($block['text']), $open))));
    }

    public function test_an_article_with_open_notes_is_kept_until_they_are_handled(): void
    {
        $this->reach('pm_review');
        $this->note($this->pm)->assertCreated();
        $this->sendNotes($this->pm);

        $this->savePart($this->lawyer, 'a1', ['drop' => '1'])->assertUnprocessable()->assertJson(['message' => __('contracts.server.refused.part_notes')]);
        $this->assertNotNull(Document::part($this->contract()->current()->document, 'a1'));
        $this->savePart($this->lawyer, 'a3', ['drop' => '1'])->assertOk();
    }

    public function test_a_clause_added_while_every_blank_is_removed_stays_in_its_list(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $blocks = $this->annex();
        $first = array_search($this->openKeys()[0], array_column($blocks, 'key'), true);
        $before = $blocks[$first - 1]['key'];

        $this->savePart($this->lawyer, 'x1', ['remove' => $this->openKeys(), 'add' => 'بند وحيد'])->assertOk();

        $after = $this->annex();
        $at = array_search($this->openKeys()[0], array_column($after, 'key'), true);
        $this->assertSame($before, $after[$at - 1]['key']);
        $this->assertSame('heading', $after[$at + 1]['type']);
    }

    public function test_the_template_editor_still_saves_an_annex(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $document = Templates::find('platform-ar')['document'];
        $part = Document::part($document, 'x1');

        $this->on($this->lawyer)->post(route('contracts.templates.update', 'platform-ar'), ['part' => 'x1', 'loaded' => Document::fingerprint($part), 'name' => 'منصة'])->assertSessionHas('notice');
    }

    public function test_a_refused_send_after_deleting_an_article_returns_to_the_draft_index(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);

        $this->on($this->lawyer)->post($this->to('draft.send'), ['part' => 'a6', 'loaded' => $this->loaded('a6'), 'drop' => '1', 'step' => 'drafting'])
            ->assertRedirect($this->to('draft'));
        $this->assertNull(Document::part($this->contract()->current()->document, 'a6'));
    }

    public function test_a_refused_send_that_follows_a_js_delete_returns_to_the_draft_index(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);
        $this->savePart($this->lawyer, 'a6', ['drop' => '1'])->assertOk();

        $this->on($this->lawyer)->post($this->to('draft.send'), ['dropped' => '1', 'step' => 'drafting'])->assertRedirect($this->to('draft'));
    }
}
