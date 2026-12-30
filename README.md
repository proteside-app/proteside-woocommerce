# Proteside for WooCommerce

> [Português (Brasil)](README.pt-BR.md) · [Español](README.es.md)

**Download:** the installable package is attached to the [latest release](https://github.com/proteside-app/proteside-woocommerce/releases/latest). This repository is published by the Proteside team for download only; it does not accept contributions. Questions: [team@proteside.com](mailto:team@proteside.com).

WordPress/WooCommerce plugin that loads the **Proteside** client-side checkout protection
(PCI DSS 4.0 requirements 6.4.3 and 11.6.1) on your payment pages using your public SDK key.

- Plugin version: **1.1.4** · bundled bootstrapper: **1.1.3**
- Requires WordPress 6.7+, PHP 7.4+, WooCommerce 7.1+ (tested up to WP 7.2 / WC 11.4)
- License: GPLv2 or later

## What it does

Proteside is a client-side security service that watches your checkout **in the shopper's browser**
for e-skimming / Magecart, payment tampering (Pix, card, crypto), malicious script injection, form
hijacking and overlay fraud. This plugin reproduces the canonical installation from the Proteside
dashboard on the pages you choose:

```html
<!-- Proteside Start -->
<script data-cfasync="false" data-no-optimize="1" data-nowprocket data-pagespeed-no-defer>/* bootstrapper 1.1.3, inline, synchronous (+ optional inline config) */</script>
<script async src="https://cdn.proteside.com/v1/shield.js" data-key="pk_live_…" data-api="https://app.proteside.com/api/sdk"></script>
<!-- Proteside End -->
```

1. The **bootstrapper** is bundled with the plugin (never fetched from the CDN at runtime), printed
   inline and synchronously as the first script in `<head>`.
2. **shield.js** is loaded `async` from the Proteside CDN with `data-key` and `data-api`
   (plus the optional `data-calibration`). No other attributes exist.
3. The plugin only injects when your subscription is **entitled** (checked server-side and cached).

## Requirements

- A Proteside account and its public SDK key (`pk_live_` + 32 hex characters), from
  **Dashboard → Settings → Pages and Domains**. Don't have one? See <https://app.proteside.com/plans>.
- WooCommerce active (the plugin still works for the login page and custom URLs without it).

## Installation

1. Install and activate WooCommerce.
2. Upload the `proteside-for-woocommerce` folder to `wp-content/plugins/` (or install the zip) and activate it.
3. Go to **WooCommerce → Proteside**.
4. Paste your SDK key and click **Save changes**. The plugin validates it immediately and shows the
   connection status.
5. Keep the default pages or adjust them. Done.
6. Verify: open your checkout and run `Proteside.getStatus()` in the browser console —
   `installationOrderValid` must be `true`.

## Configuration

### Connection status
Active · Grace period · Suspended · Inactive · Invalid key · Connection error · Not verified yet.
**Check status** re-validates on demand (and refreshes the inline rules).

### Where to load the protection
Detected with WooCommerce conditional tags (works with translated/custom slugs and with the classic
or block-based checkout), never by URL:

| Target | Default | Mechanism |
| --- | --- | --- |
| Checkout (all steps) | on | `is_checkout()` / `woocommerce/checkout` block |
| Order payment page | on | `is_wc_endpoint_url( 'order-pay' )` |
| Order confirmation (thank you) | on | `is_order_received_page()` |
| Cart | off | `is_cart()` / `woocommerce/cart` block |
| Shop and product pages | off | `is_shop()`, `is_product()`, categories, tags |
| My account | off | `is_account_page()` |
| Login page | off | `wp-login.php` (`login_head`) |
| Entire store | off | any WooCommerce page |
| Custom URL patterns | — | one per line, `*` wildcard, matched against the request path |

### Options
- **Release channel** — *Follow the dashboard (recommended)* uses the `channel` reported by
  `GET /api/sdk/config`; *stable* → `/v1/shield.js` (CDN cache 1 h); *latest* → `/v1/latest/shield.js`
  (cache 5 min). There are no versioned URLs.
- **Embed blocking rules in the page (inline config)** — default on. Your active rules and allowed
  GTM containers are copied into the bootstrapper as `window.__PROTE_INLINE__={"rules":[…],"gtm":[…]};`
  **inside the same `<script>`**, so blocking starts from the first byte. Refreshed on every status
  check. Nothing is emitted when both lists are empty.
- **Re-check status every** — 6 / 12 (default) / 24 hours (WP-Cron).

### Advanced
- **Strict first position (output buffering)** — default off. When on and the page qualifies, the
  plugin buffers the output from `template_redirect` and inserts both tags right after the opening
  `<head …>` (first occurrence), ahead of anything a theme or plugin prints before `wp_head`. The
  default `wp_head`/enqueue path is silenced in this mode, so nothing is duplicated.
- **Calibration (seconds)** — 10–120, only used when the remote configuration cannot be fetched.

### Diagnostics
Protection decision, target pages, bundled bootstrapper version, inline rules / GTM containers (and
when they were refreshed), release channel in use + shield URL, injection mode, CSP hash of the inline
script exactly as emitted, verification hint, last API message.

## How the entitlement decision works

`GET /api/sdk/status` is called **only server-side**: when you save the key, on the cron and on
**Check status**. Timeout 5 s. Only HTTP 200 and 401 change the decision:

| Last definitive answer | API now | Injects? |
| --- | --- | --- |
| `active` / `grace` | OK | yes (grace shows a billing notice) |
| `suspended` / `inactive` / `invalid` | OK | no |
| never validated | unavailable | no (fail-closed) |
| `active`/`grace`, last success ≤ 48 h | unavailable | yes (tolerance) |
| `active`/`grace`, last success > 48 h | unavailable | no |

`domainMismatch: true` is only an advisory notice ("this key belongs to another domain"); it never blocks.

## Installation order

The bootstrapper records how many scripts ran before it. If any `<script>` (inline or external) comes
first, the SDK emits `INSTALLATION_ORDER_WARNING` and `Proteside.getStatus().installationOrderValid`
is `false`; protection continues with partial coverage. `wp_head` priority 1 is enough for most
themes; otherwise enable **Strict first position**. Never install Proteside through Google Tag
Manager — if the store uses GTM, Proteside must come **before** it.

Single-page checkouts: call `Proteside.pageChanged(path)` when the route changes.

## Content-Security-Policy

If your site sends a CSP:

- `script-src`: a hash or nonce for the inline bootstrapper (the exact `sha256-…` is shown in
  Diagnostics; without inline config it is `sha256-t2ypUgwBPt6N82k2gXq5D5ZHIdxOXxhj6ZISJatVbg8=`)
  or `'unsafe-inline'`, plus `https://cdn.proteside.com`;
- `connect-src`: `https://app.proteside.com`, `https://cdn.proteside.com` (the SDK hashes external scripts, its own included) and `'self'`.

## External services / data sent

| When | Endpoint | Data |
| --- | --- | --- |
| Save key, cron (6/12/24 h), Check status | `GET https://app.proteside.com/api/sdk/status` | SDK key, store URL (`site`), `platform=woocommerce`, plugin `version`; User-Agent `Proteside-WooCommerce/<version>; <site>` |
| Same cycle, when entitled | `GET https://app.proteside.com/api/sdk/config` | SDK key — returns active rules, allowed GTM containers, channel |
| Visitor's browser, selected pages | `https://cdn.proteside.com/v1/shield.js` (or `/v1/latest/`) | SDK download; the SDK then posts security telemetry to `https://app.proteside.com/api/sdk/events` |

No personal or visitor data is sent by the plugin itself. The `pk_` key is public by design; the
plugin stores no secret. Terms: <https://proteside.com/termos> · Privacy: <https://proteside.com/privacidade>.
As the store owner you are responsible for informing visitors as required by GDPR / LGPD.

## Limitations

- No trust badge: the SDK no longer renders one. Copy the static badge snippet from your dashboard
  (Settings → Store) into your theme if you want it.
- The strict mode relies on PHP output buffering; a plugin that flushes or discards buffers early may
  defeat it (the default path still applies on the next request).
- Custom URL patterns match the request path only; they cannot see WooCommerce state.

## Development

```bash
# run from the package root (the installable plugin lives in proteside-for-woocommerce/)
php -l proteside-for-woocommerce/includes/*.php proteside-for-woocommerce/proteside-for-woocommerce.php proteside-for-woocommerce/uninstall.php
php tests/snippet-test.php && php tests/license-test.php && php tests/injector-test.php && php tests/settings-test.php
python3 tools/make-pot.py                    # regenerate translations/*.pot
msgfmt --check -o /dev/null translations/proteside-for-woocommerce-pt_BR.po   # validate a translation
node --check proteside-for-woocommerce/assets/js/admin.js
```

Translations are not bundled in the plugin: WordPress.org delivers them as language packs from
translate.wordpress.org. `translations/*.po` (pt_BR, es_ES) are the source to import there once the
plugin is published.

Code follows the WordPress coding standards (tabs, Yoda conditions, escaping, nonces, capability
checks) and stays PHP 7.4-compatible.

## FAQ

**Is my SDK key a secret?** No — it is public and already appears in your HTML.

**Does it slow my store?** No call to Proteside happens on page render; everything is cached and
refreshed by WP-Cron. `shield.js` is async; the bootstrapper is ~4 KB inline.

**What if my subscription lapses?** The next check stops the injection. In the grace period the
protection keeps loading and the admin shows a reminder.

## Support

<team@proteside.com> · Documentation: <https://docs.proteside.com> · Dashboard: <https://app.proteside.com>
