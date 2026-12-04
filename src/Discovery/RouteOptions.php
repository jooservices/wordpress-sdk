<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Discovery;

use JOOservices\Dto\Core\Dto;

/** OPTIONS metadata for one concrete route; methods are not permission-filtered. */
final class RouteOptions extends Dto
{
    /** @param list<string> $methods
     *  @param array<array-key, mixed> $schema
     */
    public function __construct(
        public readonly string $route,
        public readonly array $methods,
        public readonly array $schema,
    ) {
    }
}
