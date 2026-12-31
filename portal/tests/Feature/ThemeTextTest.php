<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ThemeTextTest extends TestCase
{
    /** تلميح زر الوضع كان يعرض مفتاح النص نفسه. */
    #[TestWith(['ar'])]
    #[TestWith(['en'])]
    public function test_the_theme_button_names_what_it_does(string $locale): void
    {
        app()->setLocale($locale);

        $this->blade('<x-theme />')->assertSee(__('portal.side.dark'))->assertSee(__('portal.side.light'))->assertDontSee('portal.side');
    }
}
