<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class WebAppGatewayTest extends TestCase
{
    public function test_an_authenticated_gateway_request_uses_the_public_origin(): void
    {
        config([
            'app.url' => 'https://ats.example.test',
            'security.hosts' => ['ats.example.test'],
            'security.web_gateway_token' => str_repeat('a', 64),
        ]);

        Route::get('/gateway-test', fn (Request $request) => response()->json([
            'url' => $request->url(),
            'ip' => $request->ip(),
            'secure' => $request->isSecure(),
            'gateway_header_present' => $request->headers->has('X-ATSCV-Gateway-Token'),
        ]));

        $this->get('https://origin.example.test/gateway-test', [
            'X-ATSCV-Gateway-Token' => str_repeat('a', 64),
            'X-ATSCV-Client-IP' => '203.0.113.8',
        ])->assertOk()->assertExactJson([
            'url' => 'https://ats.example.test/gateway-test',
            'ip' => '203.0.113.8',
            'secure' => true,
            'gateway_header_present' => false,
        ]);

        $this->get('https://origin.example.test/gateway-test')->assertNotFound();
    }
}
