<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\PostTypeRoute;
use JOOservices\WordPressSdk\Http\RequestExecutor;

/** Typed content client for a REST-exposed WordPress post type. */
final readonly class PostTypeClient extends ContentResourceClient
{
    public function __construct(RequestExecutor $executor, PostTypeRoute $type)
    {
        parent::__construct($executor, $type->route, $type->slug);
    }
}
