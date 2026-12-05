<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** Write fields advertised by the stock wp/v2/menus endpoint. */
final class MenuWrite extends Dto
{
    /** @param array<array-key, mixed>|null $locations
     *  @param array<string, mixed>|null $meta
     *  @param array<string, mixed> $additional
     */
    public function __construct(
        public readonly ?string $name = null,
        public readonly ?string $description = null,
        public readonly ?string $slug = null,
        public readonly ?array $locations = null,
        public readonly ?bool $autoAdd = null,
        public readonly ?array $meta = null,
        public readonly array $additional = [],
    ) {
        if ($locations !== null) {
            if (! array_is_list($locations)) {
                throw new WordPressSdkException(
                    'Menu locations must be a list.',
                    sdkCode: 'wordpresssdk.request.invalid',
                );
            }
            foreach ($locations as $location) {
                if (! is_string($location)) {
                    throw new WordPressSdkException(
                        'Menu locations must be strings.',
                        sdkCode: 'wordpresssdk.request.invalid',
                    );
                }
            }
        }
    }

    public function toTermWrite(): TermWrite
    {
        if (
            array_key_exists('parent', $this->additional)
            || ($this->locations !== null && array_key_exists('locations', $this->additional))
            || ($this->autoAdd !== null && array_key_exists('auto_add', $this->additional))
        ) {
            throw new WordPressSdkException(
                'Invalid or duplicate menu field.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        $additional = $this->additional;
        if ($this->locations !== null) {
            $additional['locations'] = $this->locations;
        }
        if ($this->autoAdd !== null) {
            $additional['auto_add'] = $this->autoAdd;
        }
        return new TermWrite(
            name: $this->name,
            description: $this->description,
            slug: $this->slug,
            meta: $this->meta,
            additional: $additional,
        );
    }
}
