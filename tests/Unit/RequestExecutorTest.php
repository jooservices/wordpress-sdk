<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Http\RequestExecutor;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

final class RequestExecutorTest extends TestCase
{
    public function testGetBuildsSubdirectoryUrlAndReturnsSdkValue(): void
    {
        $http = new RecordingClient(new Response(200, ['X-WP-Total' => '1'], '{"id":7}'));
        $executor = new RequestExecutor(new SiteConfig('https://example.test/blog'), $http);
        $result = $executor->request('get', 'wp/v2/posts', ['page' => 2, 'search' => 'a b']);

        $sent = $http->request;
        self::assertNotNull($sent);
        self::assertSame(
            'https://example.test/blog/wp-json/wp/v2/posts?page=2&search=a%20b',
            (string) $sent->getUri(),
        );
        self::assertSame('GET', $sent->getMethod());
        self::assertSame('application/json', $sent->getHeaderLine('Accept'));
        self::assertSame($result->requestId, $sent->getHeaderLine('X-Correlation-ID'));
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $result->requestId);
        self::assertSame(200, $result->status);
        self::assertSame('{"id":7}', $result->body);
        self::assertSame(['1'], $result->headers['X-WP-Total']);
    }

    public function testQueryStyleRootAndFormattedJsonBodyArePreserved(): void
    {
        $http = new RecordingClient(new Response(201, [], '{}'));
        $config = (new SiteConfig('https://example.test/blog'))
            ->withDiscoveredRestRoot('https://example.test/blog/?rest_route=/');
        $result = (new RequestExecutor($config, $http))->request(
            'POST',
            'wp/v2/posts',
            ['context' => 'edit'],
            ['content' => "<!-- wp:paragraph --><p>Tiếng Việt</p><!-- /wp:paragraph -->"],
        );

        self::assertSame(201, $result->status);
        $sent = $http->request;
        self::assertNotNull($sent);
        self::assertSame(
            'https://example.test/blog/?rest_route=/wp/v2/posts&context=edit',
            (string) $sent->getUri()
        );
        self::assertSame('application/json', $sent->getHeaderLine('Content-Type'));
        self::assertSame(
            '{"content":"<!-- wp:paragraph --><p>Tiếng Việt</p><!-- /wp:paragraph -->"}',
            (string) $sent->getBody(),
        );
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidRequests(): iterable
    {
        yield 'method' => ['TRACE', 'wp/v2/posts'];
        yield 'route traversal' => ['GET', 'wp/../secret'];
        yield 'absolute route' => ['GET', '/wp/v2/posts'];
        yield 'route query' => ['GET', 'wp/v2/posts?context=edit'];
    }

    #[DataProvider('invalidRequests')]
    public function testInvalidMethodOrRouteIsRejected(string $method, string $route): void
    {
        $this->expectException(WordPressSdkException::class);
        (new RequestExecutor(new SiteConfig('https://example.test'), new RecordingClient(new Response())))
            ->request($method, $route);
    }

    public function testNonFiniteQueryAndInvalidJsonBodyAreRejected(): void
    {
        $executor = new RequestExecutor(new SiteConfig('https://example.test'), new RecordingClient(new Response()));
        foreach ([['query' => ['value' => INF]], ['body' => ['value' => INF]]] as $case) {
            try {
                $executor->request('GET', 'wp/v2/posts', $case['query'] ?? [], $case['body'] ?? null);
                self::fail('Expected request validation failure.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
            }
        }
    }

    public function testStreamRejectsUnapprovedOrUnsafeHeadersBeforeTransport(): void
    {
        $http = new RecordingClient(new Response());
        $executor = new RequestExecutor(new SiteConfig('https://example.test'), $http);
        $stream = (new Psr17Factory())->createStream('bytes');
        $invalidHeaders = [
            ['X-Unsafe' => 'value'],
            ['Content-Type' => "text/plain\r\nX-Unsafe: value"],
            ['Content-Type' => ''],
        ];
        foreach ($invalidHeaders as $headers) {
            try {
                $executor->requestStream('POST', 'wp/v2/media', $stream, $headers);
                self::fail('Expected unsafe upload header rejection.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
            }
        }
        self::assertNull($http->request);
    }

    public function testMediaQuotaErrorHasStableCategoryWithoutBodyExposure(): void
    {
        $body = '{"code":"rest_upload_limited_space","message":"sdk-canary-secret"}';
        $http = new RecordingClient(new Response(400, [], $body));
        try {
            (new RequestExecutor(new SiteConfig('https://example.test'), $http))->request('POST', 'wp/v2/media');
            self::fail('Expected media quota failure.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.upload.quota', $error->errorCode());
            self::assertStringNotContainsString('sdk-canary-secret', (string) $error);
        }
    }

    public function testCoreDuplicateUserErrorsAreValidationEvenWhenWordPressReturnsFiveHundred(): void
    {
        foreach (['existing_user_login', 'existing_user_email'] as $wpCode) {
            $http = new RecordingClient(new Response(
                500,
                [],
                '{"code":"' . $wpCode . '","message":"sdk-canary-secret"}'
            ));
            try {
                (new RequestExecutor(new SiteConfig('https://example.test'), $http))->request('POST', 'wp/v2/users');
                self::fail('Expected duplicate user failure.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.validation.failed', $error->errorCode());
                self::assertStringNotContainsString('sdk-canary-secret', (string) $error);
            }
        }
    }

    public function testHttpFailureReportsOnlySafeContext(): void
    {
        $http = new RecordingClient(new Response(403, [], 'sdk-canary-secret'));
        try {
            (new RequestExecutor(new SiteConfig('https://example.test'), $http))->request('GET', 'wp/v2/posts');
            self::fail('Expected HTTP failure.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.auth.forbidden', $error->errorCode());
            self::assertSame(403, $error->getCode());
            self::assertSame('wp/v2/posts', $error->getContext()['route']);
            self::assertStringNotContainsString('sdk-canary-secret', (string) $error);
        }
    }

    public function testTransportFailureDoesNotExposeClientExceptionMessage(): void
    {
        $http = new class implements ClientInterface {
            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                throw new class ('sdk-canary-secret') extends RuntimeException implements ClientExceptionInterface {
                };
            }
        };
        try {
            (new RequestExecutor(new SiteConfig('https://example.test'), $http))->request('GET', 'wp/v2/posts');
            self::fail('Expected transport failure.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.transport.failed', $error->errorCode());
            self::assertNull($error->getPrevious());
            self::assertSame('wp/v2/posts', $error->getContext()['route']);
            self::assertStringNotContainsString('sdk-canary-secret', (string) $error);
        }
    }
}
