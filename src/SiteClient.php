<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk;

use JOOservices\WordPressSdk\Auth\CredentialProvider;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Discovery\SiteDiscovery;
use JOOservices\WordPressSdk\Dto\RestResponse;
use JOOservices\WordPressSdk\Http\AuthenticatedClientFactory;
use JOOservices\WordPressSdk\Http\RequestExecutor;
use JOOservices\WordPressSdk\Http\RestRootLocator;
use JOOservices\WordPressSdk\Pagination\Paginator;
use JOOservices\WordPressSdk\Resource\MediaClient;
use JOOservices\WordPressSdk\Resource\PagesClient;
use JOOservices\WordPressSdk\Resource\PostsClient;
use JOOservices\WordPressSdk\Resource\PostTypeClient;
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
        $http = (new AuthenticatedClientFactory())->createFromPassword($config, $username, $applicationPassword);

        return self::withDiscovery($config, $http);
    }

    public static function withCredentialProvider(
        SiteConfig $config,
        CredentialProvider $provider,
    ): self {
        $http = (new AuthenticatedClientFactory())->create($config, $provider);

        return self::withDiscovery($config, $http);
    }

    public static function withDiscovery(SiteConfig $config, ClientInterface $http): self
    {
        $root = (new RestRootLocator($http))->locate($config->siteUrl);

        return new self($config->withDiscoveredRestRoot($root), $http);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<array-key, mixed>|null $body
     */
    public function request(string $method, string $route, array $query = [], ?array $body = null): RestResponse
    {
        return $this->executor->request($method, $route, $query, $body);
    }

    public function discovery(): SiteDiscovery
    {
        return new SiteDiscovery($this->executor);
    }

    /** @param array<string, mixed> $filters */
    public function paginator(string $route, array $filters = []): Paginator
    {
        return new Paginator($this->executor, $route, $filters);
    }

    public function posts(): PostsClient
    {
        return new PostsClient($this->executor);
    }

    public function pages(): PagesClient
    {
        return new PagesClient($this->executor);
    }

    public function postType(string $slug): PostTypeClient
    {
        return new PostTypeClient($this->executor, $this->discovery()->postType($slug));
    }

    public function media(): MediaClient
    {
        return new MediaClient($this->executor);
    }
}
