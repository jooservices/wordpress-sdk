<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\SiteClient;

/** Stock categories use the shared hierarchical term operations. */
final readonly class CategoriesClient extends TaxonomyTermsClient
{
    public function __construct(SiteClient $site)
    {
        parent::__construct($site, 'wp/v2/categories', 'category', true);
    }
}
