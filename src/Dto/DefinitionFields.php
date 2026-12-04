<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Shared validation for read-only WordPress definition records. */
final class DefinitionFields
{
    public static function routeSlug(string $slug): string
    {
        if (preg_match('/^[a-z0-9_-]+$/D', $slug) !== 1) {
            throw new WordPressSdkException('Invalid definition key.', sdkCode: 'wordpresssdk.request.invalid');
        }
        return $slug;
    }

    /** @return array<array-key, mixed> */
    public static function record(ApiResponse $response): array
    {
        $data = $response->data;
        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            throw self::invalid();
        }
        return $data;
    }

    /** @param array<array-key, mixed> $data */
    public static function slug(array $data, ?string $expected = null): string
    {
        $slug = $data['slug'] ?? null;
        if (! is_string($slug) || $slug === '' || ($expected !== null && $slug !== $expected)) {
            throw self::invalid();
        }
        return $slug;
    }

    /** @param array<array-key, mixed> $data */
    public static function text(array $data, string $field): ?string
    {
        if (! array_key_exists($field, $data)) {
            return null;
        }
        if (! is_string($data[$field])) {
            throw self::invalid();
        }
        return $data[$field];
    }

    /** @param array<array-key, mixed> $data */
    public static function flag(array $data, string $field): ?bool
    {
        if (! array_key_exists($field, $data)) {
            return null;
        }
        if (! is_bool($data[$field])) {
            throw self::invalid();
        }
        return $data[$field];
    }

    /** @param array<array-key, mixed> $data
     *  @return array<string, mixed>|null
     */
    public static function map(array $data, string $field): ?array
    {
        if (! array_key_exists($field, $data)) {
            return null;
        }
        $value = $data[$field];
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw self::invalid();
        }
        $map = [];
        foreach ($value as $key => $item) {
            if (! is_string($key)) {
                throw self::invalid();
            }
            $map[$key] = $item;
        }
        return $map;
    }

    /** @param array<array-key, mixed> $data
     *  @param list<string> $known
     *  @return array<string, mixed>
     */
    public static function additional(array $data, array $known): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if (! is_string($key)) {
                throw self::invalid();
            }
            if (! in_array($key, $known, true)) {
                $result[$key] = $value;
            }
        }
        return $result;
    }

    /** @param array<array-key, mixed> $data
     *  @return list<string>|null
     */
    public static function strings(array $data, string $field): ?array
    {
        if (! array_key_exists($field, $data)) {
            return null;
        }
        $value = $data[$field];
        if (! is_array($value) || ! array_is_list($value)) {
            throw self::invalid();
        }
        foreach ($value as $item) {
            if (! is_string($item)) {
                throw self::invalid();
            }
        }
        return $value;
    }

    public static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid definition data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
