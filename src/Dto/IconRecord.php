<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

final class IconRecord extends Dto
{
    /** @param array<string, mixed> $data */
    private function __construct(
        public readonly string $name,
        public readonly ?string $label,
        public readonly ?string $content,
        public readonly ?string $collection,
        public readonly array $data,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $name = $data['name'] ?? null;
        $label = $data['label'] ?? null;
        $content = $data['content'] ?? null;
        $collection = $data['collection'] ?? null;
        if (
            ! is_string($name) || $name === ''
            || ($label !== null && ! is_string($label))
            || ($content !== null && ! is_string($content))
            || ($collection !== null && ! is_string($collection))
        ) {
            throw new WordPressSdkException('Invalid icon response.', sdkCode: 'wordpresssdk.response.invalid');
        }
        $record = [];
        foreach ($data as $key => $value) {
            if (! is_string($key)) {
                throw new WordPressSdkException('Invalid icon response.', sdkCode: 'wordpresssdk.response.invalid');
            }
            $record[$key] = $value;
        }
        return new self($name, $label, $content, $collection, $record);
    }
}
