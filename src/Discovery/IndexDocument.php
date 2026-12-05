<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Discovery;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Site or namespace REST index with typed identity and complete WordPress metadata. */
final class IndexDocument extends Dto
{
    /** @param array<string, mixed> $data */
    private function __construct(
        public readonly ?string $namespace,
        public readonly ?string $name,
        public readonly ?string $description,
        public readonly ?string $url,
        public readonly ?string $home,
        public readonly RouteIndex $routes,
        public readonly array $data,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data, RouteIndex $routes, ?string $expectedNamespace): self
    {
        $namespace = $data['namespace'] ?? null;
        if ($namespace !== $expectedNamespace) {
            throw self::invalid();
        }
        $name = $data['name'] ?? null;
        $description = $data['description'] ?? null;
        $url = $data['url'] ?? null;
        $home = $data['home'] ?? null;
        if (
            ($name !== null && ! is_string($name))
            || ($description !== null && ! is_string($description))
            || ($url !== null && ! is_string($url))
            || ($home !== null && ! is_string($home))
        ) {
            throw self::invalid();
        }
        foreach ($data as $key => $_value) {
            if (! is_string($key)) {
                throw self::invalid();
            }
        }

        return new self(
            $expectedNamespace,
            $name,
            $description,
            $url,
            $home,
            $routes,
            $data,
        );
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'Invalid WordPress index document.',
            sdkCode: 'wordpresssdk.discovery.invalid',
        );
    }
}
