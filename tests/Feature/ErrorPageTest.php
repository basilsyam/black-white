<?php

namespace Tests\Feature;

use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    public function test_not_found_page_explains_the_error_and_offers_recovery_actions(): void
    {
        app()->setLocale('en');

        $response = $this->get('/missing-page');

        $response->assertNotFound();
        $response->assertSee('This scent is not here');
        $response->assertSee('Back to home');
        $response->assertSee('Browse the catalog');
    }
}
