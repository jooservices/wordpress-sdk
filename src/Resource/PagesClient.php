<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\SiteClient;

final readonly class PagesClient extends ContentResourceClient
{
    public function __construct(SiteClient $site)
    {
        parent::__construct($site, 'wp/v2/pages', 'page');
    }
}
