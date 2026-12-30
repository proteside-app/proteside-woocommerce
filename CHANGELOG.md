# Changelog

All notable changes to Proteside for WooCommerce. Format based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [1.1.4] — 2026-12-30

### Changed
- Connection status shows the commercial plan name (Store, Business 100K) instead of the internal id.
- `WC tested up to: 11.4` (tested on WordPress 7.2 + WooCommerce 11.4.2). `Tested up to: 7.2`.
- WordPress.org description: video on the Pix QR code scam (in Portuguese).

## [1.1.3] — 2026-11-11

### Changed
- `assets/img/proteside-logo.svg` is now the official Proteside logo (shield with the cube "P"); the previous file
  was a generic shield. The settings header uses it at 35×44 (the logo's 680×847 proportion).
- `WC tested up to: 11.3` (tested on WordPress 7.1.4 + WooCommerce 11.3.0).
- WordPress.org listing assets (`wporg-assets/`): icons, banners and screenshot rebuilt with the official logo.

## [1.1.2] — 2026-10-16

### Changed
- Bundled bootstrapper updated to **1.1.3** (from `proteside-sdk` 1.1.3). Its `navigator.clipboard.writeText` patch now
  hands each clipboard entry a `replace` callback, so the SDK in `block` mode can put the legitimate Pix code back
  *before* the write instead of rewriting the clipboard afterwards.
- Bare bootstrapper hash (`bootstrapper.min.js`) is now `sha256-t2ypUgwBPt6N82k2gXq5D5ZHIdxOXxhj6ZISJatVbg8=`. The hash shown in Diagnostics (the tag WordPress prints) changes too: copy it again if your CSP pins it.

### Fixed
- SDK key validation uses the `D` regex modifier, so a key with a trailing newline is rejected (GTM IDs were already trimmed).

### WordPress.org review (19/10/2026)
- Translation files (`.po`/`.mo`/`.pot`) are no longer bundled: WordPress.org delivers them from
  translate.wordpress.org. They moved to `translations/` at the package root (source for importing
  pt_BR and es_ES there); `tools/make-pot.py` writes the `.pot` there. The `Domain Path` header was removed.
- Admin notices are only shown on the Proteside settings screen (the "WooCommerce inactive" notice
  also appeared on the Plugins screen, without a dismiss button).
- `readme.txt` "External services" now lists every call the SDK makes from the browser
  (`/api/sdk/config`, `/api/sdk/events`, `/api/sdk/pix-location` from SDK 1.2.0, and the CORS fetch of
  the page's scripts); the CSP FAQ adds `https://cdn.proteside.com` to `connect-src`.
- `assets/bootstrapper/SOURCE.md`: replaced the link to the private SDK repository with reproducible
  build steps; esbuild 0.21.5 rebuilds `bootstrapper.min.js` byte for byte from the shipped `.ts` sources.

## [1.1.1] — 2026-10-16

WordPress.org submission fixes (Plugin Check 2.1.0 clean of errors).

### Changed
- The inline bootstrapper and shield.js tags (default path, login page and strict buffer) are built with
  the WordPress script tag API (`wp_print_inline_script_tag()`, `wp_get_inline_script_tag()`,
  `wp_print_script_tag()`, `wp_get_script_tag()`) instead of echoed markup.
- The CSP hash in Diagnostics is computed from the exact tag WordPress prints (WordPress wraps the
  inline body in newlines), so it differs from the hash of `bootstrapper.min.js`.
- Wording: "Helps you meet PCI DSS 4.0 requirements 6.4.3 and 11.6.1" instead of implying compliance,
  plus a readme note that the plugin alone does not make a store compliant (guideline 9).
- Plugin URI points to the platforms page of the docs (the old URL returned 404).
- `readme.txt`: Tested up to 7.1, shorter upgrade notices; `WC tested up to: 11.2`.
- `wp_json_encode()` when available.
- Requires WordPress **6.7+** (was 6.3): WordPress loads the bundled translations from the `Domain Path`
  header by itself, so `load_plugin_textdomain()` was removed (Plugin Check warning).
- The plugin name is no longer translated in pt_BR / es_ES (Plugin Check `trademarked_term` read the
  translated "Proteside para WooCommerce").

### Security
- `cdnBase` from `GET /api/sdk/status` is only accepted on `https://` proteside.com domains (no
  credentials, query or fragment); anything else falls back to `https://cdn.proteside.com/v1`.

### Fixed
- `class-proteside-snippet.php` now has the standard `ABSPATH` guard (the tests define `ABSPATH`).

## [1.1.0] — 2026-10-10

### Added
- Bundled bootstrapper **1.1.2** (`assets/bootstrapper/`), with its TypeScript sources
  (`bootstrapper.src.index.ts`, `bootstrapper.src.match.ts`), `VERSION` and provenance notes.
- **Inline config** (`window.__PROTE_INLINE__`): active blocking rules and allowed GTM containers
  fetched server-side from `GET /api/sdk/config` on every status check (save, cron, manual) and
  embedded in the same `<script>` as the bootstrapper. Setting "Embed blocking rules in the page"
  (default on). Lists are filtered (type `block|allow`, target `domain|src|hash`, non-empty value;
  `^GTM-[A-Z0-9]{4,10}$`); nothing is emitted when both lists are empty.
- **Release channel** setting: follow the dashboard (default, uses `channel` from the config
  endpoint), `stable` or `latest` (`/v1/shield.js` vs `/v1/latest/shield.js`).
- **Order payment page** target (`is_wc_endpoint_url( 'order-pay' )`).
- Advanced **Strict first position (output buffering)**: buffers the page at `template_redirect`
  and inserts both tags right after the opening `<head …>`; the default `wp_head`/enqueue path is
  silenced in that mode so nothing is duplicated.
- `inactive` entitlement status; advisory notice for `domainMismatch`; connection-error notice.
- Diagnostics: protection decision, bundled bootstrapper version, inline rules / GTM count and
  refresh time, release channel in use + shield URL, injection mode, CSP hash of the emitted inline
  script, verification hint (`Proteside.getStatus()`).
- Pure helper `Proteside_Snippet` (compose / filter / channel / URL / CSP hash) and plain-PHP tests
  in `tests/` (`snippet-test.php`, `license-test.php`, `injector-test.php`).
- `tools/make-pot.py` to regenerate the POT without WP-CLI.
- `README.md`, `README.pt-BR.md`, `README.es.md`, `CHANGELOG.md`, `VERIFICATION.md`.

### Changed
- Entitlement decision now implements the full tolerance table: only HTTP 200/401 change the
  decision; while the API is unreachable the last `active`/`grace` answer is honoured for up to
  48 h after `last_success_at`, then the plugin fails closed; never-validated installs never inject.
- Page defaults: checkout + order payment page + order confirmation **on**, cart **off** (existing
  stored choices are preserved on upgrade).
- Calibration clamped to 10–120 s (the range the SDK accepts).
- Admin wording aligned with the Proteside dashboard glossary;
  pt_BR, es_ES and en_US translations regenerated and complete.
- Manual "Check status" now also refreshes the inline rules and updates the diagnostics in place.
- Plugin header description and `readme.txt` (Stable tag 1.1.0, Tested up to 6.9, External services
  with both endpoints, FAQ).
- `uninstall.php` also removes the `proteside_revalidate_lock` transient and cleans every site on
  multisite.

### Removed
- Trust badge option (`show_badge`) and `data-safe-url`. The SDK no longer renders a badge; the badge
  is a static snippet copied from the dashboard. `badgeVisible`/`safeSlug` from the status endpoint are
  ignored.
- "Load the inline bootstrapper" switch: the bootstrapper is mandatory and always printed.
- Old `bootstrapper.src.js` (pre-1.1 readable source).

## [1.0.0] — 2026-07-11

- Initial release: SDK key activation, status check against `GET /api/sdk/status`, page targeting via
  WooCommerce conditional tags (classic and block checkout), inline bootstrapper + async `shield.js`,
  WP-Cron revalidation (6/12/24 h), HPOS and Cart/Checkout Blocks compatibility declarations.
