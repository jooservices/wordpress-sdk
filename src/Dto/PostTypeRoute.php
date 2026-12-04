<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** A WordPress-advertised content route, never derived from the type name. */
final class PostTypeRoute extends Dto
{
    private function __construct(
        public readonly string $slug,
        public readonly string $namespace,
        public readonly string $base,
        public readonly string $route,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data, string $expectedSlug): self
    {
        $slug = $data['slug'] ?? null;
        $namespace = $data['rest_namespace'] ?? null;
        $base = $data['rest_base'] ?? null;
        if ($slug !== $expectedSlug || ! is_string($namespace) || ! is_string($base)) {
            throw self::invalid();
        }
        if (! self::staticPath($namespace) || ! self::staticPath($base)) {
            throw self::invalid();
        }

        return new self($slug, $namespace, $base, $namespace . '/' . $base);
    }

    private static function staticPath(string $value): bool
    {
        return preg_match('~^[a-zA-Z0-9_.-]+(?:/[a-zA-Z0-9_.-]+)*$~', $value) === 1
            && ! str_contains($value, '..');
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned an unsupported post type route.',
            sdkCode: 'wordpresssdk.discovery.invalid',
        );
    }
}
