# ADINAKOHO: mobile and deployment readiness

## PWA

The site now has a French web manifest, install icons, a production service worker, and a small offline page. The service worker caches only Vite assets and the offline page. It does not cache event HTML, comments, LiveKit tokens, or other dynamic responses.

The installable PWA still needs a public HTTPS deployment and a real Android Chrome installation check. Camera and microphone access requires a secure browser context; the administrator must grant both permissions on the phone.

## Android TWA / APK

An APK is not generated in this repository. The current `APP_URL` is local HTTP, so there is no production origin to verify. Before Bubblewrap can build a trusted, full-screen wrapper:

1. Deploy ADINAKOHO to a stable HTTPS domain and confirm the PWA manifest is reachable there.
2. Choose the Android package name and create or select the Android signing key.
3. Install Bubblewrap with `npm install -g @bubblewrap/cli`, then run `bubblewrap init --manifest=https://YOUR_DOMAIN/manifest.webmanifest` and `bubblewrap build`.
4. Publish the generated package's SHA-256 certificate fingerprint in `https://YOUR_DOMAIN/.well-known/assetlinks.json` with the exact package name.
5. Install the APK on a physical Android phone. Test login, event playback, camera/microphone permission prompts, publishing, and stopping a LiveKit stream.

The generated Android manifest must allow Internet, camera, and microphone access, and the user must grant camera/microphone access at runtime. Chrome also asks permission for the website origin. ADINAKOHO has no web push notification feature yet, so the APK should not request notification permission. The domain association and signing fingerprint must match for the TWA to hide browser chrome. They cannot be finalized before the domain and signing key exist. See the [Chrome TWA overview](https://developer.chrome.com/docs/android/trusted-web-activity) and [Bubblewrap quick start](https://developer.chrome.com/docs/android/trusted-web-activity/quick-start).

## Hosting assessment

Laravel Cloud is the best fit to evaluate first because its current deploy guide lists PHP 8.2–8.6, Laravel MySQL, custom domains/TLS, queues, and object storage. Starter is listed at $5/month plus resource usage with $5 usage credit; MySQL, storage, cache, and WebSocket resources are usage billed, so the real monthly total depends on selected capacity. Review the current [Laravel Cloud pricing](https://laravel.com/cloud/pricing) before creating resources.

Render can run a custom PHP Docker image and connect to MySQL, but its free web service sleeps after 15 idle minutes and has ephemeral local files. Its MySQL service is paid from $7/month plus persistent disk, while paid PHP web compute starts at $7/month. Local event-cover uploads would need object storage or a persistent disk. See [Render PHP hosting](https://render.com/hosting/php) and [Render MySQL hosting](https://render.com/hosting/mysql).

For either host, deployment also needs a Git remote, production environment variables (`APP_ENV=production`, `APP_DEBUG=false`, a production-only `APP_KEY`), HTTPS `APP_URL`, durable upload storage, the existing additive migration applied once, and a managed cache/queue/WebSocket plan that matches the current Redis and Reverb configuration. This project directory currently has no Git repository/remote. No host account, app, domain, database, or deployment has been created from this workspace.
