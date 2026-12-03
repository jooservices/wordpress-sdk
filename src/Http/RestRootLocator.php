<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Http;

use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;

final readonly class RestRootLocator
{
    public function __construct(
        private ClientInterface $http,
        private Psr17Factory $factory = new Psr17Factory(),
    ) {
    }

    public function locate(string $siteUrl): string
    {
        try {
            $response = $this->http->sendRequest($this->factory->createRequest('HEAD', $siteUrl));
        } catch (ClientExceptionInterface $error) {
            throw new WordPressSdkException(
                'WordPress REST root discovery failed.',
                previous: $error,
                sdkCode: 'wordpresssdk.discovery.failed',
            );
        }

        foreach ($response->getHeader('Link') as $header) {
            if (preg_match('~<([^>]+)>\s*;\s*rel="?https://api\.w\.org/"?~i', $header, $match) === 1) {
                return $match[1];
            }
        }

        throw new WordPressSdkException(
            'The site did not advertise a WordPress REST root.',
            sdkCode: 'wordpresssdk.discovery.unavailable',
        );
    }
}
