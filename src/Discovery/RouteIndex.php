<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Discovery;

use JOOservices\Dto\Core\Dto;

/** Site-advertised REST routes. Methods are not permission-filtered by WordPress. */
final class RouteIndex extends Dto
{
    /** @param list<string> $namespaces
     *  @param array<string, list<string>> $routes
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
    public function advertisedMethods(string $route): array
    {
        return $this->routes['/' . ltrim($route, '/')] ?? [];
    }
}
