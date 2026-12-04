<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Dto\RevisionRecord;
use JOOservices\WordPressSdk\Http\RequestExecutor;

final readonly class AutosavesClient extends HistoryResourceClient
{
    public function __construct(RequestExecutor $executor, string $contentRoute, int $parent)
    {
        parent::__construct($executor, $parent, $contentRoute, 'autosaves');
    }

    public function create(ContentWrite $write): RevisionRecord
    {
        return $this->record($this->send('POST', body: $write->toBody()));
    }
}
