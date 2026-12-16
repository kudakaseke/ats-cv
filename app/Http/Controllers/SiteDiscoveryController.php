<?php

namespace App\Http\Controllers;

use App\Services\SiteDiscovery;
use Illuminate\Http\Response;

class SiteDiscoveryController extends Controller
{
    public function sitemap(SiteDiscovery $site): Response
    {
        return $this->publish($site->sitemap(), 'application/xml');
    }

    public function markdown(SiteDiscovery $site): Response
    {
        return $this->publish($site->markdown(), 'text/markdown');
    }

    public function llms(SiteDiscovery $site): Response
    {
        return $this->publish($site->llms(), 'text/plain');
    }

    private function publish(string $content, string $type): Response
    {
        return response($content, 200, [
            'Content-Type' => $type.'; charset=UTF-8',
            'Cache-Control' => 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
