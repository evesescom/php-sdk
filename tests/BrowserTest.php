<?php

declare(strict_types=1);

namespace Eveses\Sdk\Tests;

use Eveses\Sdk\Eveses;
use Eveses\Sdk\Exceptions\EvesesException;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the browser and serp modules. Injects a fake transport (no network).
 */
final class BrowserTest extends TestCase
{
    /**
     * @param  list<array{status:int, body?:mixed, headers?:array<string,string>}>  $responses
     * @return array{0: Eveses, 1: \ArrayObject<int,array<string,mixed>>}
     */
    private function client(array $responses): array
    {
        /** @var \ArrayObject<int,array<string,mixed>> $calls */
        $calls = new \ArrayObject;
        $queue = $responses;
        $transport = function (array $req) use ($calls, &$queue): array {
            $calls->append($req);
            if ($queue === []) {
                throw new \RuntimeException('fake transport: no more responses queued');
            }
            $next = array_shift($queue);
            $body = '';
            if (array_key_exists('body', $next) && $next['body'] !== null) {
                $body = is_string($next['body']) ? $next['body'] : (string) json_encode($next['body']);
            }

            return [
                'status' => (int) $next['status'],
                'headers' => array_merge(['Content-Type' => 'application/json'], $next['headers'] ?? []),
                'body' => $body,
            ];
        };

        return [new Eveses(['api_key' => 'k', 'base_url' => 'https://x.test', 'transport' => $transport]), $calls];
    }

    public function test_rates(): void
    {
        [$client, $calls] = $this->client([['status' => 200, 'body' => ['max_minutes' => 240]]]);

        $this->assertSame(240, $client->browser->rates()['max_minutes']);
        $this->assertSame('GET', $calls[0]['method']);
        $this->assertSame('https://x.test/api/v1/browser/rates', $calls[0]['url']);
    }

    public function test_start_sends_only_set_keys(): void
    {
        [$client, $calls] = $this->client([
            ['status' => 201, 'body' => ['id' => 's1', 'websocket_url' => 'wss://w', 'live_view_url' => 'https://l']],
        ]);

        $s = $client->browser->start(['use_proxy' => true, 'proxy_country' => 'de', 'record' => true, 'block_ads' => false]);

        $this->assertSame('wss://w', $s['websocket_url']);
        $this->assertSame('POST', $calls[0]['method']);
        $this->assertSame('https://x.test/api/v1/browser/sessions', $calls[0]['url']);
        $this->assertEquals(
            ['use_proxy' => true, 'proxy_country' => 'de', 'record' => true, 'block_ads' => false],
            json_decode((string) $calls[0]['body'], true),
        );
    }

    public function test_start_without_options_sends_no_body(): void
    {
        [$client, $calls] = $this->client([['status' => 201, 'body' => ['id' => 's1']]]);

        $client->browser->start();

        $this->assertNull($calls[0]['body']);
    }

    public function test_list_unwraps_sessions(): void
    {
        [$client, $calls] = $this->client([['status' => 200, 'body' => ['sessions' => [['id' => 'a'], ['id' => 'b']]]]]);

        $rows = $client->browser->list();

        $this->assertSame(['a', 'b'], array_column($rows, 'id'));
        $this->assertSame('https://x.test/api/v1/browser/sessions', $calls[0]['url']);
    }

    public function test_release_path_is_encoded(): void
    {
        [$client, $calls] = $this->client([['status' => 200, 'body' => ['id' => 'a/b', 'status' => 'released']]]);

        $res = $client->browser->release('a/b');

        $this->assertSame('released', $res['status']);
        $this->assertSame('POST', $calls[0]['method']);
        $this->assertSame('https://x.test/api/v1/browser/sessions/a%2Fb/release', $calls[0]['url']);
    }

    public function test_set_proxy_body(): void
    {
        [$client, $calls] = $this->client([['status' => 200, 'body' => ['country' => 'fr', 'exit_ip' => '1.2.3.4']]]);

        $res = $client->browser->setProxy('s1', ['country' => 'fr', 'rotate' => true]);

        $this->assertSame('1.2.3.4', $res['exit_ip']);
        $this->assertSame('https://x.test/api/v1/browser/sessions/s1/proxy', $calls[0]['url']);
        $this->assertSame(['country' => 'fr', 'rotate' => true], json_decode((string) $calls[0]['body'], true));
    }

    public function test_recording_returns_raw_bytes(): void
    {
        $bytes = "\x00\x00\x00\x18ftypmp42\xff\xfe\x00binary";
        [$client, $calls] = $this->client([
            ['status' => 200, 'body' => $bytes, 'headers' => ['Content-Type' => 'video/mp4']],
        ]);

        $this->assertSame($bytes, $client->browser->recording('s1'));
        $this->assertSame('https://x.test/api/v1/browser/sessions/s1/recording', $calls[0]['url']);
        $this->assertSame('video/mp4', $calls[0]['headers']['Accept']);
    }

    public function test_recording_not_ready_throws_404(): void
    {
        [$client] = $this->client([['status' => 404, 'body' => ['message' => 'No recording for this session yet']]]);

        try {
            $client->browser->recording('s1');
            $this->fail('expected exception');
        } catch (EvesesException $e) {
            $this->assertSame(404, $e->status);
        }
    }

    public function test_profiles_crud(): void
    {
        [$client, $calls] = $this->client([
            ['status' => 200, 'body' => ['profiles' => [['id' => 'p1', 'name' => 'shop']]]],
            ['status' => 201, 'body' => ['id' => 'p2', 'name' => 'new']],
            ['status' => 200, 'body' => ['deleted' => true]],
        ]);

        $this->assertSame('p1', $client->browser->profiles()[0]['id']);
        $this->assertSame('p2', $client->browser->createProfile('new')['id']);
        $this->assertTrue($client->browser->deleteProfile('p2')['deleted']);

        $this->assertSame('https://x.test/api/v1/browser/profiles', $calls[0]['url']);
        $this->assertSame(['name' => 'new'], json_decode((string) $calls[1]['body'], true));
        $this->assertSame('DELETE', $calls[2]['method']);
        $this->assertSame('https://x.test/api/v1/browser/profiles/p2', $calls[2]['url']);
    }

    public function test_serp_search_body(): void
    {
        [$client, $calls] = $this->client([
            ['status' => 200, 'body' => ['id' => 'r1', 'results' => [['position' => 1, 'title' => 'T']]]],
        ]);

        $res = $client->serp->search('best vpn', ['type' => 'news', 'country' => 'us', 'num' => 20, 'no_cache' => true]);

        $this->assertSame('T', $res['results'][0]['title']);
        $this->assertSame('POST', $calls[0]['method']);
        $this->assertSame('https://x.test/api/v1/serp/search', $calls[0]['url']);
        $this->assertSame(
            ['q' => 'best vpn', 'type' => 'news', 'country' => 'us', 'num' => 20, 'no_cache' => true],
            json_decode((string) $calls[0]['body'], true),
        );
    }

    public function test_serp_rates(): void
    {
        [$client, $calls] = $this->client([['status' => 200, 'body' => ['cache_seconds' => 3600]]]);

        $this->assertSame(3600, $client->serp->rates()['cache_seconds']);
        $this->assertSame('https://x.test/api/v1/serp/rates', $calls[0]['url']);
    }
}
