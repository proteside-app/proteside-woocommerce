# VERIFICATION — Proteside for WooCommerce 1.1.0

## 1.1.2 — bootstrapper 1.1.3 (2026-10-16)

Bundled bootstrapper replaced with `proteside-sdk` 1.1.3 (`dist/bootstrapper.min.js`, 4390 bytes, `sha256-t2ypUgwBPt6N82k2gXq5D5ZHIdxOXxhj6ZISJatVbg8=`;
the `navigator.clipboard.writeText` patch now hands each entry a `replace` callback for the Pix restore in `block`
mode). Files replaced: `proteside-for-woocommerce/assets/bootstrapper/` (`bootstrapper.min.js`, `bootstrapper.src.index.ts`, `VERSION`). Also: `Proteside_Api_Client::KEY_PATTERN` gained the `D` modifier (a key with a trailing newline is rejected; regression assertion in `tests/snippet-test.php`). `.po`/`.pot` headers bumped to 1.1.2 and `.mo` recompiled. The plugin has no direct cURL calls (WordPress HTTP API).

Re-run on macOS, PHP 8.5.10 CLI / Node v20.20.2:

```
$ for f in $(find . -name '*.php'); do php -l "$f"; done     → no syntax errors
$ php tests/injector-test.php   → All 30 assertions passed.
$ php tests/license-test.php    → All 30 assertions passed.
$ php tests/snippet-test.php    → All 43 assertions passed.   (CSP hash of bootstrapper.min.js = sha256-t2ypUg…bg8=)
$ python3 -I tools/make-pot.py  → 95 strings
$ msgfmt --check --statistics (pt_BR, es_ES, en_US) → 95 translated messages each
$ node --check proteside-for-woocommerce/assets/bootstrapper/bootstrapper.min.js → OK
```

Not redone: Plugin Check and the WordPress.org zip (`../proteside-for-woocommerce-1.1.1.zip` still ships 1.1.1 with bootstrapper 1.1.2; build a 1.1.2 zip before submitting).

The sections below are the original record; hashes and versions in them (bootstrapper 1.1.2,
`HWXxhSKTNGLCXBBWdCXnTklExUDKbAB+ZxAleXl2XWA=`) describe that earlier build.

Date: 2026-10-10 · Bundled bootstrapper 1.1.2 (from `proteside-sdk` 1.1.2).

Layout of this package: the installable plugin is `proteside-for-woocommerce/` (upload that folder to
`wp-content/plugins/`). Everything else at the package root (`README*.md`, `CHANGELOG.md`, `LICENSE`,
`tests/`, `tools/`, this file) is for maintainers and is not needed at runtime.

## 1. What was implemented

```
plugin-woocommerce/
  README.md · README.pt-BR.md · README.es.md · CHANGELOG.md · LICENSE (GPL-2.0-or-later) · VERIFICATION.md
  tests/wp-stubs.php                    minimal WordPress function stubs for the tests
  tests/snippet-test.php                Proteside_Snippet: inline-config composition, filtering, CSP hash, channel URLs
  tests/license-test.php                Proteside_License::decide() decision table, transitions, 48 h boundary, upgrade
  tests/injector-test.php               Proteside_Injector: exact tags, order, strict-mode insertion after <head>
  tools/make-pot.py                     regenerates proteside-for-woocommerce/languages/*.pot without WP-CLI
  proteside-for-woocommerce/            the plugin
    proteside-for-woocommerce.php       header (Version 1.1.0), PROTESIDE_VERSION, bootstrap
    uninstall.php                       removes options, transient lock and the cron event (per site on multisite)
    readme.txt                          wordpress.org readme (Stable tag 1.1.0, Tested up to 6.9, External services, FAQ)
    LICENSE
    includes/class-proteside-plugin.php       wiring of hooks
    includes/class-proteside-settings.php     admin screen WooCommerce → Proteside, defaults, diagnostics, AJAX "Check status"
    includes/class-proteside-api-client.php   GET /api/sdk/status and GET /api/sdk/config (5 s timeout)
    includes/class-proteside-license.php      cached entitlement state + pure decide() (48 h tolerance)
    includes/class-proteside-cron.php         revalidate(): status → config → persist, 30 s transient lock, WP-Cron 6/12/24 h
    includes/class-proteside-snippet.php      pure composition: "use strict";window.__PROTE_INLINE__={…}; + bootstrapper, CSP hash
    includes/class-proteside-page-matcher.php page selection via WooCommerce conditional tags + custom URL patterns
    includes/class-proteside-injector.php     emits the two tags at wp_head priority 1, or strict mode via output buffering
    assets/bootstrapper/bootstrapper.min.js · bootstrapper.src.index.ts · bootstrapper.src.match.ts · VERSION · SOURCE.md
    assets/js/admin.js · assets/css/admin.css · assets/img/proteside-logo.svg
    languages/proteside-for-woocommerce.pot · -pt_BR / -es_ES / -en_US .po + .mo (95 strings each)
```

