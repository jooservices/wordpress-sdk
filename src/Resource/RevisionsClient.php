<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\RevisionDeletion;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Http\RequestExecutor;

final readonly class RevisionsClient extends HistoryResourceClient
{
    public function __construct(RequestExecutor $executor, string $contentRoute, int $parent)
    {
        parent::__construct($executor, $parent, $contentRoute, 'revisions');
    }

    public function delete(int $id): RevisionDeletion
    {
        $response = $this->send('DELETE', $id, ['force' => true]);
        if (! is_array($response->data)) {
            throw new WordPressSdkException(
                'WordPress returned an invalid revision deletion.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }

        return RevisionDeletion::fromWordPress($response->data, $this->parentId());
    }
}
