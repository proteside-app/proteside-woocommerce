# Bundled bootstrapper — provenance

`bootstrapper.min.js` in this folder is a first-party build artifact produced by
Proteside and distributed with this plugin under GPL-2.0-or-later. It is served
**from the plugin package** (never downloaded from the CDN at runtime) and is
updated together with the plugin version.

- **Human-readable source (same version, complete):** `bootstrapper.src.index.ts` and
  `bootstrapper.src.match.ts` in this folder. In the Proteside SDK project they are
  `src/bootstrapper/index.ts` and `src/bootstrapper/match.ts`.
- **Version:** see `VERSION` (currently **1.1.3**).

### Rebuilding it from the sources in this folder

The build is reproducible: these steps produce a file byte-identical to `bootstrapper.min.js`
(checked with `cmp`). It needs Node.js and esbuild 0.21.

```bash
mkdir build && cd build
cp ../bootstrapper.src.index.ts index.ts
cp ../bootstrapper.src.match.ts match.ts      # index.ts imports './match'
echo '{ "compilerOptions": { "strict": true } }' > tsconfig.json
npx esbuild@0.21.5 index.ts --bundle --minify --format=iife --global-name=__ProteBoots \
  --target=chrome80,firefox78,safari14,edge80 '--define:process.env.NODE_ENV="production"' \
  --outfile=bootstrapper.min.js
cmp bootstrapper.min.js ../bootstrapper.min.js && echo identical
```

## What it does

Runs first and synchronously in the page `<head>`:

- records `window.__PROTE_BOOT_TS__` and `window.__PROTE_BOOT_SCRIPTS__`
  (how many scripts ran before it — the SDK uses this for the
  installation-order check);
- reads the optional inline config `window.__PROTE_INLINE__ = { rules, gtm }`
  into `window.__PROTE_RULES__` / `window.__PROTE_GTM__`;
- preserves the original browser APIs in `window.__PROTE_ORIG__`;
- installs a pre-insertion interceptor for `<script src>` (appendChild,
  insertBefore, replaceChild, append, prepend, setAttribute, the `src`
  setter): a script matching a `block` rule — or a GTM container outside the
  allowed list — never enters the DOM, and a `blocked_script` entry is pushed
  to the buffer;
- buffers early calls (fetch, XHR, addEventListener, clipboard, service
  worker, sendBeacon, WebSocket…) into `window.__PROTE_BUFFER__` for the
  async SDK (`shield.js`) to analyse once it loads.

It never contacts the network itself and is wrapped in try/catch so the store
page can never break because of it.

## Bundled version

- **File:** `bootstrapper.min.js` (4390 bytes)
- **SHA-256 (hex):** `1d65f18522933462c25c10567425e74e4944c540ca6c007e6710257979765d60`
- **CSP hash (no inline config):** `sha256-t2ypUgwBPt6N82k2gXq5D5ZHIdxOXxhj6ZISJatVbg8=`
  — with inline config enabled the emitted content changes; the plugin shows
  the exact hash in WooCommerce → Proteside → Diagnostics.
- **Origin:** copied from the Proteside SDK repository (`proteside-sdk`,
  `dist/bootstrapper.min.js`, version 1.1.3, 2026-10-16).

## How the plugin uses it

`includes/class-proteside-snippet.php` reads this file and, when the merchant
enabled "Embed blocking rules in the page", inserts
`window.__PROTE_INLINE__={"rules":[…],"gtm":[…]};` right after the leading
`"use strict";` — inside the same `<script>` tag — exactly like the snippet the
Proteside dashboard generates. `tests/snippet-test.php` (package root) verifies that
composition and the CSP hash above.

To update: replace `bootstrapper.min.js`, both `.src.*.ts` files and `VERSION`
with the new build, refresh the hashes above, run `php tests/snippet-test.php` from the package root
and bump the plugin version.