Behaviour summary:

- **Two tags, in order, as early as possible in `<head>`:** the inline synchronous bootstrapper
  (bundled file, byte for byte, with anti-optimizer attributes `data-cfasync="false"
  data-no-optimize="1" data-nowprocket data-pagespeed-no-defer`), then `shield.js` async with only
  `data-key`, `data-api` and the optional `data-calibration` (10–120 s). No badge, no `data-safe-url`.
- **Inline config:** when "Embed blocking rules in the page" is on and the dashboard has active rules
  or allowed GTM containers, `window.__PROTE_INLINE__={"rules":[…],"gtm":[…]};` is inserted right
  after the leading `"use strict";` inside the same tag; `<` is JSON-escaped so `</script>` can never
  appear; invalid rule types/targets and malformed GTM IDs are dropped; empty lists emit nothing, so
  the emitted body equals `bootstrapper.min.js` and its CSP hash is
  `sha256-HWXxhSKTNGLCXBBWdCXnTklExUDKbAB+ZxAleXl2XWA=`.
- **Release channel:** `auto` (default, follows the `channel` returned by `/api/sdk/config`),
  `stable` (`/v1/shield.js`) or `latest` (`/v1/latest/shield.js`).
- **Entitlement:** only HTTP 200 and 401 change the decision; 429/5xx/timeouts keep the previous
  state; an `active`/`grace` answer keeps protecting for up to 48 h after the last success, then the
  plugin fails closed; an install that never validated never injects; `domainMismatch` is advisory.
- **Pages:** checkout, order payment page (`order-pay`) and order confirmation on by default; cart off;
  login page, entire store and custom URL patterns available. Stored choices survive upgrades.
- **Strict first position (advanced, off by default):** `ob_start()` at `template_redirect` and
  insertion right after the first `<head …>` so the tags precede every other script.
- **Upgrade from 1.0.0:** `definitive_status` derived from the stored `status`; the removed
  `load_bootstrapper` and badge settings are ignored.

## 2. How it was verified (commands and output)

Environment: macOS, PHP 8.5.10 CLI, GNU gettext (`msgfmt`), Node 20, Python 3. No WordPress
instance; no call to the production API. All commands run from the package root.

```
$ for f in $(find . -name '*.php' | sort); do php -l "$f"; done
No syntax errors detected in proteside-for-woocommerce/includes/class-proteside-api-client.php
No syntax errors detected in proteside-for-woocommerce/includes/class-proteside-cron.php
No syntax errors detected in proteside-for-woocommerce/includes/class-proteside-injector.php
No syntax errors detected in proteside-for-woocommerce/includes/class-proteside-license.php
No syntax errors detected in proteside-for-woocommerce/includes/class-proteside-page-matcher.php
No syntax errors detected in proteside-for-woocommerce/includes/class-proteside-plugin.php
No syntax errors detected in proteside-for-woocommerce/includes/class-proteside-settings.php
No syntax errors detected in proteside-for-woocommerce/includes/class-proteside-snippet.php
No syntax errors detected in proteside-for-woocommerce/proteside-for-woocommerce.php
No syntax errors detected in proteside-for-woocommerce/uninstall.php
No syntax errors detected in tests/injector-test.php
No syntax errors detected in tests/license-test.php
No syntax errors detected in tests/snippet-test.php
No syntax errors detected in tests/wp-stubs.php

$ php tests/injector-test.php
…
All 26 assertions passed.          (exit 0)
$ php tests/license-test.php
…
All 29 assertions passed.          (exit 0)
$ php tests/snippet-test.php
…
All 31 assertions passed.          (exit 0)

$ python3 -I tools/make-pot.py
languages/proteside-for-woocommerce.pot: 95 strings

$ for l in pt_BR es_ES en_US; do msgfmt --check --statistics -o /dev/null \
    proteside-for-woocommerce/languages/proteside-for-woocommerce-$l.po; done
95 translated messages.
95 translated messages.
95 translated messages.
$ msgfmt --check -o /dev/null proteside-for-woocommerce/languages/proteside-for-woocommerce.pot
(only the 4 expected template-header warnings: PO-Revision-Date / Last-Translator / Language-Team
 default, Language missing)   exit 0

$ node --check proteside-for-woocommerce/assets/js/admin.js            → OK
$ node --check proteside-for-woocommerce/assets/bootstrapper/bootstrapper.min.js   → OK

$ cat proteside-for-woocommerce/assets/bootstrapper/VERSION
1.1.2
$ openssl dgst -sha256 -binary proteside-for-woocommerce/assets/bootstrapper/bootstrapper.min.js | base64
HWXxhSKTNGLCXBBWdCXnTklExUDKbAB+ZxAleXl2XWA=
$ shasum -a 256 proteside-for-woocommerce/assets/bootstrapper/bootstrapper.min.js
1d65f18522933462c25c10567425e74e4944c540ca6c007e6710257979765d60

$ grep -niE "<names of other e-commerce platforms>" proteside-for-woocommerce/readme.txt \
    proteside-for-woocommerce/languages/*.po*
(none — readme.txt and the translation files mention only WooCommerce/WordPress)
```

