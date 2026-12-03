<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

final class RouteCapability extends Dto
{
    /**
     * @param 'available'|'unavailable'|'forbidden'|'unauthorized' $status
     * @param list<string> $registeredMethods
     * @param list<string> $allowedMethods
     * @param array<array-key, mixed>|null $schema
     */
    public function __construct(
        public readonly string $route,
        public readonly string $status,
        public readonly array $registeredMethods,
        public readonly array $allowedMethods,
        public readonly ?array $schema,
    ) {
    }

    /** @return list<string> */
    public function deniedMethods(): array
    {
        return array_values(array_diff($this->registeredMethods, $this->allowedMethods));
    }

    public function allows(string $method): bool
    {
        return in_array(strtoupper($method), $this->allowedMethods, true);
    }
}
