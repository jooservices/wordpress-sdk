<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Fixtures;

use JOOservices\WordPressSdk\Http\NoRedirectClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

final class DiscoverySequenceClient implements NoRedirectClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<ResponseInterface> */
    private array $responses;

    public function __construct(ResponseInterface ...$responses)
    {
        $this->responses = array_values($responses);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        if ($this->responses === []) {
            throw new RuntimeException('No response queued for discovery test.');
        }

        return array_shift($this->responses);
    }
}
