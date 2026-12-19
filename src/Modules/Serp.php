<?php

declare(strict_types=1);

namespace Eveses\Sdk\Modules;

use Eveses\Sdk\Http\Client;

/**
 * Search API namespace — live Google results as JSON (organic, news, images,
 * places), billed per request from the wallet; a request that fails upstream
 * is not charged. Hits ``/api/v1/serp/*``.
 */
final class Serp
{
    public function __construct(private readonly Client $http) {}

    /**
     * Per-request prices by result type, plus cache window.
     *
     * @return array<string,mixed>
     */
    public function rates(): array
    {
        return (array) $this->http->request('GET', '/api/v1/serp/rates');
    }

    /**
     * Run a search. ``type`` is ``search`` (default), ``news``, ``images`` or
     * ``places``. Only the keys you set are sent.
     *
     * @param  array{type?:string, country?:string, lang?:string, location?:string, num?:int, page?:int, no_cache?:bool}  $opts
     * @return array<string,mixed>
     */
    public function search(string $q, array $opts = []): array
    {
        $body = ['q' => $q];
        foreach (['type', 'country', 'lang', 'location'] as $k) {
            if (isset($opts[$k])) {
                $body[$k] = (string) $opts[$k];
            }
        }
        foreach (['num', 'page'] as $k) {
            if (isset($opts[$k])) {
                $body[$k] = (int) $opts[$k];
            }
        }
        if (isset($opts['no_cache'])) {
            $body['no_cache'] = (bool) $opts['no_cache'];
        }

        return (array) $this->http->request('POST', '/api/v1/serp/search', null, $body);
    }

    /**
     * Billed searches, newest first (``data``), with request counts and spend
     * for today and the last 30 days (``summary``). Page with
     * ``meta.next_cursor``. The query text is not stored, so it is not listed.
     *
     * @param  array{type?:string, cursor?:string, limit?:int}  $opts
     * @return array<string,mixed>
     */
    public function usage(array $opts = []): array
    {
        $query = [];
        foreach (['type', 'cursor'] as $k) {
            if (isset($opts[$k]) && (string) $opts[$k] !== '') {
                $query[$k] = (string) $opts[$k];
            }
        }
        if (isset($opts['limit'])) {
            $query['limit'] = (int) $opts['limit'];
        }

        return (array) $this->http->request('GET', '/api/v1/serp/usage', $query ?: null);
    }
}
