<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\SiteClient;

/** Block-theme navigation records stored as wp_navigation posts. */
final readonly class NavigationsClient extends ContentResourceClient
{
    public function __construct(SiteClient $site)
    {
        parent::__construct($site, 'wp/v2/navigation', 'wp_navigation');
    }
}
