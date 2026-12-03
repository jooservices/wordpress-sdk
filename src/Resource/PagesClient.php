<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Http\RequestExecutor;

final readonly class PagesClient extends ContentResourceClient
{
    public function __construct(RequestExecutor $executor)
    {
        parent::__construct($executor, 'wp/v2/pages', 'page');
    }
}
