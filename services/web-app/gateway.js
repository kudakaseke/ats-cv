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

export function createGateway({ publicUrl, laravelOrigin, laravelOrigins, token, trustedProxyIps = '', allowLocalHttp = false }) {
    const publicOrigin = parseOrigin(publicUrl, allowLocalHttp);
    const apexHost = publicOrigin.hostname.startsWith('www.') ? publicOrigin.host.slice(4) : null;
    if (laravelOrigin && laravelOrigins) {
        throw new Error('Configure either LARAVEL_ORIGIN or LARAVEL_ORIGINS.');
    }
    const configuredOrigins = laravelOrigins ? laravelOrigins.split(',') : [];
    if (laravelOrigin) configuredOrigins.push(laravelOrigin);
    const originUrls = configuredOrigins.map(value => parseOrigin(value.trim(), allowLocalHttp));
    if (originUrls.some(url => [publicOrigin.host, apexHost].includes(url.host))) {
        throw new Error('Each Laravel origin must differ from the Node.js Web App.');
    }
    if (new Set(originUrls.map(url => url.origin)).size !== originUrls.length) {
        throw new Error('Configure each Laravel origin only once.');
    }
    if ((originUrls.length || token) && (!originUrls.length || !/^[a-f0-9]{64}$/i.test(token ?? ''))) {
        throw new Error('Configure the Laravel origin(s) and a 64-character hexadecimal WEB_GATEWAY_TOKEN together.');
    }
    const origins = originUrls.map(url => ({ url, unavailableUntil: 0 }));
    const trustedProxies = new Set(trustedProxyIps.split(',').map(normalizeIp).filter(Boolean));
    let nextOrigin = 0;

    function selectOrigin(attempted) {
        for (let index = 0; index < origins.length; index++) {
            const origin = origins[nextOrigin];
            nextOrigin = (nextOrigin + 1) % origins.length;
            if (origin.unavailableUntil <= Date.now() && !attempted.has(origin)) return origin;
        }
        return null;
    }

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
        if (!origins.length) {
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
        // The gateway has already handled the client's 100-continue handshake.
        // Node would send upstream headers immediately if Expect were forwarded.
        delete headers.expect;
        headers['x-atscv-gateway-token'] = token;
        headers['x-atscv-client-ip'] = address;

        const attempted = new Set();
        let activeUpstream;
        request.once('error', () => activeUpstream?.destroy());
        response.once('close', () => activeUpstream?.destroy());

        function forward() {
            const origin = selectOrigin(attempted);
            if (!origin) return reply(response, 502, 'Site temporarily unavailable.');
            attempted.add(origin);

            const https = origin.url.protocol === 'https:';
            const upstreamRequest = https ? requestHttps : requestHttp;
            const upstream = upstreamRequest(origin.url, {
                method: request.method,
                path: request.url,
                headers: { ...headers, host: origin.url.host },
            }, incoming => {
                response.writeHead(incoming.statusCode, forwardableHeaders(incoming.headers));
                incoming.on('error', () => response.destroy());
                response.once('close', () => incoming.destroy());
                incoming.pipe(response);
            });
            activeUpstream = upstream;

            let dispatched = false;
            const connectTimeout = setTimeout(() => upstream.destroy(), 5_000);
            upstream.once('close', () => clearTimeout(connectTimeout));
            upstream.once('socket', socket => {
                const send = () => {
                    clearTimeout(connectTimeout);
                    if (upstream.destroyed || response.destroyed) return;
                    // After this point, operations such as Paynow callbacks must never be replayed.
                    dispatched = true;
                    upstream.setTimeout(120_000, () => upstream.destroy());
                    request.pipe(upstream);
                };
                if (https ? socket.authorized : !socket.connecting) send();
                else socket.once(https ? 'secureConnect' : 'connect', send);
            });
            upstream.once('error', () => {
                clearTimeout(connectTimeout);
                if (request.aborted || response.destroyed) return;
                if (!dispatched && origins.length > 1) {
                    origin.unavailableUntil = Date.now() + 15_000;
                    return forward();
                }
                if (response.headersSent) response.destroy();
                else reply(response, 502, 'Site temporarily unavailable.');
            });
        }

        forward();
    });
}
