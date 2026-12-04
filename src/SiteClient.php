<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk;

/** Public entry point; HTTP behavior is added by later SDK tickets. */
final readonly class SiteClient
{
    public function __construct(public string $siteUrl)
    {
    }
}
