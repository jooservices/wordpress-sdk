<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\ConsumerE2E;

use RuntimeException;

final class IndependentVerifier
{
    /** @return array<array-key, mixed> */
    public static function readPost(string $siteUrl, string $user, string $password, int $postId): array
    {
        $root = self::restRoot($siteUrl);
        $url = $root . 'wp/v2/posts/' . $postId . (str_contains($root, '?') ? '&' : '?') . 'context=edit';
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
        if (! is_string($body) || $status !== 200) {
            throw new RuntimeException('Independent REST verifier could not read the post.');
        }

        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw new RuntimeException('Independent REST verifier received an invalid payload.');
        }

        return $decoded;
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
}
