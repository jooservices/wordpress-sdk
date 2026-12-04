<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Discovery;

enum AccessStatus: string
{
    case Allowed = 'allowed';
    case Denied = 'denied';
    case NotFound = 'not_found';
    case Unknown = 'unknown';
}
