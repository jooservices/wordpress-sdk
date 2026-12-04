<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Http;

use JOOservices\Client\Support\UriResolver;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;

final readonly class RestRootLocator
{
    public function __construct(
        private ClientInterface $http,
        private Psr17Factory $factory = new Psr17Factory(),
        private UriResolver $uris = new UriResolver(),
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

        $config = new SiteConfig($siteUrl, allowHttp: true);
        foreach ($response->getHeader('Link') as $header) {
            preg_match_all('~<([^>]+)>([^<]*)~', $header, $links, PREG_SET_ORDER);
            foreach ($links as $link) {
                if (preg_match('~(?:^|;)\s*rel\s*=\s*(?:"([^"]*)"|([^;,\s]*))~i', $link[2], $matches) !== 1) {
                    continue;
                }
                $relationValue = $matches[1] !== '' ? $matches[1] : ($matches[2] ?? '');
                if (preg_match('~(?:^|\s)https://api\.w\.org/(?:\s|$)~i', $relationValue) !== 1) {
                    continue;
                }
                $resolved = (string) $this->uris->resolve(
                    $this->factory->createUri($siteUrl),
                    $this->factory->createUri($link[1]),
                );
                if (! $config->isSameOrigin($resolved)) {
                    throw new WordPressSdkException(
                        'The advertised WordPress REST root crosses origins.',
                        sdkCode: 'wordpresssdk.discovery.invalid',
                    );
                }

                return $resolved;
            }
        }

        throw new WordPressSdkException(
            'The site did not advertise a WordPress REST root.',
            sdkCode: 'wordpresssdk.discovery.unavailable',
        );
    }
}