What the tests cover:

- `tests/snippet-test.php` — output starts with `"use strict";window.__PROTE_INLINE__={` when
  rules/GTM exist and with `"use strict";var __ProteBoots` when not; only-invalid lists emit no
  assignment; filtering (types/targets/empty/non-string, GTM regex + de-dup); `<` escaped (no
  `</script` possible); JSON round-trip; GTM-only; channel resolution and shield URLs; CSP hash of
  the untouched file equals the published hash.
- `tests/license-test.php` — the whole decision table (`decide()`), transitions through
  `update_from_api()` (transient → connection_error keeps the decision; 200 active/grace/suspended/
  inactive; 401 invalid; losing entitlement clears cached rules), `update_from_config()` (filtered
  store, failed fetch keeps previous rules/channel), 48 h boundary (exactly 48 h = yes, +1 s = no),
  1.0.x stored-state upgrade.
- `tests/injector-test.php` — with minimal WP stubs (`tests/wp-stubs.php`): exact inline tag
  (anti-optimizer attrs, no async/defer/src), exact shield tag (`async`, `src`, `data-key`,
  `data-api`, `data-calibration` only), tag order and Start/End comments, strict-mode insertion right
  after the first `<head …>` (uppercase/attributes, decoy `<head>` later in body ignored, no
  duplicates on re-processing, `<html>` fallback, empty buffer), inline-rules-off → published CSP
  hash, manual channel override, custom URL matcher.

## 3. What was NOT tested (needs a WordPress + WooCommerce instance)

- Rendering of the admin screen, the `admin_post` save round-trip, nonces/capabilities in practice,
  the AJAX button and the in-place diagnostics refresh.
- The real `wp_head` priority-1 output and `wp_enqueue_script( …, array( 'strategy' => 'async' ) )`
  tag shape on WP 6.3+ (the `script_loader_tag` filter regex assumes the tag starts with `<script `).
- Output buffering in a real request: interaction with other plugins that use `ob_start()` /
  flush early, caching/optimizer plugins (WP Rocket, LiteSpeed, Autoptimize), and whether
  `template_redirect` fires before any theme output on the target themes.
- WooCommerce conditional tags on real pages (`is_checkout()`, `is_wc_endpoint_url( 'order-pay' )`,
  `is_order_received_page()`, block detection) and the login-page path (`login_head`).
- WP-Cron scheduling/rescheduling and the 30 s lock transient under concurrency.
- Calls to the production API (`/api/sdk/status`, `/api/sdk/config`) with a real key — explicitly
  not done. Response parsing follows the documented camelCase field names.
- The generated `.mo` files loading in WP (`load_plugin_textdomain` path unchanged).
- PHPCS (WordPress-Coding-Standards) was not available; style was kept by hand (tabs, Yoda, escaping,
  nonces, capability checks, `phpcs:ignore` comments where output is deliberately pre-escaped).

## 4. Next steps for maintainers

1. Spin up WP 6.9 + WC 9.9 locally (e.g. wp-env / Studio), activate the plugin, paste a **test** key
   and go through: save → status card → Check status → diagnostics; open checkout, order-pay
   (`/checkout/order-pay/{id}/?pay_for_order=true&key=…`) and thank-you pages; confirm
   `Proteside.getStatus().installationOrderValid === true` in both default and strict modes.
2. View source on the checkout: the two tags must be the first script content of `<head>`, the
   inline one starting with `"use strict";window.__PROTE_INLINE__={` when the dashboard has active
   rules, and `shield.js` must carry only `data-key`/`data-api`(/`data-calibration`).
3. Run PHPCS with WordPress-Extra + WordPress-Docs if available; run the three `tests/*.php` after any
   change to `Proteside_Snippet`, `Proteside_License` or `Proteside_Injector`.
4. For the wordpress.org zip, package only `proteside-for-woocommerce/` (the package-root `tests/`,
   `tools/`, `README*.md`, `CHANGELOG.md` and this file are maintainer material).
5. When the SDK ships a new bootstrapper: replace the four files in
   `proteside-for-woocommerce/assets/bootstrapper/`, update the hashes in `SOURCE.md` and the expected
   hash in `tests/snippet-test.php` / `tests/injector-test.php`, bump the plugin version, regenerate
   POT/PO/MO.
