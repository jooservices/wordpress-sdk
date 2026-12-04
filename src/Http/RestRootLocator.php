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
            $request = $this->factory->createRequest('HEAD', $siteUrl)
                ->withHeader('X-Correlation-ID', bin2hex(random_bytes(16)));
            $response = $this->http->sendRequest($request);
        } catch (ClientExceptionInterface) {
            throw new WordPressSdkException(
                'WordPress REST root discovery failed.',
                sdkCode: 'wordpresssdk.discovery.failed',
            );
        }

        foreach ($response->getHeader('Link') as $header) {
            preg_match_all('~<([^>]+)>([^<]*)~', $header, $links, PREG_SET_ORDER);
            foreach ($links as $link) {
                if (preg_match('~(?:^|;)\s*rel\s*=\s*"?https://api\.w\.org/"?\s*(?:;|,|$)~i', $link[2]) === 1) {
                    return $link[1];
                }
            }
        }

        throw new WordPressSdkException(
            'The site did not advertise a WordPress REST root.',
            sdkCode: 'wordpresssdk.discovery.unavailable',
        );
    }
}
