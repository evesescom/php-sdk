<?php

declare(strict_types=1);

/**
 * cloud-browser.php — Start a cloud Chrome, record it, and clean up.
 *
 * Run me
 * ------
 *   cd sdk/php
 *   composer install
 *   export EVESES_API_KEY=sk_live_xxx
 *   php examples/cloud-browser.php
 *
 * What it does
 * ------------
 *   1. Starts a browser behind the residential proxy, exiting in Germany,
 *      with video recording on.
 *   2. Prints `websocket_url` (CDP) and `live_view_url` (watch it in a tab).
 *   3. Waits briefly, then releases the browser in `finally` so you are
 *      billed only for the minutes you used.
 *   4. Downloads the recording to a file (it appears shortly after release,
 *      so a 404 is retried a few times).
 *   5. Profiles: create one, start a browser with `profile_id` (logins and
 *      cookies persist between sessions), delete it.
 *
 * Connecting a client
 * -------------------
 *   `websocket_url` speaks the Chrome DevTools Protocol, so any CDP client
 *   works. Drive it from PHP with chrome-php/chrome
 *   (`BrowserFactory::connectToBrowser($session['websocket_url'])`), or hand
 *   the URL to a Node or Python worker (Playwright `chromium.connectOverCDP`,
 *   Puppeteer `puppeteer.connect({browserWSEndpoint})`). This example adds no
 *   dependencies, so it only prints the URLs and waits; open the live view to
 *   see the browser.
 *
 * Notes
 * -----
 *   - Billed per started minute, plus proxy traffic when `use_proxy` is on.
 *   - `proxy_mb_limit` caps proxy traffic for the session.
 *   - Switch the exit country mid-session with `$client->browser->setProxy()`.
 */

use Eveses\Sdk\Eveses;
use Eveses\Sdk\Exceptions\EvesesException;

require_once __DIR__.'/../vendor/autoload.php';

$apiKey = getenv('EVESES_API_KEY');
if (! is_string($apiKey) || $apiKey === '') {
    fwrite(STDERR, "Set EVESES_API_KEY first.\n");
    exit(1);
}

$client = new Eveses(['api_key' => $apiKey]);

// -- 1. Browser with residential proxy (DE) and recording -------------------
$session = $client->browser->start([
    'minutes' => 5,
    'use_proxy' => true,
    'proxy_country' => 'de',
    'proxy_mb_limit' => 50,
    'record' => true,
]);
$id = (string) $session['id'];

try {
    echo "Browser {$id} is {$session['status']}\n";
    echo "CDP websocket: {$session['websocket_url']}\n";
    echo "Live view:     {$session['live_view_url']}\n";

    // Your CDP client does its work here. We just give you time to look.
    sleep(20);
} finally {
    $done = $client->browser->release($id);
    echo "Released: {$done['minutes_billed']} minute(s) billed\n";
}

// -- 2. Download the recording (ready shortly after release) ----------------
$file = sys_get_temp_dir().'/browser-'.$id.'.mp4';
for ($attempt = 1; $attempt <= 6; $attempt++) {
    try {
        file_put_contents($file, $client->browser->recording($id));
        echo "Recording saved to {$file}\n";
        break;
    } catch (EvesesException $e) {
        if ($e->status !== 404 || $attempt === 6) {
            throw $e;
        }
        sleep(5);
    }
}

// -- 3. Profiles: keep logins between sessions -------------------------------
$profile = $client->browser->createProfile('example profile');
try {
    $withProfile = $client->browser->start(['minutes' => 1, 'profile_id' => $profile['id']]);
    echo "Started {$withProfile['id']} with profile {$profile['name']}\n";
    $client->browser->release((string) $withProfile['id']);
} finally {
    $client->browser->deleteProfile((string) $profile['id']);
    echo "Profile deleted\n";
}
