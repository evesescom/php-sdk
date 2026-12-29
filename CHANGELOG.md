# Changelog — eveses/sdk (Composer)

All notable changes to this SDK. Versions follow the API's own
[changelog](https://eveses.com/changelog/api); the SDK version and the API
version are deliberately not the same number.

## Unreleased

### Fixed

- `numbers->batch()` sends `items`, as the API expects.

## 0.9.0

### Added

- `serp->usage()` — billed searches, newest first, with request counts and
  spend for today and the last 30 days (`GET /api/v1/serp/usage`). Filter by
  `type`, page with `meta.next_cursor`.

## 0.8.0

### Added

- Cloud browser module: `browser->rates()`, `start()`, `list()`, `release()`,
  `setProxy()`, `recording()`, `profiles()`, `createProfile()`,
  `deleteProfile()` — `/api/v1/browser/*`.
- Search API module: `serp->rates()`, `serp->search()` — `/api/v1/serp/*`.
- Examples `cloud-browser.php` and `serp-search.php`.

## 0.7.3

### Added

- `proxy->endpoints()` — `GET /api/v1/proxy/endpoints`.
- `proxy->quotas()` — `GET /api/v1/proxy/quotas`.
- `account->loyalty()` — `GET /api/v1/me/loyalty`.

## 0.7.2

### Changed

- Version bumped to stay in lockstep with the other SDKs (`Eveses::VERSION`,
  default `User-Agent`). No behaviour change; the PHP SDK always defaulted to
  `https://api.eveses.com`.

## 0.7.0

### Added

- **Billing.** `$client->billing` covers the invoicing surface: read and update the billing
  profile, list, create, fetch and cancel invoices, download an invoice as a
  PDF, and raise an invoice against a deposit that has already settled.
- **Binary responses.** Downloading an invoice PDF returns bytes, not text.
  PHP strings are binary-safe, so the PDF needed no separate path.

## 0.6.0

### Added

- **Proxy paid extras.** `extra_requirements` (and its display labels) are
  carried on both the proxy quote and the proxy purchase, so an add-on a
  buyer paid for reaches the supplier instead of being dropped in transit.

## 0.5.1

### Changed

- README documents the marketplace module.

## 0.5.0

### Added

- **Marketplace module** — catalogue, quote, buy, orders, and credential reveal.
- **Proxy per-country geo drill-down** — state, city and ISP under a country.

## 0.4.0

### Changed

- **Moved to the `/api/v1` surface.** The `/api/account/*` prefix is gone.
- The numbers modules were merged into one.

### Added

- `orders`, `pricing`, `quotas` and account endpoints.

### Removed

- **Fingerprints**, withdrawn from the product with no replacement.

## 0.3.0

### Added

- Proxy, web-unblocker, emails, trial and captcha modules.
