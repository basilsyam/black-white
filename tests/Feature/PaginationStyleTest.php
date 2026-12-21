<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class PaginationStyleTest extends TestCase
{
    public function test_default_pagination_is_localized_and_keeps_query_parameters(): void
    {
        foreach (['ar' => 'عرض', 'en' => 'Showing', 'he' => 'מציג'] as $locale => $word) {
            app()->setLocale($locale);
            $paginator = new LengthAwarePaginator(range(1, 12), 30, 12, 2, [
                'path' => '/catalog/products',
                'query' => ['lang' => $locale, 'sort' => 'price'],
            ]);
            $html = $paginator->links()->render();

            $this->assertStringContainsString('class="site-pagination"', $html);
            $this->assertStringContainsString($word, $html);
            $this->assertStringContainsString('aria-current="page">2', $html);
            $this->assertStringContainsString('lang='.$locale.'&amp;sort=price&amp;page=3', $html);
        }
    }
}
