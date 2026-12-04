<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Http;

use JOOservices\Client\Client\ClientBuilder;
use JOOservices\Client\Contracts\TransportInterface;
use JOOservices\Client\Resilience\RetryConfig;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use Psr\Http\Client\ClientInterface;

final class AuthenticatedClientFactory
{
    public function create(
        SiteConfig $config,
        string $username,
        string $applicationPassword,
        ?TransportInterface $transport = null,
    ): ClientInterface {
        $builder = ClientBuilder::create()
            ->withBasicAuth($username, $applicationPassword)
            ->withTimeout($config->timeoutSeconds)
            ->withConnectTimeout($config->connectTimeout)
            ->withRedirects(false);
        if ($transport !== null) {
            $builder = $builder->withTransport($transport);
        }
        if ($config->retryAttempts > 1) {
            $builder = $builder->withRetry(new RetryConfig(
                maxAttempts: $config->retryAttempts,
                methods: ['GET', 'HEAD', 'OPTIONS'],
            ));
        }

        return $builder->build();
    }
}
