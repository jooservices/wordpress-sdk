<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Non-paginated Application Password metadata list. */
final class ApplicationPasswordCollection extends Dto
{
    /** @param list<ApplicationPasswordRecord> $items */
    private function __construct(public readonly array $items)
    {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(#[\SensitiveParameter] array $data): self
    {
        if (! array_is_list($data)) {
            throw new WordPressSdkException(
                'WordPress returned invalid Application Password collection.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }
        $items = [];
        foreach ($data as $row) {
            if (! is_array($row) || ($row !== [] && array_is_list($row))) {
                throw new WordPressSdkException(
                    'WordPress returned invalid Application Password collection.',
                    sdkCode: 'wordpresssdk.response.invalid',
                );
            }
            $items[] = ApplicationPasswordRecord::fromWordPress($row);
        }
        return new self($items);
    }
}
