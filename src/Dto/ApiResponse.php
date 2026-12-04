<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JsonException;

/** An immutable HTTP response; data keeps the JSON shape returned by WordPress. */
final class ApiResponse extends Dto
{
    /** @param array<string, list<string>> $headers */
    public function __construct(
        public readonly int $status,
        public readonly mixed $data,
        public readonly array $headers,
        public readonly string $requestId = '',
    ) {
    }

    public static function fromHttpResult(HttpResult $result): self
    {
        try {
            $data = $result->body === '' ? null : json_decode($result->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw (new WordPressSdkException(
                'WordPress returned invalid JSON.',
                sdkCode: 'wordpresssdk.response.invalid',
            ))->withContext(['status' => $result->status, 'request_id' => $result->requestId]);
        }

        return new self($result->status, $data, $result->headers, $result->requestId);
    }

    public function total(): ?int
    {
        return self::nonNegativeInteger($this->header('X-WP-Total'));
    }

    public function totalPages(): ?int
    {
        return self::nonNegativeInteger($this->header('X-WP-TotalPages'));
    }

    public function header(string $name): ?string
    {
        return $this->headerValues($name)[0] ?? null;
    }

    /** @return list<string> */
    public function headerValues(string $name): array
    {
        foreach ($this->headers as $key => $values) {
            if (strcasecmp($key, $name) === 0) {
                return $values;
            }
        }

        return [];
    }

    private static function nonNegativeInteger(?string $value): ?int
    {
        if ($value === null || preg_match('/^[0-9]+$/D', $value) !== 1) {
            return null;
        }

        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        return is_int($number) ? $number : null;
    }
}
