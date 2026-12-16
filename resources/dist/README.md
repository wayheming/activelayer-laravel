# Client-signals assets

Both files are copied unchanged from the npm package `@activelayer/signals`
v0.1.1 (source: wayheming/activelayer-js, `packages/signals`):

| File here     | File in the npm package              |
| ------------- | ------------------------------------ |
| `signals.js`  | `dist/activelayer-signals.min.js`    |
| `signals.css` | `dist/activelayer-signals.css`       |

`signals.js` is the standalone build of the client-signals script.
`signals.css` keeps the signal fields off screen for sites whose Content
Security Policy forbids inline styles.

They are published to `public/vendor/activelayer/` with:

```bash
php artisan vendor:publish --tag=activelayer-assets
```

`<x-activelayer-signals />` loads `vendor/activelayer/signals.js` once the file
exists there, or the URL in `activelayer.signals.script_url` when set.

To update: download the package tarball from the npm registry, check it
against the registry's integrity hash, and copy the two files over these.
