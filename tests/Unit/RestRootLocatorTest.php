<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Http\RestRootLocator;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

final class RestRootLocatorTest extends TestCase
{
    public function testHeadLinkDiscoversQueryStyleRestRoot(): void
    {
        $http = new RecordingClient(new Response(200, [
            'Link' => '<https://example.test/?rest_route=/>; rel="https://api.w.org/", '
                . '<https://example.test/feed>; rel="alternate"',
        ]));

        self::assertSame(
            'https://example.test/?rest_route=/',
            (new RestRootLocator($http))->locate('https://example.test'),
        );
        self::assertSame('HEAD', $http->request?->getMethod());
    }

    public function testRelationAfterAnotherLinkParameterIsDiscovered(): void
    {
        $http = new RecordingClient(new Response(200, [
            'Link' => '<https://example.test/feed>; rel="alternate", '
                . '<https://example.test/wp-json/>; type="application/json"; rel="https://api.w.org/"',
        ]));

        self::assertSame(
            'https://example.test/wp-json/',
            (new RestRootLocator($http))->locate('https://example.test'),
        );
    }

    public function testRelationListAndRelativeTargetResolveAgainstSiteUrl(): void
    {
        $http = new RecordingClient(new Response(200, [
            'Link' => '</blog/wp-json/>; rel="alternate https://api.w.org/"',
        ]));

        self::assertSame(
            'https://example.test/blog/wp-json/',
            (new RestRootLocator($http))->locate('https://example.test/blog'),
        );
    }

    public function testLinkWithoutRelationIsIgnored(): void
    {
        $http = new RecordingClient(new Response(200, [
            'Link' => '<https://example.test/feed>; type="application/rss+xml", '
                . '<https://example.test/wp-json/>; rel="https://api.w.org/"',
        ]));

        self::assertSame(
            'https://example.test/wp-json/',
            (new RestRootLocator($http))->locate('https://example.test'),
        );
    }

    public function testCrossOriginAdvertisedTargetIsRejected(): void
    {
        $http = new RecordingClient(new Response(200, [
            'Link' => '<https://other.test/wp-json/>; rel="https://api.w.org/"',
        ]));
        try {
            (new RestRootLocator($http))->locate('https://example.test');
            self::fail('Expected cross-origin discovery rejection.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.discovery.invalid', $error->errorCode());
        }
    }

    public function testMissingLinkRaisesDiscoveryError(): void
    {
        $http = new RecordingClient(new Response(200, ['Link' => '<https://example.test/feed>; rel="alternate"']));
        try {
            (new RestRootLocator($http))->locate('https://example.test');
            self::fail('Expected unavailable discovery.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.discovery.unavailable', $error->errorCode());
        }
    }

    public function testTransportFailureHasDiscoveryCode(): void
    {
        $http = new class implements ClientInterface {
            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                throw new class ('sdk-canary-secret') extends RuntimeException implements ClientExceptionInterface {
                };
            }
        };

        try {
            (new RestRootLocator($http))->locate('https://example.test');
            self::fail('Expected transport failure.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.discovery.failed', $error->errorCode());
            self::assertNull($error->getPrevious());
            self::assertStringNotContainsString('sdk-canary-secret', (string) $error);
            self::assertStringNotContainsString(
                'sdk-canary-secret',
                json_encode($error->toLogArray(), JSON_THROW_ON_ERROR),
            );
        }
    }
}
