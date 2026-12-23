<?php

namespace Tests\Feature;

use Tests\TestCase;

class F19ResilienceTest extends TestCase
{
    public function test_branded_error_views_render_safely_without_debug_or_secret_leaks(): void
    {
        app()->setLocale('ar');

        $v403 = view('errors.403')->render();
        $this->assertStringContainsString('403', $v403);
        $this->assertStringContainsString(__('f19.errors.forbidden_title'), $v403);

        $v419 = view('errors.419')->render();
        $this->assertStringContainsString('419', $v419);
        $this->assertStringContainsString(__('f19.errors.session_title'), $v419);

        $v429 = view('errors.429')->render();
        $this->assertStringContainsString('429', $v429);
        $this->assertStringContainsString(__('f19.errors.throttle_title'), $v429);

        // Standalone DB-independent 500 & 503 views
        $v500 = view('errors.500')->render();
        $this->assertStringContainsString('500', $v500);
        $this->assertStringContainsString(__('f19.errors.server_title'), $v500);
        $this->assertStringContainsString('noindex, nofollow', $v500);
        $this->assertStringNotContainsString('SQLSTATE', $v500);

        $v503 = view('errors.503')->render();
        $this->assertStringContainsString(__('f19.errors.maintenance_title'), $v503);
        $this->assertStringContainsString('noindex, nofollow', $v503);
        $this->assertStringContainsString('wa.me/', $v503);
    }

    public function test_hero_video_uses_continuous_muted_autoplay_loop_without_overlay_controls(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString('autoplay muted loop playsinline', $html);
        $this->assertStringNotContainsString('data-f01-video-toggle', $html);
        $this->assertStringNotContainsString('f01-video-control', $html);
        $this->assertStringContainsString('data-reduce-motion-toggle', $html);
    }

    public function test_reusable_empty_state_and_skeleton_components_render(): void
    {
        $empty = view('components.empty-state', [
            'title' => 'Empty Test',
            'body' => 'Nothing here yet.',
            'ctaLabel' => 'Browse',
            'ctaUrl' => '/catalog',
            'slot' => '',
        ])->render();
        $this->assertStringContainsString('Empty Test', $empty);
        $this->assertStringContainsString('/catalog', $empty);

        $skeleton = view('components.skeleton-grid', ['count' => 4])->render();
        $this->assertSame(4, substr_count($skeleton, 'f19-skeleton-card'));
    }
}
