<?php

namespace Tests\Feature;

use Tests\TestCase;

class LocaleTest extends TestCase
{
    public function test_locale_selection_persists_and_sets_direction(): void
    {
        foreach (['ar' => 'rtl', 'he' => 'rtl', 'en' => 'ltr'] as $locale => $direction) {
            $this->post(route('locale.update'), ['locale' => $locale])->assertRedirect(route('home'));
            $this->get(route('home'))->assertOk()->assertSee('lang="'.$locale.'" dir="'.$direction.'"', false);
        }
    }

    public function test_invalid_locale_is_rejected_without_changing_session(): void
    {
        $this->withSession(['locale' => 'ar'])->post(route('locale.update'), ['locale' => 'fr'])
            ->assertSessionHasErrors('locale')->assertSessionHas('locale', 'ar');
    }
}
