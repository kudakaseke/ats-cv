# ATS CV Detector on Hostinger Web App

The Node.js Web App forwards HTTP requests to the existing Laravel application. Laravel continues to handle accounts, CV processing and Paynow. Run the gateway and Laravel on separate Hostinger websites and verify them on temporary addresses before moving the public domain.

## Laravel origin

Deploy the Laravel project privately and serve its `public/` files from the PHP website. Use its normal database, mail, document processing and scheduler setup. Set `APP_URL` to the public Node.js site URL and keep `SESSION_DOMAIN` empty so session cookies belong to that public site. Leave the production Paynow settings under the existing Laravel environment.

Generate a random 64-character hexadecimal `WEB_GATEWAY_TOKEN` and store the same value privately on both applications. Adding the token requires Laravel requests to come through the gateway. Keep the Laravel origin CDN cache disabled so authentication and cookie-bearing responses always reach PHP.

## Node.js Web App

Upload an archive containing `package.json`, `server.js` and `gateway.js` at its root. Select Node.js 22 or 24, the Other framework preset and the `server.js` entry file. The build script checks the JavaScript syntax.

Set these environment variables on the Node.js site.

| Variable | Value |
| --- | --- |
| `WEB_APP_URL` | Public HTTPS origin, identical to Laravel's `APP_URL` |
| `LARAVEL_ORIGIN` | HTTPS origin of the separate PHP website |
| `LARAVEL_ORIGINS` | For multiple PHP replicas, use a comma-separated list of HTTPS origins in place of `LARAVEL_ORIGIN` |
| `WEB_GATEWAY_TOKEN` | The same private token configured in Laravel |
| `WEB_APP_TRUSTED_PROXIES` | Optional comma-separated IPs of verified HTTP proxies immediately in front of Node.js |

Verify that Laravel sees the public HTTPS URL and the individual visitor address through the actual Hostinger edge before moving the domain. Check registration, sessions, CV upload and download, and a simulated Paynow checkout, browser return and signed notification with the staging URLs. Update the public URL on both apps when the confirmed production domain is attached.

With a `www` public URL, the gateway redirects the bare domain to `www`. To prepare the public host before the production Laravel environment is available, set `WEB_APP_URL` and leave both origin variables and `WEB_GATEWAY_TOKEN` unset. The gateway returns a temporary 503 until an origin and the token are set.

## Multiple Laravel replicas

Deploy the same application release and built assets to every replica. Configure the same `APP_URL`, `APP_KEY`, `WEB_GATEWAY_TOKEN`, payment and OAuth settings, shared database, and shared session, cache, rate limiter and queue stores. Use a shared maintenance store for coordinated deploys. Align scheduled jobs and workers with the shared queue and locks so adding HTTP replicas does not duplicate scheduled work.

The gateway distributes requests in round-robin order without session affinity. If it cannot complete DNS, TCP and TLS connection setup within five seconds, or setup fails sooner, it skips that origin for 15 seconds and tries another. Once dispatch begins, the gateway uses that origin for the request and relays its HTTP status. If every origin is unavailable, the gateway returns 502. Health is tracked independently by each gateway process from connection attempts.

In staging, verify that a login session remains valid across replicas, rate limits use the shared store, and uploads, exports and simulated payment callbacks work while one replica is offline. The [capacity test plan](../../docs/hostinger-performance-and-operations.md#capacity-test-plan) covers a separate staging traffic test.
