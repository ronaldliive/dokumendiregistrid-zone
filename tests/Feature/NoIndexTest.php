<?php

namespace Tests\Feature;

use App\Http\Middleware\NoIndex;
use Tests\TestCase;

final class NoIndexTest extends TestCase
{
    public function test_live_routes_and_errors_send_noindex(): void
    {
        $this->get('/up')->assertOk()->assertHeader('X-Robots-Tag', NoIndex::HEADER);
        $this->get('/not-a-route')->assertNotFound()->assertHeader('X-Robots-Tag', NoIndex::HEADER);
    }

    public function test_sitemap_routes_do_not_exist(): void
    {
        foreach (['/sitemap.xml', '/sitemap-pages.xml', '/sitemaps/rmk/2026.xml'] as $url) {
            $this->get($url)->assertNotFound()->assertHeader('X-Robots-Tag', NoIndex::HEADER);
        }
        $this->assertDoesNotMatchRegularExpression('/^\s*Sitemap:/mi', file_get_contents(public_path('robots.txt')));
    }
}
