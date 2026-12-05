<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** Deleted classic menu and its previous state. */
final class MenuDeletion extends Dto
{
    public function __construct(public readonly MenuRecord $record)
    {
    }
}
