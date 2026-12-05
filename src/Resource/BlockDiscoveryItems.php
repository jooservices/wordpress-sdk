<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\BlockDiscoveryFields;
use JOOservices\WordPressSdk\SiteClient;

/** @internal Validates the common collection shape for block discovery routes. */
final class BlockDiscoveryItems
{
    /** @template T
     *  @param array<string, mixed> $query
     *  @param callable(array<array-key, mixed>): T $map
     *  @return list<T>
     */
    public static function read(SiteClient $site, string $route, array $query, callable $map): array
    {
        $data = $site->read($route, $query)->data;
        if (! is_array($data) || ! array_is_list($data)) {
            throw BlockDiscoveryFields::invalid();
        }
        $records = [];
        foreach ($data as $item) {
            if (! is_array($item) || ($item !== [] && array_is_list($item))) {
                throw BlockDiscoveryFields::invalid();
            }
            $records[] = $map($item);
        }
        return $records;
    }
}
