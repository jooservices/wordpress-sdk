<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk;

use JOOservices\Client\Client\ClientBuilder;
use JOOservices\Client\Resilience\RetryConfig;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\HttpResult;
use JOOservices\WordPressSdk\Http\RequestExecutor;
use JOOservices\WordPressSdk\Http\RestRootLocator;
use Psr\Http\Client\ClientInterface;

final readonly class SiteClient
{
    public string $siteUrl;

    private RequestExecutor $executor;

    public function __construct(string|SiteConfig $site, ?ClientInterface $http = null)
    {
        $config = is_string($site) ? new SiteConfig($site) : $site;
        $this->siteUrl = $config->siteUrl;
        $this->executor = new RequestExecutor($config, $http ?? self::defaultHttp($config));
    }

    public static function withDiscovery(SiteConfig $config, ClientInterface $http): self
    {
        $root = (new RestRootLocator($http))->locate($config->siteUrl);

        return new self($config->withDiscoveredRestRoot($root), $http);
    }

    /** @param array<string, scalar|null> $query
     *  @param array<string, mixed>|null $body
     */
    public function request(string $method, string $route, array $query = [], ?array $body = null): HttpResult
    {
        return $this->executor->request($method, $route, $query, $body);
    }

    private static function defaultHttp(SiteConfig $config): ClientInterface
    {
        $builder = (new ClientBuilder())
            ->withCurlTransport()
            ->withTimeout($config->timeoutSeconds)
            ->withConnectTimeout($config->connectTimeout)
            ->withRedirects(false);
        if ($config->retryAttempts > 1) {
            $builder = $builder->withRetry(new RetryConfig(
                maxAttempts: $config->retryAttempts,
                methods: ['GET', 'HEAD', 'OPTIONS'],
            ));
        }

        return $builder->build();
    }
}
