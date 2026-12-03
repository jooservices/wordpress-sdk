<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

final class RestIndex extends Dto
{
    /**
     * @param list<string> $namespaces
     * @param array<string, list<string>> $routes
     */
    public function __construct(
        public readonly array $namespaces,
        public readonly array $routes,
    ) {
    }

    public function hasNamespace(string $namespace): bool
    {
        return in_array($namespace, $this->namespaces, true);
    }

    public function hasRoute(string $route): bool
    {
        return array_key_exists('/' . ltrim($route, '/'), $this->routes);
    }

    /** @return list<string> */
    public function methods(string $route): array
    {
        return $this->routes['/' . ltrim($route, '/')] ?? [];
    }
}
