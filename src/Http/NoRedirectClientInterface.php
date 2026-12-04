<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Http;

use Psr\Http\Client\ClientInterface;

/** Implement only when the PSR-18 client is configured never to follow redirects. */
interface NoRedirectClientInterface extends ClientInterface
{
}
