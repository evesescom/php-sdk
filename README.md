# eveses/sdk (PHP SDK)

Official PHP SDK for the [Eveses](https://eveses.com) developer API.
Numbers (SMS orders + catalog), wallet, proxies, web-unblocker, temporary
emails, captcha-solving, marketplace (digital goods), free trials,
cross-product order history, aggregate pricing / quotas, account (`me`),
and webhook signature verification. Every authenticated call targets the
`/api/v1/*` surface.

Zero runtime dependencies — uses PHP's built-in `ext-curl` and `ext-json`.
PHP 8.1+ with strict types throughout.

## Install

```bash
composer require eveses/sdk
```

Requirements:

- PHP 8.1+
- `ext-curl`, `ext-json`

## Quickstart

```php
<?php
require 'vendor/autoload.php';

use Eveses\Sdk\Eveses;

$client = new Eveses(['api_key' => getenv('EVESES_API_KEY')]);

$order  = $client->numbers->create(['country' => 'ua', 'service' => 'telegram']);
$sms    = $client->numbers->sms($order->orderId);
$wallet = $client->wallet->balance();
echo $order->orderId, ' / ', $wallet->availableBalance, ' ', $wallet->currency, PHP_EOL;
```

## Authentication

Every request sends `Authorization: Bearer <api_key>`. Generate an API key
from your dashboard (`Settings → API keys`). The token is a Sanctum
personal-access token with `kind=api_key`.

Recommended: load the key from an environment variable, never check it in.

## Numbers (SMS orders + catalog)

One consolidated module for the whole SMS surface — order lifecycle **and**
the read-only catalog that drives order-creation UX. All calls hit
`/api/v1/numbers/*`.

```php
// Order lifecycle
$order = $client->numbers->create([
    'country'           => 'ua',
    'service'           => 'telegram',
    'mode'              => 'activation',         // or 'rent'
    'duration_minutes'  => 60,                    // rent only
    'max_price_cents'   => 100,                   // optional ceiling
    'idempotency_key'   => 'my-uuid',             // also sent as Idempotency-Key header
]);

$fresh = $client->numbers->get($order->orderId);
$sms   = $client->numbers->sms($order->orderId);
//   $sms->stored — delivered to us via upstream webhook
//   $sms->fresh  — pulled from upstream provider on demand

$client->numbers->cancel($order->orderId);       // refund-where-supported
$client->numbers->finish($order->orderId);       // mark consumed
$client->numbers->retry($order->orderId);        // ask for another code on the same number
$client->numbers->repeat($order->orderId);       // fresh order for the same target
$client->numbers->autoRenew($order->orderId, true); // rentals: toggle auto-renew

$client->numbers->batch([                         // create several at once
    ['country' => 'ua', 'service' => 'telegram'],
    ['country' => 'pl', 'service' => 'whatsapp'],
], ['idempotency_key' => 'batch-uuid']);

$list    = $client->numbers->list(['status' => 'active']);   // GET /api/v1/numbers/orders
$summary = $client->numbers->summary();                       // GET /api/v1/numbers/orders/summary

// Catalog
$countries = $client->numbers->countries(['mode' => 'activation'])->countries;
$services  = $client->numbers->services(['mode' => 'activation', 'country' => 'ua'])->services;
$carriers  = $client->numbers->carriers(['mode' => 'activation', 'country' => 'us']);
$states    = $client->numbers->states(['mode' => 'activation', 'country' => 'us']);
$pricing   = $client->numbers->pricing([
    'mode'    => 'activation',
    'country' => 'ua',
    'service' => 'telegram',
]);
// $pricing->services[0]->durations[0]->priceCents → 50
```

`mode` accepts `'activation'` or `'rent'`. For rentals, pass
`'duration_minutes' => N` to `pricing()` to filter to a single duration.

## Wallet

```php
$wallet = $client->wallet->balance();
// $wallet->balance / heldBalance / availableBalance — integers in cents
// $wallet->currency — ISO-4217, e.g. "USD"
```

## Account (`me`)

```php
$me = $client->account->me();
$loyalty = $client->account->loyalty();                     // GET /api/v1/me/loyalty
// $me->abilities — what THIS token can do, e.g. ["*"]
// $me->features  — product flags: $me->features->proxy, ->captcha, …
// $me->raw       — the full me payload
```

Use `$me->features` to gate product entry points instead of hardcoding flags.

## Proxies

Buy and manage residential (metered, per-GB) and static (per-IP: ISP /
datacenter / IPv6 / sneaker / mobile) proxies. The upstream provider stays
invisible — connection details come back under the white-label host.

```php
// Browse
$pricing   = $client->proxy->pricing();                     // residential GB ladder + static catalogue
$endpoints = $client->proxy->endpoints();                   // white-label subdomains + ports
$quotas    = $client->proxy->quotas();                      // prepaid balances per provider
$locations = $client->proxy->locations('residential');      // targeting for a type
$geo       = $client->proxy->locationsDetail('us');         // per-country state/city/ISP picker
// $geo['geo']['states'] / ['cities'] / ['tokens'] — drill into a residential country

// Estimate then buy
$quote = $client->proxy->quote(['type' => 'residential', 'gb' => 5]);
$order = $client->proxy->purchase([                          // POST /api/v1/proxy/orders
    'type'            => 'residential',
    'gb'              => 5,
    'subscription'    => false,
    'idempotency_key' => 'my-uuid',
]);
// static (per-IP) purchase:
$order = $client->proxy->purchase([
    'type'        => 'isp',
    'product_id'  => 1,
    'plan_id'     => 2,
    'location_id' => 3,
    'quantity'    => 1,
]);

// Manage
$mine = $client->proxy->list();                             // GET /api/v1/proxy/orders
$one  = $client->proxy->get($order->uuid);                 // GET /api/v1/proxy/orders/{uuid}
$client->proxy->extend($order->uuid, 30);                  // re-charge a per-IP order
$client->proxy->autoRenew($order->uuid, true);             // toggle auto_extend
$client->proxy->resetSessions();                           // rotate residential sticky IPs
$client->proxy->usage(['from' => '2026-06-01', 'to' => '2026-06-30']);
$client->proxy->trial();                                    // free proxy trial (one-time)

// Residential subscription lifecycle
$client->proxy->subscriptionPause();
$client->proxy->subscriptionResume();
$client->proxy->subscriptionCancel();
```

## Marketplace

Browse and buy normalized digital goods (e.g. accounts) while the upstream
provider stays invisible. Attributes are normalized across providers so you
never branch on who fulfilled the order: `country` (ISO-2 uppercase or a
region slug), `origin` (`autoreg` | `selfreg` | `real` | `retrieve`),
`format` (`tdata` | `session_json` | `session`), and `twofa` (bool). Public
discovery lives under `/api/public/marketplace/*`; ordering under
`/api/v1/marketplace/*`.

```php
// Discovery (public)
$categories = $client->marketplace->categories();           // available categories
$facets     = $client->marketplace->filters('accounts');    // filter facets for a category

// Catalog — plain listing (group_by defaults to 'country' when omitted)
$plain = $client->marketplace->catalog([
    'category' => 'accounts',
    'country'  => 'US',
    'origin'   => 'autoreg',
]);
// plain listing → $plain['items'] — one entry per buyable SKU

// Catalog — attribute-grouped (same-type products collapse into groups)
$grouped = $client->marketplace->catalog([
    'category' => 'accounts',
    'country'  => 'US',
    'origin'   => 'autoreg',
    'group_by' => 'attributes',                              // 'country' | 'attributes'
]);
// attributes-grouped → $grouped['groups']; each group carries
//   ['prices_cents']    — the price variants collapsed into the group
//   ['has_attributes']  — whether the group exposes normalized attributes
```

`group_by` accepts `'country'` (the default) or `'attributes'`. Use
`'attributes'` when you want same-type products merged into a single group
with its `prices_cents` variants; the plain form returns a flat `items`
list instead.

```php
// Purchase flow
$quote = $client->marketplace->quote('accounts', 'acc-us-autoreg-tdata');

$order = $client->marketplace->buy(
    'accounts',                                              // category
    'acc-us-autoreg-tdata',                                 // sku
    1,                                                       // quantity
    ['note' => 'for project X'],                            // provider-agnostic inputs
    'my-uuid',                                              // idempotency key (Idempotency-Key header)
);

$mine  = $client->marketplace->orders();                    // this account's marketplace orders
$one   = $client->marketplace->order($order['uuid']);       // a single order by UUID
$goods = $client->marketplace->reveal($order['uuid']);      // reveal the delivered goods
```

## Web Unblocker

Request-based web-unblocker access, subscriptions, and a free trial.

```php
$pricing  = $client->webUnblocker->pricing();
$quote    = $client->webUnblocker->quote(1000, subscription: false);

$access = $client->webUnblocker->purchase(1000, subscription: false, idempotencyKey: 'my-uuid');
// $access->requests / requestsUsed / status / priceCents / currency

$client->webUnblocker->trial();                             // free trial (one-time)
$current = $client->webUnblocker->access();                 // budget + credentials + subscription

$client->webUnblocker->subscriptionPause();
$client->webUnblocker->subscriptionResume();
$client->webUnblocker->subscriptionCancel();
```

## Emails

Buy and manage temporary / disposable email inboxes, then poll them for
messages.

```php
$pricing = $client->emails->pricing();                      // domains under the `domains` key; ->pricing('site.com')
$quote   = $client->emails->quote('example.com');

$mailbox = $client->emails->purchase('example.com', idempotencyKey: 'my-uuid');
// $mailbox->uuid / address / status / priceCents / currency

$all      = $client->emails->list();                        // ->list(includeReleased: true) to include freed
$one      = $client->emails->get($mailbox->uuid);
$messages = $client->emails->messages($mailbox->uuid, page: 1, perPage: 20);
$client->emails->markRead($mailbox->uuid, $messageId);
$client->emails->release($mailbox->uuid);                   // delete/free the address
```

## Captcha solving

Resells 2captcha, billed pay-per-use from the wallet (count-on-success).
`solve()` blocks: it submits the task, then polls honouring the API's
`retry_after` until the task is `ready`/`failed` or the timeout elapses.

```php
$result = $client->captcha->solve('recaptcha_v2', [
    'sitekey' => '6Le-...',
    'url'     => 'https://example.com/login',
], [
    'timeout_sec'     => 180,
    'idempotency_key' => 'my-uuid',
    // 'callback_url' => 'https://my.app/captcha-webhook',
]);
// $result->taskId / status / solution / priceMicroUsd
```

A `failed` task or a timeout throws `Eveses\Sdk\Exceptions\EvesesException`.

```php
$rates = $client->captcha->rates();                         // per-solve retail rates by type
$usage = $client->captcha->usage(['status' => 'ready']);    // cursor-paginated task history
```

## Cloud browser

A real Chrome in the cloud for agents and scrapers. Start one, connect any CDP
client to `websocket_url` (Playwright, Puppeteer, chrome-php), release it when
done. Billed per started minute, plus proxy traffic when you use the built-in
proxy.

```php
$session = $client->browser->start([
    'minutes'       => 10,
    'use_proxy'     => true,
    'proxy_country' => 'de',
    'record'        => true,
    // 'profile_id' => $profile['id'], 'solve_captcha', 'block_ads', 'width'/'height'
]);
echo $session['websocket_url'], "\n", $session['live_view_url'], "\n";

try {
    // ... drive it with your CDP client ...
    $client->browser->setProxy($session['id'], ['country' => 'fr', 'rotate' => true]);
} finally {
    $client->browser->release($session['id']);
}

file_put_contents('session.mp4', $client->browser->recording($session['id'])); // raw bytes; 404 until ready
```

```php
$rates    = $client->browser->rates();
$sessions = $client->browser->list();                       // your sessions (array)
$profile  = $client->browser->createProfile('shop account'); // keeps logins between sessions
$profiles = $client->browser->profiles();
$client->browser->deleteProfile($profile['id']);
```

## Search API

Live Google results as JSON: organic results, news, images and places. Billed
per request from the wallet; a request that fails upstream is not charged.

```php
$res = $client->serp->search('best vpn for travel', [
    'type'    => 'search',      // search | news | images | places
    'country' => 'us',
    'lang'    => 'en',
    'num'     => 10,
    // 'location' => 'Austin, Texas, United States', 'page' => 2, 'no_cache' => true,
]);
foreach ($res['results'] as $r) {
    echo $r['position'], ' ', $r['title'], ' ', $r['url'], "\n";
}

$rates = $client->serp->rates();   // per-type prices and cache window
$usage = $client->serp->usage(['limit' => 50]); // billed searches + today / 30-day totals
```

## Orders, pricing & quotas (aggregate)

Cross-product views for unified dashboards.

```php
// Global order history (normalized OrderView; captcha excluded → see usage())
$feed = $client->orders->list(['service' => 'proxy', 'limit' => 50]);
$one  = $client->orders->get($uuid);                        // GET /api/v1/orders/{uuid}

// All prices in one call
$prices = $client->pricing->all();                          // GET /api/v1/pricing

// Remaining prepaid balances (only products with a decrementing counter)
$quotas = $client->quotas->all();                           // GET /api/v1/quotas
```

## Trials

Check and activate free-trial access for one or more product services.

```php
$status = $client->trial->status();                         // eligibility / active services
$client->trial->subscribe(['proxies', 'web-unblocker']);    // enrol service slugs
```

## Webhook verification

Eveses signs every outbound webhook delivery with HMAC-SHA256 over
`"{$timestamp}.{$body}"`. Two headers carry the proof:

- `X-Eveses-Signature` — e.g. `sha256=abc123…`
- `X-Eveses-Timestamp` — unix seconds

Pass the **raw** request body (`file_get_contents('php://input')` or your
framework's "raw body" accessor) — not the parsed JSON. Re-encoding through
`json_decode` + `json_encode` reorders keys and breaks the signature.

```php
use Eveses\Sdk\Modules\Webhooks;

$rawBody = file_get_contents('php://input');
$ok = Webhooks::verify(
    rawBody:          $rawBody,
    signatureHeader:  $_SERVER['HTTP_X_EVESES_SIGNATURE'] ?? null,
    timestampHeader:  $_SERVER['HTTP_X_EVESES_TIMESTAMP'] ?? null,
    secret:           getenv('EVESES_WEBHOOK_SECRET'),
    toleranceSeconds: 300,
);
if (! $ok) {
    http_response_code(401);
    exit('bad signature');
}
$payload = json_decode($rawBody, true);
// handle $payload['event'] / $payload['data'] …
```

A convenience static method is also exposed on the main client class:

```php
Eveses\Sdk\Eveses::verifyWebhook($rawBody, $sigHeader, $tsHeader, $secret);
```

## Errors

All non-2xx responses throw an `Eveses\Sdk\Exceptions\EvesesException`
subclass:

| Status      | Class                                                              |
| ----------- | ------------------------------------------------------------------ |
| 401 / 403   | `EvesesAuthException`                                              |
| 429         | `EvesesRateLimitException` (after the 1 auto-retry is exhausted)   |
| anything else (400, 404, 422, 5xx, …) | `EvesesException` (status preserved)     |

```php
use Eveses\Sdk\Exceptions\EvesesAuthException;
use Eveses\Sdk\Exceptions\EvesesException;

try {
    $client->wallet->balance();
} catch (EvesesAuthException $e) {
    error_log('bad api key: ' . $e->getMessage());
} catch (EvesesException $e) {
    error_log("eveses error: status={$e->status} message={$e->getMessage()}");
}
```

The base class extends `RuntimeException`, so a generic `catch (\Throwable $e)`
will still capture every SDK-thrown error.

## API surface vs OpenAPI

Every authenticated call targets the consolidated `/api/v1/*` surface. This
SDK maps to it as follows:

| v1 route                                     | SDK call                               |
| -------------------------------------------- | -------------------------------------- |
| `POST   /api/v1/numbers/orders`              | `$client->numbers->create([...])`      |
| `GET    /api/v1/numbers/orders/{uuid}`       | `$client->numbers->get($id)`           |
| `GET    /api/v1/numbers/orders/{uuid}/sms`   | `$client->numbers->sms($id)`           |
| `POST   /api/v1/numbers/orders/{uuid}/{cancel,finish,retry,repeat,auto-renew}` | `$client->numbers->{cancel,finish,retry,repeat,autoRenew}($id)` |
| `POST   /api/v1/numbers/orders/batch`        | `$client->numbers->batch([...])`       |
| `GET    /api/v1/numbers/orders(/summary)`    | `$client->numbers->list()` / `summary()` |
| `GET    /api/v1/numbers/{countries,products,carriers,states,pricing}` | `$client->numbers->{countries,services,carriers,states,pricing}([...])` |
| `GET    /api/v1/wallet`                       | `$client->wallet->balance()`           |
| `GET    /api/v1/me`                           | `$client->account->me()`               |
| `/api/v1/proxy/*` (buy `POST /orders`)        | `$client->proxy->…`                    |
| `/api/v1/webunblocker/*` (buy `POST /orders`) | `$client->webUnblocker->…`             |
| `/api/v1/emails/*` (buy `POST /orders`)       | `$client->emails->…`                   |
| `GET    /api/v1/proxy/locations/detail`       | `$client->proxy->locationsDetail($c)`  |
| `/api/public/marketplace/{catalog,categories,filters}` | `$client->marketplace->{catalog,categories,filters}(...)` |
| `/api/v1/marketplace/{quote,buy,orders,orders/{uuid},orders/{uuid}/reveal}` | `$client->marketplace->{quote,buy,orders,order,reveal}(...)` |
| `POST   /api/v1/captcha/solve`                | `$client->captcha->solve(...)`         |
| `GET    /api/v1/captcha/{rates,usage}`        | `$client->captcha->{rates,usage}()`    |
| `/api/v1/browser/*`                           | `$client->browser->…`                  |
| `GET    /api/v1/serp/rates`, `POST /api/v1/serp/search`, `GET /api/v1/serp/usage` | `$client->serp->{rates,search,usage}(...)` |
| `GET    /api/v1/orders(/{uuid})`              | `$client->orders->list()` / `get($id)` |
| `GET    /api/v1/pricing`                      | `$client->pricing->all()`              |
| `GET    /api/v1/quotas`                       | `$client->quotas->all()`               |
| `GET    /api/v1/trial`                        | `$client->trial->status()`             |
| `POST   /api/v1/trial/subscribe`              | `$client->trial->subscribe([...])`     |
| _(webhook deliveries)_                       | `Webhooks::verify(...)`                |

## Configuration

```php
$client = new Eveses([
    'api_key'         => '…',
    'base_url'        => 'https://api.eveses.com',  // override per environment
    'timeout'         => 30,                        // seconds
    'user_agent'      => 'my-app/1.2.3',
    'default_headers' => ['X-Trace-Id' => 't1'],
    // 'transport' => fn(array $req) => [...],     // test-only HTTP hook
]);
```

## Development

```bash
composer install
vendor/bin/phpunit
```

The test suite uses a tiny callable transport hook for HTTP — no Guzzle,
no Mockery, no networking. See `tests/EvesesTest.php`.

## Changelog

### 0.9.1

Current version: **0.9.1**.

- Fixed: `$client->numbers->batch()` sends the fields the API expects.

### 0.9.0

- New: `$client->serp->usage()` — billed searches, newest first, with request counts and
  spend for today and the last 30 days.

### 0.8.0

- New: cloud browser module (`$client->browser`), a real Chrome in the cloud
  you drive over CDP, with proxy, recording and profiles.
- New: Search API module (`$client->serp`), live Google results as JSON.

### 0.7.3

- New: `$client->proxy->endpoints()` returns the white-label connection
  endpoints (regional subdomains, HTTP/SOCKS5 ports).
- New: `$client->proxy->quotas()` returns the remaining prepaid proxy balances.
- New: `$client->account->loyalty()` returns the loyalty tier and weekly-spend
  status.

### 0.7.0 – 0.7.2

Billing module; default base URL is `https://api.eveses.com`;
`Eveses::VERSION` and the `User-Agent` follow the package version. See
`CHANGELOG.md`.

### 0.6.0

- **Per-IP proxy orders can now carry paid options.** `quote` and `purchase`
  accept `extra_requirements` — a map of upstream question id to the buyer's
  answer, for a city, a subnet, an ISP, or multi-device access. The SDKs
  previously built the request from a fixed field list and dropped anything
  else silently: you could pass the options, get no error, and receive a plain
  address.
- These answers **move the price**, often steeply. Measured on one US ISP
  address: $2.00 plain, $5.00 with three-device access, $5.60 with a location
  request on top. Quote with exactly the answers you intend to buy with, or you
  will be shown one price and charged another.
- A free-text answer is a **request, not a reservation**. An order that cannot
  be filled is cancelled and refunded, so the risk is not the buyer's.
- `purchase` also takes optional `extra_requirement_labels`, stored on the
  order so it reads "Multi-device access: 3 Devices" rather than "9: 4".

### 0.5.2

- **The `numbers` namespace now actually exists in the code.** It has been
  documented here since 0.4.0 as the merge of `activations` + `catalog`, but
  the released packages still shipped the old split modules — following this
  README produced a compile/attribute error. The code now matches what this
  document has been promising: `numbers`, plus `me`, `orders`, `pricing` and
  `quotas`. All four SDKs expose the identical surface.
- If you are upgrading from a release where `activations`/`catalog` worked,
  those names are gone: `activations.create` → `numbers.create`, and the
  catalog lookups move under `numbers` as well.

### 0.5.1

- Docs: added a Marketplace usage section to the README; patch release.

### 0.5.0

- **New `marketplace` module** — browse and buy normalized digital goods
  (e.g. accounts) while the upstream provider stays hidden. Browse:
  `catalog`, `categories`, `filters` (public discovery); purchase: `quote`,
  `buy`, `orders`, `order`, `reveal`. The public catalog supports attribute
  filters (`country` / `origin` / `format` / `twofa`) and `group_by` =
  `country` | `attributes` (same-type products collapse into groups with
  `prices_cents` variants).
- **New `proxy->locationsDetail($country, $type)`** — per-country
  residential state/city/ISP geo drill-down
  (`GET /api/v1/proxy/locations/detail`).
- **Default user-agent bumped to `eveses-php/0.5.0`.**

### 0.4.0

- **Repointed the whole SDK to the `/api/v1/*` surface.** Every authenticated
  request path moved off `/api/account/*` onto the consolidated v1 routes.
- **New `numbers` module** — merges the old `activations` + `catalog`
  modules into one. Orders: `create`, `get`, `sms`, `cancel`, `finish`,
  `retry`, `repeat`, `autoRenew`, `batch`, `list`, `summary` under
  `/api/v1/numbers/orders`; catalog: `countries`, `services` (`products`),
  `carriers`, `states`, `pricing` under `/api/v1/numbers/*`.
- **`proxy`** now hits `/api/v1/proxy/*` — buy via `POST /orders`, list
  `/orders`, show `/orders/{uuid}`, extend/`autoRenew` under
  `/orders/{uuid}`, plus `pricing`, `quote`, `locations`, `usage`, `trial`,
  `resetSessions`, and subscription lifecycle. (`packages`, `endpoints`,
  `catalog` removed → `pricing`.)
- **`webUnblocker`** now hits `/api/v1/webunblocker/*` (de-hyphenated) — buy
  via `POST /orders`, list `/orders`, `pricing` (was `packages`), plus
  `quote`, `trial`, subscription lifecycle.
- **`emails`** now hits `/api/v1/emails/*` — buy via `POST /orders`, list
  `/orders`, `pricing` (domains under the `domains` key; was `domains`),
  inbox routes unchanged in shape.
- **`captcha`** keeps `solve`/result and gains `rates()` and `usage()`
  (`GET /api/v1/captcha/usage`).
- **New `orders` module** — global cross-product order history
  (`GET /api/v1/orders(/{uuid})`).
- **New `pricing` module** — all prices in one call (`GET /api/v1/pricing`).
- **New `quotas` module** — remaining prepaid balances
  (`GET /api/v1/quotas`).
- **New `account` module** — `me()` now exposes `abilities` + `features`
  (`GET /api/v1/me`).
- **`wallet`** and **`trial`** repointed to `/api/v1/*`.
- **Removed the `fingerprints` module** — the product is gone.

### 0.3.0

- **New `proxy` module** — residential (per-GB) and static (per-IP) proxies:
  `packages`, `endpoints`, `catalog`, `locations`, `quote`, `purchase`,
  `list`, `extend`, `autoRenew`, `resetSessions`, `usage`, `trial`, and
  residential subscription `pause`/`resume`/`cancel`. Replaces the old
  `proxies` module.
- **New `webUnblocker` module** — request-based access with `packages`,
  `quote`, `purchase`, `trial`, `access`, and subscription
  `pause`/`resume`/`cancel`.
- **New `emails` module** — temporary inboxes: `domains`, `quote`,
  `purchase`, `list`, `get`, `messages`, `markRead`, `release`.
- **New `captcha` module** — blocking `solve()` that resells 2captcha,
  submitting a task and polling `retry_after` until `ready`/`failed`.
- **New `fingerprints` module** — synchronous `generate()` / `random()`
  over the 2captcha Fingerprint API.
- **New `trial` module** — `status()` and `subscribe()` for free-trial
  service enrolment.

### 0.2.0

- Activations, wallet, catalog (countries / services / pricing), and
  webhook signature verification.

## License

MIT
