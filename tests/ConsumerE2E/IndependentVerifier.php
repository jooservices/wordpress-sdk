<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\ConsumerE2E;

use RuntimeException;

final class IndependentVerifier
{
    /** @return array<array-key, mixed> */
    public static function readPost(string $siteUrl, string $user, string $password, int $postId): array
    {
        $handle = curl_init($siteUrl . '/wp-json/wp/v2/posts/' . $postId . '?context=edit');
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
}
