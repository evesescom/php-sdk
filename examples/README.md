# `eveses/sdk` (PHP) — examples

Seven runnable scripts that exercise the SDK end-to-end. PHP 8.3+, no
framework, just `require_once 'vendor/autoload.php'`.

| File | What it shows |
| --- | --- |
| `quickstart.php` | Construct the client, check wallet balance, list services, buy ONE activation with an idempotency key. |
| `buy-and-poll.php` | Full activation lifecycle: create → poll SMS every 5s for 5 min → `finish()` (or `cancel()` on Ctrl-C / timeout). |
| `marketplace.php` | Browse the marketplace: filter facets, categories, and a catalog grouped by attributes with `prices_cents` (buy + reveal commented out). |
| `proxy-locations.php` | Residential proxy geo: list targeting then drill into one country with `locationsDetail()` for states/cities. |
| `cloud-browser.php` | Start a cloud Chrome with a residential proxy (DE) and recording, print the CDP and live-view URLs, release in `finally`, download the recording, and use profiles. |
| `serp-search.php` | Search API: print prices, run one search and list the results. |
| `webhook-server.php` | Minimal HTTP endpoint (PHP's built-in dev server) that verifies `X-Eveses-Signature` with `Webhooks::verify` and prints the parsed payload. |

## Prerequisites

```bash
cd sdk/php
composer install                       # installs the SDK + autoloader

# Get a Sanctum API-key token (kind=api_key) from the Eveses dashboard.
export EVESES_API_KEY=sk_live_xxx

# For the webhook server only:
export EVESES_WEBHOOK_SECRET=whsec_xxx
```

Run any example:

```bash
php examples/quickstart.php
php examples/buy-and-poll.php
php examples/marketplace.php
php examples/proxy-locations.php
php examples/cloud-browser.php
php examples/serp-search.php "best vpn for travel"
php -S 0.0.0.0:8787 examples/webhook-server.php   # webhook receiver
```
