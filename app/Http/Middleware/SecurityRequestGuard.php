<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityRequestGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        $gatewayToken = config('security.web_gateway_token');
        if (filled($gatewayToken)) {
            $providedToken = (string) $request->headers->get('X-ATSCV-Gateway-Token');
            if (! is_string($gatewayToken) || strlen($gatewayToken) < 32 || ! hash_equals($gatewayToken, $providedToken)) {
                return response('Not Found.', 404, ['Cache-Control' => 'no-store']);
            }

            $publicUrl = parse_url((string) config('app.url'));
            if (empty($publicUrl['host']) || ! in_array($publicUrl['scheme'] ?? null, ['http', 'https'], true)) {
                return response('Site configuration is unavailable.', 503, ['Cache-Control' => 'no-store']);
            }

            $clientIp = $request->headers->get('X-ATSCV-Client-IP');
            if (! filter_var($clientIp, FILTER_VALIDATE_IP)) {
                return response('Invalid gateway request.', 400, ['Cache-Control' => 'no-store']);
            }

            // Use the configured public URL and the authenticated gateway's client address.
            // Hostinger still receives the origin host so it can select the PHP website.
            $port = $publicUrl['port'] ?? ($publicUrl['scheme'] === 'https' ? 443 : 80);
            $host = $publicUrl['host'].(isset($publicUrl['port']) ? ':'.$port : '');
            foreach (['Forwarded', 'X-Forwarded-For', 'X-Forwarded-Host', 'X-Forwarded-Port', 'X-Forwarded-Proto', 'X-ATSCV-Gateway-Token', 'X-ATSCV-Client-IP'] as $header) {
                $request->headers->remove($header);
                $request->server->remove('HTTP_'.strtoupper(str_replace('-', '_', $header)));
            }
            $request->headers->set('Host', $host);
            $request->server->set('HTTP_HOST', $host);
            $request->server->set('SERVER_NAME', $publicUrl['host']);
            $request->server->set('SERVER_PORT', $port);
            $request->server->set('HTTPS', $publicUrl['scheme'] === 'https' ? 'on' : 'off');
            $request->server->set('REMOTE_ADDR', $clientIp);
        }

        // Validate before routing, redirects, password-reset URLs or provider callbacks.
        if (! in_array(strtolower($request->getHost()), array_map('strtolower', config('security.hosts', [])), true)) {
            return response('Unrecognised host.', 400);
        }

        if (in_array($request->method(), ['TRACE', 'CONNECT'], true)) {
            return response('Method not allowed.', 405, ['Allow' => 'GET, HEAD, POST, PUT, PATCH, DELETE, OPTIONS']);
        }

        return $next($request);
    }
}
