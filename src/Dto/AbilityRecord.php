<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Metadata for one REST-exposed WordPress Ability. */
final class AbilityRecord extends Dto
{
    /** @param array<array-key, mixed>|null $inputSchema
     *  @param array<array-key, mixed>|null $outputSchema
     *  @param array<array-key, mixed>|null $meta
     *  @param array<string, mixed> $data
     */
    private function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $category,
        public readonly ?string $description,
        public readonly ?array $inputSchema,
        public readonly ?array $outputSchema,
        public readonly ?array $meta,
        public readonly array $data,
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromWordPress(array $data): self
    {
        $name = $data['name'] ?? null;
        $label = $data['label'] ?? null;
        $category = $data['category'] ?? null;
        $description = $data['description'] ?? null;
        $inputSchema = $data['input_schema'] ?? null;
        $outputSchema = $data['output_schema'] ?? null;
        $meta = $data['meta'] ?? null;
        if (
            ! is_string($name) || $name === ''
            || ! is_string($label) || ! is_string($category)
            || ($description !== null && ! is_string($description))
            || ($inputSchema !== null && ! is_array($inputSchema))
            || ($outputSchema !== null && ! is_array($outputSchema))
            || ($meta !== null && ! is_array($meta))
        ) {
            throw self::invalid();
        }
        foreach ($data as $key => $_value) {
            if (! is_string($key)) {
                throw self::invalid();
            }
        }

        return new self($name, $label, $category, $description, $inputSchema, $outputSchema, $meta, $data);
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'Invalid WordPress Ability response.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
