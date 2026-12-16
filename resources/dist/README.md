# Client-signals assets

`signals.css` keeps the signal fields off screen for sites whose Content
Security Policy forbids inline styles.

This directory is where the standalone build of `@activelayer/signals`
(`packages/signals/dist/activelayer-signals.min.js` in wayheming/activelayer-js)
is vendored as `signals.js`. It is published to `public/vendor/activelayer/`
with:

```bash
php artisan vendor:publish --tag=activelayer-assets
```

`<x-activelayer-signals />` loads `vendor/activelayer/signals.js` once the file
exists there, or the URL in `activelayer.signals.script_url` when set. Until
then the component renders the honeypot only, and the environment and
behavioral collectors are neither read nor reported.
