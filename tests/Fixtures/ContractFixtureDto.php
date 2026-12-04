<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Fixtures;

use JOOservices\Dto\Core\Dto;

final class ContractFixtureDto extends Dto
{
    public function __construct(public readonly int $id, public readonly string $title)
    {
    }
}
