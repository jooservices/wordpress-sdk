<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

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

    public function requireRegistered(string $method): void
    {
        $category = match ($this->status) {
            'unauthorized' => 'wordpresssdk.auth.unauthorized',
            'forbidden' => 'wordpresssdk.auth.forbidden',
            default => 'wordpresssdk.route.unavailable',
        };
        if ($this->status !== 'available' || ! in_array(strtoupper($method), $this->registeredMethods, true)) {
            throw new WordPressSdkException(
                'WordPress does not expose this route operation to the current site.',
                sdkCode: $category,
            );
        }
    }
}
