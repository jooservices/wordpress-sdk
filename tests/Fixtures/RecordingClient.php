<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Fixtures;

use JOOservices\WordPressSdk\Http\NoRedirectClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class RecordingClient implements NoRedirectClientInterface
{
    public ?RequestInterface $request = null;

    public function __construct(private readonly ResponseInterface $response)
    {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->request = $request;

        return $this->response;
    }
}
