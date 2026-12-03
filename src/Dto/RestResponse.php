<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;

/** @phpstan-type JsonData array<array-key, mixed> */
final class RestResponse extends Dto
{
    /**
     * @param array<array-key, mixed> $data
     * @param array<string, list<string>> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly array $data,
        public readonly array $headers,
    ) {
    }

    public function total(): ?int
    {
        $header = $this->header('X-WP-Total');

        return $header !== null && ctype_digit($header) ? (int) $header : null;
    }

    public function totalPages(): ?int
    {
        $header = $this->header('X-WP-TotalPages');

        return $header !== null && ctype_digit($header) ? (int) $header : null;
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $key => $values) {
            if (strcasecmp($key, $name) === 0) {
                return $values[0] ?? null;
            }
        }

        return null;
    }
}
