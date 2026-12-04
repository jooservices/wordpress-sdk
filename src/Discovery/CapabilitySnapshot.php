<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Discovery;

use JOOservices\Dto\Core\Dto;

/** Capabilities for the current WordPress identity, never shared across clients. */
final class CapabilitySnapshot extends Dto
{
    /** @param array<string, bool> $capabilities */
    public function __construct(
        public readonly ?int $userId,
        public readonly array $capabilities,
        public readonly bool $available,
    ) {
    }

    /** Null means the capability map could not be read. */
    public function allows(string $capability): ?bool
    {
        if (! $this->available) {
            return null;
        }

        return $this->capabilities[$capability] ?? false;
    }
}
