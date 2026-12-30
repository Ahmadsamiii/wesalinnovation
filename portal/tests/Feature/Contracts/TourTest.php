<?php

namespace Tests\Feature\Contracts;

use App\Support\Tour;

/** الجولة التعريفية: مرة لكل حساب، وتُعاد من قائمة الحساب. */
class TourTest extends ContractTestCase
{
    public function test_each_tour_starts_once_for_each_account(): void
    {
        $page = route('projects.show', $this->project);
        $this->on($this->owner)->get($page)->assertSee('data-tour-name="owner"', false)->assertSee(' data-start', false);
        $this->postJson(route('tour'), ['name' => 'owner'])->assertNoContent();
        $this->postJson(route('tour'), ['name' => 'owner'])->assertNoContent();
        $this->assertSame(['owner'], $this->owner->fresh()->tours);
        $this->on($this->owner->fresh())->get($page)->assertSee('data-tour-name="owner"', false)->assertDontSee(' data-start', false);

        $this->on($this->pm)->get(route('home'))->assertSee('data-tour-name="home"', false)->assertSee(' data-start', false);
        $this->get($page)->assertSee('data-tour-name="manager"', false)->assertSee(' data-start', false);
    }

    public function test_the_account_menu_repeats_it_from_any_page(): void
    {
        $page = route('projects.show', [$this->project, 'tour' => 1]);
        $this->owner->forceFill(['tours' => ['owner']])->save();
        $this->on($this->owner)->get(route('projects.roadmap', $this->project))->assertSee('href="'.$page.'" data-tour-replay', false);
        $this->get($page)->assertSee(' data-start', false);
        $this->on($this->pm)->get(route('notices.index'))->assertSee('href="'.route('home', ['tour' => 1]).'" data-tour-replay', false);
    }

    public function test_it_accepts_known_names_only(): void
    {
        $this->on($this->pm)->postJson(route('tour'), ['name' => 'other'])->assertUnprocessable();
        $this->postJson(route('tour'), ['name' => ['home']])->assertUnprocessable();
        $this->assertNull($this->pm->fresh()->tours);
    }

    public function test_both_languages_have_the_same_steps(): void
    {
        foreach (Tour::NAMES as $name) {
            app()->setLocale('ar');
            $arabic = array_column(Tour::steps($name), 'target');
            app()->setLocale('en');
            $this->assertSame($arabic, array_column(Tour::steps($name), 'target'));
        }
    }
}
