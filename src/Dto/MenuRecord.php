<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Dto;

use JOOservices\Dto\Core\Dto;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;

/** A classic WordPress nav_menu term, including its menu-specific fields. */
final class MenuRecord extends Dto
{
    /** @param list<string>|null $locations
     *  @param array<array-key, mixed>|null $meta
     *  @param array<array-key, mixed> $additional
     */
    private function __construct(
        public readonly int $id,
        public readonly ?string $name,
        public readonly ?string $slug,
        public readonly ?string $description,
        public readonly ?array $locations,
        public readonly ?bool $autoAdd,
        public readonly ?array $meta,
        public readonly ?string $link,
        public readonly ?int $count,
        public readonly ?int $parent,
        public readonly ?string $taxonomy,
        public readonly array $additional,
    ) {
    }

    public static function fromTerm(TermRecord $term): self
    {
        if ($term->taxonomy !== null && $term->taxonomy !== 'nav_menu') {
            throw self::invalid();
        }
        $locations = $term->additional['locations'] ?? null;
        if ($locations !== null && (! is_array($locations) || ! array_is_list($locations))) {
            throw self::invalid();
        }
        $typedLocations = null;
        if ($locations !== null) {
            $typedLocations = [];
            foreach ($locations as $location) {
                if (! is_string($location)) {
                    throw self::invalid();
                }
                $typedLocations[] = $location;
            }
        }
        $autoAdd = $term->additional['auto_add'] ?? null;
        if ($autoAdd !== null && ! is_bool($autoAdd)) {
            throw self::invalid();
        }
        return new self(
            $term->id,
            $term->name,
            $term->slug,
            $term->description,
            $typedLocations,
            $autoAdd,
            $term->meta,
            $term->link,
            $term->count,
            $term->parent,
            $term->taxonomy,
            array_diff_key($term->additional, array_flip(['locations', 'auto_add'])),
        );
    }

    private static function invalid(): WordPressSdkException
    {
        return new WordPressSdkException(
            'WordPress returned invalid menu data.',
            sdkCode: 'wordpresssdk.response.invalid',
        );
    }
}
