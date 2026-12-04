import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createServer, request } from 'node:http';
import { test } from 'node:test';
import { createGateway } from './gateway.js';

function start(server) {
    return new Promise(resolve => server.listen(0, '127.0.0.1', () => {
        resolve('http://127.0.0.1:' + server.address().port);
    }));
}

function close(server) {
    return new Promise((resolve, reject) => {
        server.close(error => error ? reject(error) : resolve());
        server.closeAllConnections();
    });
}

test('relays upload bytes and a Paynow return with separate session cookies', async t => {
    const token = 'ab'.repeat(32);
    const payload = Buffer.from('--cv-upload\r\nContent-Type: application/pdf\r\n\r\n%PDF-1.4\r\n--cv-upload--\r\n');
    const received = [];
    const origin = createServer(async (request, response) => {
        const chunks = [];
        for await (const chunk of request) chunks.push(chunk);
        received.push({ url: request.url, headers: request.headers, body: Buffer.concat(chunks) });
        response.writeHead(302, {
            Location: '/payments/sample-payment',
            'Cache-Control': 'private, no-store',
            'Set-Cookie': ['session=sample; HttpOnly; Path=/', 'XSRF-TOKEN=sample; Path=/'],
        });
        response.end();
    });
    const laravelOrigin = await start(origin);
    t.after(() => close(origin));

    const gateway = createGateway({
        publicUrl: 'http://localhost',
        laravelOrigin,
        token,
        allowLocalHttp: true,
    });
    const gatewayUrl = await start(gateway);
    t.after(() => close(gateway));

    const response = await new Promise((resolve, reject) => {
        const upload = request(gatewayUrl + '/checker/upload?file=sample%20cv.pdf', {
            method: 'POST',
            headers: {
                Host: 'localhost',
                'Content-Type': 'multipart/form-data; boundary=cv-upload',
                'Content-Length': payload.length,
            },
        }, result => {
            result.resume();
            resolve(result);
        });
        upload.on('error', reject);
        upload.end(payload);
    });
    assert.equal(response.statusCode, 302);
    assert.equal(response.headers.location, '/payments/sample-payment');
    assert.equal(response.headers['cache-control'], 'private, no-store');
    assert.deepEqual(response.headers['set-cookie'], ['session=sample; HttpOnly; Path=/', 'XSRF-TOKEN=sample; Path=/']);
    assert.equal(received[0].url, '/checker/upload?file=sample%20cv.pdf');
    assert.equal(received[0].headers.host, new URL(laravelOrigin).host);
    assert.equal(received[0].headers['x-atscv-gateway-token'], token);
    assert.equal(received[0].headers['x-atscv-client-ip'], '127.0.0.1');
    assert.deepEqual(received[0].body, payload);
});

test('the Hostinger entry file listens when imported by the runtime', async t => {
    const app = spawn(process.execPath, ['--input-type=module', '-e', "await import('./server.js');"], {
        cwd: new URL('.', import.meta.url),
        env: {
            ...process.env,
            WEB_APP_URL: 'https://ats.example.test',
            LARAVEL_ORIGIN: 'https://origin.example.test',
            WEB_GATEWAY_TOKEN: 'a'.repeat(64),
            PORT: '0',
        },
        stdio: ['ignore', 'pipe', 'pipe'],
    });
    t.after(() => app.kill());

    const [message] = await once(app.stdout, 'data', { signal: AbortSignal.timeout(5000) });
    assert.match(String(message), /ATS CV Web App started/);
});

test('redirects the apex to www and serves a temporary status before Laravel is configured', async t => {
    const gateway = createGateway({ publicUrl: 'https://www.ats.example.test' });
    const gatewayUrl = await start(gateway);
    t.after(() => close(gateway));

    async function get(host) {
        return new Promise((resolve, reject) => {
            const req = request(gatewayUrl + '/up?source=check', { headers: { Host: host } }, async response => {
                const body = (await Array.fromAsync(response)).join('');
                resolve({ status: response.statusCode, headers: response.headers, body });
            });
            req.on('error', reject);
            req.end();
        });
    }

    const redirect = await get('ats.example.test');
    assert.equal(redirect.status, 308);
    assert.equal(redirect.headers.location, 'https://www.ats.example.test/up?source=check');
    const pending = await get('www.ats.example.test');
    assert.equal(pending.status, 503);
    assert.equal(pending.headers['cache-control'], 'no-store');
    assert.match(pending.body, /ATS CV Detector is being prepared for launch/);
    assert.equal((await get('other.example.test')).status, 400);
});
