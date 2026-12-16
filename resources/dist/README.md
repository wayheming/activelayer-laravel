# Client-signals asset

This directory is where the built `@activelayer/signals` script is vendored as
`signals.js`. It is published to `public/vendor/activelayer/` with:

```bash
php artisan vendor:publish --tag=activelayer-assets
```

`<x-activelayer-signals />` loads `vendor/activelayer/signals.js` once the file
has been published, or the URL in `activelayer.signals.script_url` when set.
Until then the component renders the hidden fields without a script tag.
