<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\BlockDirectoryRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Search blocks available for installation from WordPress.org. */
final readonly class BlockDirectoryClient
{
    public function __construct(private SiteClient $site)
    {
    }

    /** @param array<string, mixed> $query
     *  @return list<BlockDirectoryRecord>
     */
    public function search(string $term, array $query = []): array
    {
        if ($term === '') {
            throw new WordPressSdkException(
                'Block search term cannot be empty.',
                sdkCode: 'wordpresssdk.request.invalid',
            );
        }
        $query['term'] = $term;
        return BlockDiscoveryItems::read(
            $this->site,
            'wp/v2/block-directory/search',
            $query,
            BlockDirectoryRecord::fromWordPress(...),
        );
    }
}
