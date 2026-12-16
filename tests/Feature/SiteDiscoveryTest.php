<?php

namespace Tests\Feature;

use App\Services\SiteDiscovery;
use SimpleXMLElement;
use Tests\TestCase;

class SiteDiscoveryTest extends TestCase
{
    public function test_homepage_negotiates_markdown_and_advertises_the_alternates(): void
    {
        foreach (['*/*', 'text/markdown;q=0, */*', 'text/html, text/markdown;q=0.4'] as $accept) {
            $this->get('/', ['Accept' => $accept])
                ->assertOk()->assertHeader('Vary', 'Accept')
                ->assertSee('Make Your CV');
        }

        $markdown = $this->get('/index.md')->assertOk()->assertHeaderMissing('Set-Cookie')->getContent();
        foreach (['text/markdown', 'text/html;q=0.5, text/markdown; charset=UTF-8'] as $accept) {
            $response = $this->get('/', ['Accept' => $accept])
                ->assertOk()->assertHeader('Vary', 'Accept')
                ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
                ->assertHeader('Link', '<http://localhost/llms.txt>; rel="alternate"; type="text/plain", <http://localhost/index.md>; rel="alternate"; type="text/markdown"');
            $this->assertSame($markdown, $response->getContent());
        }

        $this->get('/llms.txt')->assertOk()->assertSee('http://localhost/index.md')->assertHeaderMissing('Set-Cookie');
    }

    public function test_sitemap_indexes_public_pages_with_individual_dates(): void
    {
        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $sitemap = new SimpleXMLElement($response->getContent());
        $this->assertSame('http://www.sitemaps.org/schemas/sitemap/0.9', $sitemap->getNamespaces()['']);
        $this->assertCount(9, $sitemap->url);

        foreach ($sitemap->url as $entry) {
            $this->assertStringStartsWith('http://localhost/', (string) $entry->loc);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) $entry->lastmod);
        }

        $this->assertNotSame((string) $sitemap->url[0]->lastmod, (string) $sitemap->url[1]->lastmod);
    }

    public function test_organization_schema_uses_public_business_details_and_escapes_script_markup(): void
    {
        $html = $this->get('/')->assertOk()->assertSee('agent-guide.js')->getContent();
        $organization = $this->organizationFrom($html);
        $this->assertSame('Organization', $organization['@type']);
        $this->assertSame('info@atscvdetector.com', $organization['email']);
        $this->assertSame(array_values(config('site-discovery.profiles')), $organization['sameAs']);
        $this->assertArrayNotHasKey('address', $organization);
        $this->assertArrayNotHasKey('telephone', $organization);

        config(['site-discovery.telephone' => '+263 123 456789', 'site-discovery.address.streetAddress' => '1 Test Street </script>']);

        $html = $this->get('/')->assertOk()->getContent();
        $organization = $this->organizationFrom($html);
        $this->assertSame('+263 123 456789', $organization['telephone']);
        $this->assertSame(['@type' => 'PostalAddress', 'streetAddress' => '1 Test Street </script>'], $organization['address']);
        $this->assertStringNotContainsString('1 Test Street </script>', $html);
        $this->get('/contact')->assertOk()->assertSee('+263 123 456789');
    }

    public function test_public_mcp_card_and_tool_match_and_mcp_checks_origin(): void
    {
        $card = $this->get('/.well-known/mcp/server-card.json')->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*')->assertHeaderMissing('Set-Cookie')
            ->assertJsonPath('transport.endpoint', 'http://localhost/mcp')->json();

        $this->postJson('/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize',
            'params' => ['protocolVersion' => $card['protocolVersion'], 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1']],
        ])->assertOk()->assertHeaderMissing('Set-Cookie')->assertJsonPath('result.serverInfo.name', $card['serverInfo']['name']);

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertAccepted();
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'])
            ->assertOk()->assertJsonPath('result.tools', $card['tools']);

        $call = ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => SiteDiscovery::TOOL_NAME]];
        $this->postJson('/mcp', $call, ['Origin' => 'http://localhost'])->assertOk()
            ->assertJsonPath('result.content.0.text', app(SiteDiscovery::class)->markdown());
        $this->postJson('/mcp', $call, ['Origin' => 'https://other.example'])->assertForbidden();
        $this->postJson('/mcp', $call, ['MCP-Protocol-Version' => '9999-01-01'])->assertBadRequest();
        $call['params']['arguments'] = ['private_data' => true];
        $this->postJson('/mcp', $call)->assertOk()->assertJsonPath('error.code', -32602);
        $this->get('/mcp')->assertMethodNotAllowed()->assertHeader('Allow', 'POST');
    }

    private function organizationFrom(string $html): array
    {
        $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $matches));

        return json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
    }
}
