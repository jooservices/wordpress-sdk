<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\ConsumerE2E;

use RuntimeException;

final class IndependentVerifier
{
    /** @return array<array-key, mixed> */
    public static function readPost(string $siteUrl, string $user, string $password, int $postId): array
    {
        return self::readResource($siteUrl, $user, $password, 'posts', $postId);
    }

    /**
     * @param array<string, mixed> $query
     * @return array<array-key, mixed>
     */
    public static function readResource(
        string $siteUrl,
        string $user,
        string $password,
        string $resource,
        int $id,
        array $query = ['context' => 'edit'],
    ): array {
        self::assertContentResource($resource);
        return self::readContentRoute($siteUrl, $user, $password, 'wp/v2/' . $resource, $id, $query);
    }

    /**
     * @param array<string, mixed> $query
     * @return array<array-key, mixed>
     */
    public static function readContentRoute(
        string $siteUrl,
        string $user,
        string $password,
        string $route,
        int $id,
        array $query = ['context' => 'edit'],
    ): array {
        self::assertRelativeRoute($route);
        $root = self::restRoot($siteUrl);
        $parameters = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $url = $root . $route . '/' . $id;
        if ($parameters !== '') {
            $url .= (str_contains($root, '?') ? '&' : '?') . $parameters;
        }
        [$status, $body] = self::get($url, $user, $password);
        if ($status !== 200) {
            throw new RuntimeException('Independent REST verifier could not read content.');
        }

        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw new RuntimeException('Independent REST verifier received an invalid payload.');
        }

        return $decoded;
    }

    /** @return list<array<array-key, mixed>> */
    public static function listResources(
        string $siteUrl,
        string $user,
        string $password,
        string $resource,
        int $id,
    ): array {
        return self::listFilteredResources($siteUrl, $user, $password, $resource, [
            'context' => 'edit',
            'include' => [$id],
        ]);
    }

    /**
     * @param array<string, mixed> $query
     * @return list<array<array-key, mixed>>
     */
    public static function listFilteredResources(
        string $siteUrl,
        string $user,
        string $password,
        string $resource,
        array $query,
    ): array {
        self::assertContentResource($resource);
        $root = self::restRoot($siteUrl);
        $parameters = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $url = $root . 'wp/v2/' . $resource . (str_contains($root, '?') ? '&' : '?') . $parameters;
        [$status, $body] = self::get($url, $user, $password);
        if ($status !== 200) {
            throw new RuntimeException('Independent REST verifier could not list content.');
        }
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($decoded) || ! array_is_list($decoded)) {
            throw new RuntimeException('Independent REST verifier received an invalid collection.');
        }

        $items = [];
        foreach ($decoded as $item) {
            if (! is_array($item)) {
                throw new RuntimeException('Independent REST verifier received an invalid collection item.');
            }
            $items[] = $item;
        }

        return $items;
    }

    public static function resourceStatus(
        string $siteUrl,
        string $user,
        string $password,
        string $resource,
        int $id,
    ): int {
        self::assertContentResource($resource);
        return self::contentRouteStatus($siteUrl, $user, $password, 'wp/v2/' . $resource, $id);
    }

    public static function contentRouteStatus(
        string $siteUrl,
        string $user,
        string $password,
        string $route,
        int $id,
    ): int {
        self::assertRelativeRoute($route);
        $root = self::restRoot($siteUrl);
        [$status] = self::get($root . $route . '/' . $id, $user, $password);

        return $status;
    }

    private static function assertRelativeRoute(string $route): void
    {
        if (preg_match('~^[a-zA-Z0-9_./-]+$~', $route) !== 1 || str_contains($route, '..')) {
            throw new RuntimeException('Independent verifier received an invalid relative REST route.');
        }
    }

    public static function readPublicHtml(string $siteUrl, string $link): string
    {
        $site = parse_url($siteUrl);
        $target = parse_url($link);
        if (
            $site === false || $target === false
            || ($site['scheme'] ?? null) !== ($target['scheme'] ?? null)
            || ($site['host'] ?? null) !== ($target['host'] ?? null)
            || ($site['port'] ?? null) !== ($target['port'] ?? null)
        ) {
            throw new RuntimeException('Public verifier URL must use the disposable site origin.');
        }
        $handle = curl_init($link);
        if ($handle === false) {
            throw new RuntimeException('Could not initialize independent public verifier.');
        }
        curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        if (! is_string($body) || $status !== 200) {
            throw new RuntimeException('Independent public verifier could not read the page.');
        }

        return $body;
    }

    private static function restRoot(string $siteUrl): string
    {
        $handle = curl_init($siteUrl);
        if ($handle === false) {
            throw new RuntimeException('Could not initialize independent REST discovery.');
        }

        curl_setopt_array($handle, [
            CURLOPT_NOBODY => true,
            CURLOPT_HEADER => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]);
        $headers = curl_exec($handle);
        if (! is_string($headers)) {
            throw new RuntimeException('Independent REST discovery failed.');
        }

        if (preg_match('~<([^>]+)>\s*;\s*rel="?https://api\.w\.org/"?~i', $headers, $match) !== 1) {
            throw new RuntimeException('WordPress did not advertise an independent REST root.');
        }

        return $match[1];
    }

    private static function assertContentResource(string $resource): void
    {
        if (! in_array($resource, ['posts', 'pages', 'media'], true)) {
            throw new RuntimeException('Unsupported independent verifier resource.');
        }
    }

    /** @return array{int, string} */
    private static function get(string $url, string $user, string $password): array
    {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException('Could not initialize independent REST verifier.');
        }
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_USERPWD => $user . ':' . $password,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        if (! is_string($body)) {
            throw new RuntimeException('Independent REST verifier request failed.');
        }

        return [$status, $body];
    }
}
