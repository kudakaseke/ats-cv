import { createGateway } from './gateway.js';

const { WEB_APP_URL, LARAVEL_ORIGIN, WEB_GATEWAY_TOKEN, WEB_APP_TRUSTED_PROXIES, PORT } = process.env;

const server = createGateway({
    publicUrl: WEB_APP_URL,
    laravelOrigin: LARAVEL_ORIGIN,
    token: WEB_GATEWAY_TOKEN,
    trustedProxyIps: WEB_APP_TRUSTED_PROXIES,
});

server.listen(Number(PORT ?? 3000), '0.0.0.0', () => {
    console.log(JSON.stringify({ timestamp: new Date().toISOString(), level: 'INFO', message: 'ATS CV Web App started' }));
});
