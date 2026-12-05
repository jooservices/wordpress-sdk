<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\BlockPatternCategoryRecord;
use JOOservices\WordPressSdk\Dto\DirectoryBlockPatternRecord;
use JOOservices\WordPressSdk\Dto\RegisteredBlockPatternRecord;
use JOOservices\WordPressSdk\SiteClient;

/** Read registered block patterns and the WordPress.org pattern directory. */
final readonly class BlockPatternsClient
{
    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $query
     *  @return list<BlockPatternCategoryRecord>
     */
    public function categories(array $query = []): array
    {
        return BlockDiscoveryItems::read(
            $this->site,
            'wp/v2/block-patterns/categories',
            $query,
            BlockPatternCategoryRecord::fromWordPress(...),
        );
    }

    /** @param array<string, mixed> $query
     *  @return list<RegisteredBlockPatternRecord>
     */
    public function registered(array $query = []): array
    {
        return BlockDiscoveryItems::read(
            $this->site,
            'wp/v2/block-patterns/patterns',
            $query,
            RegisteredBlockPatternRecord::fromWordPress(...),
        );
    }

    /** @param array<string, mixed> $query
     *  @return list<DirectoryBlockPatternRecord>
     */
    public function directory(array $query = []): array
    {
        return BlockDiscoveryItems::read(
            $this->site,
            'wp/v2/pattern-directory/patterns',
            $query,
            DirectoryBlockPatternRecord::fromWordPress(...),
        );
    }
}
