<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Scalar validation shared by the four block discovery record shapes. */
final class BlockDiscoveryFields
{
    /** @param array<array-key, mixed> $data */
    public static function integer(array $data, string $field): ?int
    {
        if (! array_key_exists($field, $data)) {
            return null;
        }
        if (! is_int($data[$field])) {
            throw self::invalid();
        }
        return $data[$field];
    }

    /** @param array<array-key, mixed> $data */
    public static function number(array $data, string $field): int|float|null
    {
        if (! array_key_exists($field, $data)) {
            return null;
        }
        if (! is_int($data[$field]) && ! is_float($data[$field])) {
            throw self::invalid();
        }
        return $data[$field];
    }

    public static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid block discovery data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
