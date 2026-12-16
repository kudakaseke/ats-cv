<?php

namespace App\Http\Controllers;

use App\Services\SiteDiscovery;
use Illuminate\Http\Request;
use JsonException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

class SiteMcpController extends Controller
{
    private const PROTOCOL_VERSIONS = ['2025-11-25', '2025-06-18'];

    public function card(SiteDiscovery $site): Response
    {
        return response()->json([
            '$schema' => $site->url('home').'mcp-server-card.schema.json',
            'version' => '1.0',
            'protocolVersion' => self::PROTOCOL_VERSIONS[0],
            'serverInfo' => $this->serverInfo(),
            'description' => 'Read-only public information about ATS CV Detector.',
            'documentationUrl' => $site->url('site.markdown'),
            'transport' => ['type' => 'streamable-http', 'endpoint' => $site->url('site.mcp')],
            'capabilities' => ['tools' => new stdClass],
            'authentication' => ['required' => false, 'schemes' => []],
            'tools' => [$this->tool()],
        ], 200, [
            'Cache-Control' => 'public, max-age=300',
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function handle(Request $request, SiteDiscovery $site): Response
    {
        $origin = $request->header('Origin');
        if ($origin !== null && $origin !== rtrim($site->url('home'), '/')) {
            return $this->error(null, -32000, 'Origin is forbidden', 403);
        }

        $version = $request->header('MCP-Protocol-Version');
        if ($version !== null && ! in_array($version, self::PROTOCOL_VERSIONS, true)) {
            return $this->error(null, -32600, 'Unsupported MCP protocol version', 400);
        }

        if (strtolower(trim(explode(';', (string) $request->header('Content-Type'), 2)[0])) !== 'application/json') {
            return $this->error(null, -32600, 'Use application/json', 415);
        }

        $body = $request->getContent();
        if (strlen($body) > 16_384) {
            return $this->error(null, -32600, 'Request is too large', 413);
        }

        try {
            $message = json_decode($body, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->error(null, -32700, 'Parse error', 400);
        }

        if (! $message instanceof stdClass || ($message->jsonrpc ?? null) !== '2.0' || ! is_string($message->method ?? null)) {
            return $this->error(null, -32600, 'Invalid request', 400);
        }

        if (! property_exists($message, 'id')) {
            return response('', 202, ['Cache-Control' => 'no-store']);
        }

        $id = $message->id;
        if (! is_string($id) && ! is_int($id)) {
            return $this->error(null, -32600, 'Invalid request ID', 400);
        }

        $params = $message->params ?? new stdClass;
        if (! $params instanceof stdClass) {
            return $this->error($id, -32602, 'Invalid params');
        }

        return match ($message->method) {
            'initialize' => $this->initialize($id, $params),
            'ping' => $this->result($id, new stdClass),
            'tools/list' => $this->result($id, ['tools' => [$this->tool()]]),
            'tools/call' => $this->callTool($id, $params, $site),
            default => $this->error($id, -32601, 'Method not found'),
        };
    }

    private function initialize(int|string $id, stdClass $params): Response
    {
        if (! is_string($params->protocolVersion ?? null)
            || ! ($params->capabilities ?? null) instanceof stdClass
            || ! is_string($params->clientInfo->name ?? null)
            || ! is_string($params->clientInfo->version ?? null)) {
            return $this->error($id, -32602, 'Invalid initialization parameters');
        }

        return $this->result($id, [
            'protocolVersion' => in_array($params->protocolVersion, self::PROTOCOL_VERSIONS, true)
                ? $params->protocolVersion : self::PROTOCOL_VERSIONS[0],
            'capabilities' => ['tools' => new stdClass],
            'serverInfo' => $this->serverInfo(),
        ]);
    }

    private function callTool(int|string $id, stdClass $params, SiteDiscovery $site): Response
    {
        $arguments = $params->arguments ?? new stdClass;
        if (($params->name ?? null) !== SiteDiscovery::TOOL_NAME || ! $arguments instanceof stdClass || (array) $arguments !== []) {
            return $this->error($id, -32602, 'Expected the public guide tool with no arguments');
        }

        return $this->result($id, ['content' => [['type' => 'text', 'text' => $site->markdown()]]]);
    }

    private function serverInfo(): array
    {
        return ['name' => 'atscvdetector', 'title' => 'ATS CV Detector', 'version' => '1.0.0'];
    }

    private function tool(): array
    {
        return [
            'name' => SiteDiscovery::TOOL_NAME,
            'description' => SiteDiscovery::TOOL_DESCRIPTION,
            'inputSchema' => ['type' => 'object', 'properties' => new stdClass, 'additionalProperties' => false],
            'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
        ];
    }

    private function result(int|string $id, array|stdClass $result): Response
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], 200, ['Cache-Control' => 'no-store']);
    }

    private function error(int|string|null $id, int $code, string $message, int $status = 200): Response
    {
        return response()->json([
            'jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message],
        ], $status, ['Cache-Control' => 'no-store']);
    }
}
