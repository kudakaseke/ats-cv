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
| `WEB_GATEWAY_TOKEN` | The same private token configured in Laravel |
| `WEB_APP_TRUSTED_PROXIES` | Optional comma-separated IPs of verified HTTP proxies immediately in front of Node.js |

Verify that Laravel sees the public HTTPS URL and the individual visitor address through the actual Hostinger edge before moving the domain. Check registration, sessions, CV upload and download, and a simulated Paynow checkout, browser return and signed notification with the staging URLs. Update the public URL on both apps when the confirmed production domain is attached.

With a `www` public URL, the gateway redirects the bare domain to `www`. To prepare the public host before the production Laravel environment is available, set `WEB_APP_URL` and leave `LARAVEL_ORIGIN` and `WEB_GATEWAY_TOKEN` unset. The gateway returns a temporary 503 until both are set.
