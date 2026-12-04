<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** Raw HTTP result; WordPress JSON and pagination mapping belong to JOOWP-12. */
final class HttpResult extends Dto
{
    /** @param array<string, list<string>> $headers */
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        public readonly array $headers,
        public readonly string $requestId,
    ) {
    }
}
