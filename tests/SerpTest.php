<?php

declare(strict_types=1);

namespace Eveses\Sdk\Tests;

use Eveses\Sdk\Eveses;
use PHPUnit\Framework\TestCase;

/** Unit tests for the Search API module. Fake transport, no network. */
final class SerpTest extends TestCase
{
    public function test_usage_sends_filters_and_returns_body(): void
    {
        $calls = new \ArrayObject;
        $client = new Eveses([
            'api_key' => 'k',
            'base_url' => 'https://x.test',
            'transport' => function (array $req) use ($calls): array {
                $calls->append($req);

                return ['status' => 200, 'headers' => ['Content-Type' => 'application/json'], 'body' => (string) json_encode([
                    'data' => [['id' => 'r1', 'type' => 'images', 'units' => 1, 'cached' => true, 'cost_micro_usd' => 1500]],
                    'summary' => ['today' => ['requests' => 1, 'cost_micro_usd' => 1500], 'last_30_days' => ['requests' => 1, 'cost_micro_usd' => 1500]],
                    'meta' => ['next_cursor' => null, 'has_more' => false, 'unbilled_micro_usd' => 1500],
                ])];
            },
        ]);

        $res = $client->serp->usage(['type' => 'images', 'limit' => 5]);

        $this->assertSame('GET', $calls[0]['method']);
        $this->assertStringStartsWith('https://x.test/api/v1/serp/usage?', $calls[0]['url']);
        $this->assertStringContainsString('type=images', $calls[0]['url']);
        $this->assertStringContainsString('limit=5', $calls[0]['url']);
        $this->assertStringNotContainsString('cursor', $calls[0]['url']);
        $this->assertSame('r1', $res['data'][0]['id']);
        $this->assertSame(1500, $res['summary']['today']['cost_micro_usd']);
    }
}
