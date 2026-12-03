<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk;

use JOOservices\Client\Client\ClientBuilder;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\RestResponse;
use JOOservices\WordPressSdk\Http\RequestExecutor;
use Psr\Http\Client\ClientInterface;

final readonly class SiteClient
{
    private RequestExecutor $executor;

    public function __construct(SiteConfig $config, ClientInterface $http)
    {
        $this->executor = new RequestExecutor($config->restRoot, $http);
    }

    public static function withApplicationPassword(
        SiteConfig $config,
        string $username,
        string $applicationPassword,
    ): self {
        $http = ClientBuilder::create()
            ->withBasicAuth($username, $applicationPassword)
            ->build();

        return new self($config, $http);
    }

    /**
     * @param array<string, scalar|null> $query
     * @param array<array-key, mixed>|null $body
     */
    public function request(string $method, string $route, array $query = [], ?array $body = null): RestResponse
    {
        return $this->executor->request($method, $route, $query, $body);
    }
}
