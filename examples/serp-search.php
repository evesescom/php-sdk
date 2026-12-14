<?php

declare(strict_types=1);

/**
 * serp-search.php — Live Google results as JSON with the Search API.
 *
 * Run me
 * ------
 *   cd sdk/php
 *   composer install
 *   export EVESES_API_KEY=sk_live_xxx
 *   php examples/serp-search.php "best vpn for travel"
 *
 * What it does
 * ------------
 *   1. Prints per-request prices from `serp->rates()`.
 *   2. Runs one search and prints position, title and URL of each result.
 *
 * Notes
 * -----
 *   - `type` is `search` (default), `news`, `images` or `places`.
 *   - Other options: `country`, `lang`, `location`, `num` (1-100), `page`,
 *     `no_cache`. Asking for more than 10 results costs more than one unit.
 *   - Billed per request from the wallet; a failed request is not charged.
 */

use Eveses\Sdk\Eveses;

require_once __DIR__.'/../vendor/autoload.php';

$apiKey = getenv('EVESES_API_KEY');
if (! is_string($apiKey) || $apiKey === '') {
    fwrite(STDERR, "Set EVESES_API_KEY first.\n");
    exit(1);
}

$client = new Eveses(['api_key' => $apiKey]);

$rates = $client->serp->rates();
echo 'Search costs '.($rates['prices_micro_usd']['search'] ?? '?')." micro-USD per request\n\n";

$q = $argv[1] ?? 'best vpn for travel';
$res = $client->serp->search($q, ['country' => 'us', 'lang' => 'en', 'num' => 10]);

echo "Results for \"{$q}\" (cached: ".($res['cached'] ? 'yes' : 'no').")\n";
foreach ($res['results'] ?? [] as $r) {
    echo sprintf("%2d. %s\n    %s\n", $r['position'] ?? 0, $r['title'] ?? '', $r['url'] ?? '');
}
