import { createServer, request as requestHttp } from 'node:http';
import { request as requestHttps } from 'node:https';
import { isIP } from 'node:net';

const hopByHop = [
    'connection', 'keep-alive', 'proxy-authenticate', 'proxy-authorization',
    'proxy-connection', 'te', 'trailer', 'transfer-encoding', 'upgrade',
];

function forwardableHeaders(headers) {
    const blocked = new Set(hopByHop);
    for (const name of String(headers.connection ?? '').split(',')) {
        blocked.add(name.trim().toLowerCase());
    }

    return Object.fromEntries(Object.entries(headers).filter(([name]) => !blocked.has(name)));
}

function parseOrigin(value, allowLocalHttp) {
    const url = new URL(value);
    const local = ['localhost', '127.0.0.1', '[::1]'].includes(url.hostname);
    if ((url.protocol !== 'https:' && !(allowLocalHttp && local && url.protocol === 'http:')) ||
        url.username || url.password || url.pathname !== '/' || url.search || url.hash) {
        throw new Error('Use an HTTPS origin with no path, credentials, query or fragment.');
    }
    return url;
}

function normalizeIp(address) {
    const value = String(address ?? '').trim().replace(/^::ffff:(?=\d+\.\d+\.\d+\.\d+$)/i, '');
    return isIP(value) ? value.toLowerCase() : null;
}

function clientIp(request, trustedProxies) {
    const peer = normalizeIp(request.socket.remoteAddress);
    if (trustedProxies.has(peer)) {
        const forwarded = String(request.headers['x-forwarded-for'] ?? '').split(',').reverse();
        for (const value of forwarded) {
            const address = normalizeIp(value);
            if (!address) break;
            if (!trustedProxies.has(address)) return address;
        }
    }
    return peer;
}

function reply(response, status, message) {
    response.writeHead(status, {
        'Cache-Control': 'no-store',
        'Content-Type': 'text/plain; charset=utf-8',
    });
    response.end(message);
}

export function createGateway({ publicUrl, laravelOrigin, token, trustedProxyIps = '', allowLocalHttp = false }) {
    const publicOrigin = parseOrigin(publicUrl, allowLocalHttp);
    const apexHost = publicOrigin.hostname.startsWith('www.') ? publicOrigin.host.slice(4) : null;
    const origin = laravelOrigin ? parseOrigin(laravelOrigin, allowLocalHttp) : null;
    if (origin && [publicOrigin.host, apexHost].includes(origin.host)) {
        throw new Error('The Laravel origin must differ from the Node.js Web App.');
    }
    if ((origin || token) && (!origin || !/^[a-f0-9]{64}$/i.test(token ?? ''))) {
        throw new Error('Configure LARAVEL_ORIGIN and a 64-character hexadecimal WEB_GATEWAY_TOKEN together.');
    }
    const trustedProxies = new Set(trustedProxyIps.split(',').map(normalizeIp).filter(Boolean));
    const upstreamRequest = origin?.protocol === 'https:' ? requestHttps : requestHttp;

    return createServer((request, response) => {
        const host = request.headers.host?.toLowerCase();
        if (host !== publicOrigin.host && host !== apexHost) {
            return reply(response, 400, 'Unrecognised host.');
        }
        if (request.method === 'TRACE' || !request.url?.startsWith('/') || request.url.startsWith('//')) {
            return reply(response, 400, 'Invalid request.');
        }
        if (host === apexHost) {
            response.writeHead(308, { Location: publicOrigin.origin + request.url, 'Cache-Control': 'no-store' });
            return response.end();
        }
        if (!origin) {
            return reply(response, 503, 'ATS CV Detector is being prepared for launch. Please check back soon.');
        }

        const address = clientIp(request, trustedProxies);
        if (!address) return reply(response, 503, 'Site temporarily unavailable.');

        const headers = forwardableHeaders(request.headers);
        for (const name of Object.keys(headers)) {
            if (name === 'forwarded' || name === 'x-real-ip' || name.startsWith('x-forwarded-') ||
                name.startsWith('x-atscv-')) {
                delete headers[name];
            }
        }
        headers.host = origin.host;
        headers['x-atscv-gateway-token'] = token;
        headers['x-atscv-client-ip'] = address;

        const upstream = upstreamRequest(origin, { method: request.method, path: request.url, headers }, incoming => {
            response.writeHead(incoming.statusCode, forwardableHeaders(incoming.headers));
            incoming.on('error', () => response.destroy());
            response.on('close', () => incoming.destroy());
            incoming.pipe(response);
        });
        upstream.setTimeout(120_000, () => upstream.destroy());
        upstream.on('error', () => {
            if (response.headersSent) response.destroy();
            else reply(response, 502, 'Site temporarily unavailable.');
        });
        request.on('error', () => upstream.destroy());
        response.on('close', () => upstream.destroy());
        request.pipe(upstream);
    });
}
