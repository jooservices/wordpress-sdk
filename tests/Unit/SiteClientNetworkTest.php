<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\Client\Contracts\TransportCapabilities;
use JOOservices\Client\Contracts\TransportInterface;
use JOOservices\Client\Dto\RequestOptions;
use JOOservices\Client\Testing\HttpFakeRegistry;
use JOOservices\Client\Testing\TestResponseSequence;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Http\AuthenticatedClientFactory;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class SiteClientNetworkTest extends TestCase
{
    public function testTwoClientsKeepSeparateRestRoots(): void
    {
        $firstHttp = new RecordingClient(new Response(200, [], '{}'));
        $secondHttp = new RecordingClient(new Response(200, [], '{}'));
        $first = new SiteClient(new SiteConfig('https://first.test/blog'), $firstHttp);
        $second = new SiteClient(new SiteConfig('https://second.test'), $secondHttp);

        $first->request('GET', 'wp/v2/posts');
        $second->request('GET', 'wp/v2/posts');

        self::assertSame('https://first.test/blog/wp-json/wp/v2/posts', (string) $firstHttp->request?->getUri());
        self::assertSame('https://second.test/wp-json/wp/v2/posts', (string) $secondHttp->request?->getUri());
        self::assertNotSame(
            $firstHttp->request?->getHeaderLine('X-Correlation-ID'),
            $secondHttp->request?->getHeaderLine('X-Correlation-ID'),
        );
    }

    public function testConfiguredTimeoutAndSafeRetryApplyToAuthenticatedClient(): void
    {
        $fakes = new HttpFakeRegistry();
        $fakes->respond('HEAD', 'https://example.test/blog', (new TestResponseSequence())
            ->push(new Response(200, ['Link' => '<https://example.test/blog/wp-json/>; rel="https://api.w.org/"'])));
        $fakes->respond('GET', 'https://example.test/blog/wp-json/wp/v2/posts', (new TestResponseSequence())
            ->push(new Response(503, [], '{"code":"server_busy"}'))
            ->push(new Response(200, [], '[]')));

        $config = new SiteConfig(
            'https://example.test/blog',
            timeoutSeconds: 4.0,
            connectTimeout: 2.0,
            retryAttempts: 2,
        );
        $http = (new AuthenticatedClientFactory())->createFromPassword(
            $config,
            'tester',
            'application-password',
            self::fakeTransport($fakes),
        );
        $client = SiteClient::withDiscovery($config, $http);
        self::assertSame([], $client->request('GET', 'wp/v2/posts')->data);
        $recorded = $fakes->recorded();
        self::assertCount(3, $recorded);
        foreach ($recorded as $entry) {
            self::assertSame(4.0, $entry->options->timeout);
            self::assertSame(2.0, $entry->options->connectTimeout);
            self::assertFalse($entry->options->allowRedirects);
            self::assertMatchesRegularExpression(
                '/^[0-9a-f]{32}$/',
                $entry->request->getHeaderLine('X-Correlation-ID'),
            );
        }
    }

    public function testWriteRequestIsNeverRetried(): void
    {
        $fakes = new HttpFakeRegistry();
        $fakes->respond('HEAD', 'https://example.test', (new TestResponseSequence())
            ->push(new Response(200, ['Link' => '<https://example.test/wp-json/>; rel="https://api.w.org/"'])));
        $fakes->respond('POST', 'https://example.test/wp-json/wp/v2/posts', (new TestResponseSequence())
            ->push(new Response(503, [], '{"code":"server_busy"}'))
            ->push(new Response(200, [], '{}')));
        $config = new SiteConfig('https://example.test', retryAttempts: 3);
        $http = (new AuthenticatedClientFactory())->createFromPassword(
            $config,
            'tester',
            'application-password',
            self::fakeTransport($fakes),
        );
        $client = SiteClient::withDiscovery($config, $http);

        try {
            $client->request('POST', 'wp/v2/posts', body: ['title' => 'Test']);
            self::fail('Expected a server error.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.server.failed', $error->errorCode());
        }
        self::assertCount(2, $fakes->recorded());
    }

    private static function fakeTransport(HttpFakeRegistry $fakes): TransportInterface
    {
        return new class ($fakes) implements TransportInterface {
            public function __construct(private readonly HttpFakeRegistry $fakes)
            {
            }

            public function capabilities(): TransportCapabilities
            {
                return new TransportCapabilities([
                    'timeout' => true,
                    'connectTimeout' => true,
                    'allowRedirects' => true,
                ]);
            }

            public function handle(RequestInterface $request, RequestOptions $options): ResponseInterface
            {
                return $this->fakes->handle($request, $options);
            }
        };
    }
}
