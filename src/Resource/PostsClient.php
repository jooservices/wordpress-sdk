<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Http\RequestExecutor;

final readonly class PostsClient extends ContentResourceClient
{
    public function __construct(RequestExecutor $executor)
    {
        parent::__construct($executor, 'wp/v2/posts', 'post');
    }
}
