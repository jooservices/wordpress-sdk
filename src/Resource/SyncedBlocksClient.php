<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\SiteClient;

/** Reusable synced patterns stored by WordPress as wp_block posts. */
final readonly class SyncedBlocksClient extends ContentResourceClient
{
    public function __construct(SiteClient $site)
    {
        parent::__construct($site, 'wp/v2/blocks', 'wp_block');
    }
}
