<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function confirmOrderPatch(string $url, array $data): TestResponse
    {
        $preview = $this->patchJson($url, $data)->assertConflict()->assertJsonStructure([
            'before' => ['final_total_agorot'], 'after' => ['final_total_agorot'], 'confirmation_token',
        ]);
        preg_match('~/orders/(\d+)/~', $url, $match);
        $this->assertDatabaseHas('orders', [
            'id' => $match[1],
            'version' => $data['version'],
            'final_total_agorot' => $preview->json('before.final_total_agorot'),
        ]);

        return $this->patchJson($url, [...$data, 'confirmation_token' => $preview->json('confirmation_token')]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    }
}
