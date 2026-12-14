<?php

declare(strict_types=1);

namespace Eveses\Sdk\Modules;

use Eveses\Sdk\Http\Client;

/**
 * Cloud browser namespace — a real Chrome in the cloud for agents and
 * scrapers. Start one, connect any CDP client (Playwright, Puppeteer,
 * chrome-php) to ``websocket_url``, release it when done. Billed per started
 * minute from the wallet, plus proxy traffic when the built-in proxy is used.
 * Hits ``/api/v1/browser/*``.
 */
final class Browser
{
    public function __construct(private readonly Client $http) {}

    /**
     * Cloud browser prices and limits.
     *
     * @return array<string,mixed>
     */
    public function rates(): array
    {
        return (array) $this->http->request('GET', '/api/v1/browser/rates');
    }

    /**
     * Start a browser. Only the keys you set are sent. Returns the session
     * with ``id``, ``status``, ``websocket_url`` and ``live_view_url``.
     *
     * @param  array{
     *     minutes?: int,
     *     use_proxy?: bool,
     *     proxy_country?: string,
     *     proxy_mb_limit?: int,
     *     proxy_url?: string,
     *     solve_captcha?: bool,
     *     block_ads?: bool,
     *     profile_id?: string,
     *     record?: bool,
     *     width?: int,
     *     height?: int,
     * }  $opts
     * @return array<string,mixed>
     */
    public function start(array $opts = []): array
    {
        $body = [];
        foreach (['minutes', 'proxy_mb_limit', 'width', 'height'] as $k) {
            if (isset($opts[$k])) {
                $body[$k] = (int) $opts[$k];
            }
        }
        foreach (['proxy_country', 'proxy_url', 'profile_id'] as $k) {
            if (isset($opts[$k])) {
                $body[$k] = (string) $opts[$k];
            }
        }
        foreach (['use_proxy', 'solve_captcha', 'block_ads', 'record'] as $k) {
            if (isset($opts[$k])) {
                $body[$k] = (bool) $opts[$k];
            }
        }

        return (array) $this->http->request('POST', '/api/v1/browser/sessions', null, $body ?: null);
    }

    /**
     * Your browser sessions, newest first (up to 100).
     *
     * @return list<array<string,mixed>>
     */
    public function list(): array
    {
        $res = (array) $this->http->request('GET', '/api/v1/browser/sessions');

        return array_values((array) ($res['sessions'] ?? []));
    }

    /**
     * Stop a browser now and bill the minutes used. Releasing twice is harmless.
     *
     * @return array<string,mixed>
     */
    public function release(string $id): array
    {
        return (array) $this->http->request('POST', '/api/v1/browser/sessions/'.rawurlencode($id).'/release');
    }

    /**
     * Change a running browser's proxy without restarting it: another exit
     * country, a fresh IP, or no proxy.
     *
     * @param  array{country?:string, rotate?:bool, off?:bool, proxy_mb_limit?:int}  $opts
     * @return array<string,mixed>
     */
    public function setProxy(string $id, array $opts = []): array
    {
        $body = [];
        if (isset($opts['country'])) {
            $body['country'] = (string) $opts['country'];
        }
        foreach (['rotate', 'off'] as $k) {
            if (isset($opts[$k])) {
                $body[$k] = (bool) $opts[$k];
            }
        }
        if (isset($opts['proxy_mb_limit'])) {
            $body['proxy_mb_limit'] = (int) $opts['proxy_mb_limit'];
        }

        return (array) $this->http->request(
            'POST',
            '/api/v1/browser/sessions/'.rawurlencode($id).'/proxy',
            null,
            $body ?: null,
        );
    }

    /**
     * The video of a session started with ``record: true``, as raw MP4 bytes.
     * It is ready shortly after the session ends; until then the API answers
     * 404 and this throws ``EvesesException`` (retry after a short wait).
     */
    public function recording(string $id): string
    {
        $res = $this->http->request(
            'GET',
            '/api/v1/browser/sessions/'.rawurlencode($id).'/recording',
            null,
            null,
            ['Accept' => 'video/mp4'],
        );

        return is_string($res) ? $res : '';
    }

    /**
     * Saved browser profiles (logins, cookies, local storage).
     *
     * @return list<array<string,mixed>>
     */
    public function profiles(): array
    {
        $res = (array) $this->http->request('GET', '/api/v1/browser/profiles');

        return array_values((array) ($res['profiles'] ?? []));
    }

    /**
     * Create a profile; pass its id as ``profile_id`` to ``start()``. Free.
     *
     * @return array<string,mixed>
     */
    public function createProfile(string $name): array
    {
        return (array) $this->http->request('POST', '/api/v1/browser/profiles', null, ['name' => $name]);
    }

    /**
     * Delete a profile for good. Returns ``['deleted' => true]``.
     *
     * @return array<string,mixed>
     */
    public function deleteProfile(string $id): array
    {
        return (array) $this->http->request('DELETE', '/api/v1/browser/profiles/'.rawurlencode($id));
    }
}
