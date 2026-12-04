<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** A live WordPress taxonomy route and its term hierarchy contract. */
final class TaxonomyRoute extends Dto
{
    private function __construct(
        public readonly string $slug,
        public readonly string $namespace,
        public readonly string $base,
        public readonly string $route,
        public readonly bool $hierarchical,
    ) {
    }

    public static function fromDefinition(TaxonomyDefinition $definition): self
    {
        $namespace = $definition->restNamespace;
        $base = $definition->restBase;
        $hierarchical = $definition->hierarchical;
        if (
            $namespace === null || $base === null || $hierarchical === null
            || ! self::staticPath($namespace) || ! self::staticPath($base)
        ) {
            throw new WordPressSdkException(
                'WordPress returned an unsupported taxonomy route.',
                sdkCode: 'wordpresssdk.discovery.invalid',
            );
        }

        return new self($definition->slug, $namespace, $base, $namespace . '/' . $base, $hierarchical);
    }

    private static function staticPath(string $value): bool
    {
        return preg_match('~^[a-zA-Z0-9_.-]+(?:/[a-zA-Z0-9_.-]+)*$~', $value) === 1
            && ! str_contains($value, '..');
    }
}
