<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** Schema-specific Ability input carried as a DTO; WordPress validates its shape. */
final class AbilityInput extends Dto
{
    private function __construct(public readonly mixed $value)
    {
    }

    public static function of(mixed $value): self
    {
        return new self($value);
    }
}
