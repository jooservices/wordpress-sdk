<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Stock WordPress tags have no parent relationship. */
final class TagWrite extends Dto
{
    /** @param array<string, mixed>|null $meta
     *  @param array<string, mixed> $additional
     */
    public function __construct(
        public readonly ?string $name = null,
        public readonly ?string $description = null,
        public readonly ?string $slug = null,
        public readonly ?array $meta = null,
        public readonly array $additional = [],
    ) {
    }

    /** @return array<string, mixed> */
    public function toBody(): array
    {
        if (array_key_exists('parent', $this->additional)) {
            throw new WordPressSdkException(
                'Stock tags do not support parent terms.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        return (new TermWrite(
            name: $this->name,
            description: $this->description,
            slug: $this->slug,
            meta: $this->meta,
            additional: $this->additional,
        ))->toBody();
    }
}
