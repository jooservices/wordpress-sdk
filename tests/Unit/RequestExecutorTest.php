<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Http\RequestExecutor;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use stdClass;

final class RequestExecutorTest extends TestCase
{
    public function testRequestEncodesQueryAndPreservesUnicodeJson(): void
    {
        $http = new RecordingClient(new Response(201, ['X-WP-Total' => '2'], '{"id":42,"title":"Xin chào"}'));
        $result = (new RequestExecutor('https://example.test/wp-json/', $http))
            ->request('post', 'wp/v2/posts', ['search' => 'một hai'], ['title' => 'Xin chào']);

        self::assertSame(201, $result->status);
        self::assertIsArray($result->data);
        self::assertSame(42, $result->data['id']);
        self::assertSame(2, $result->total());
        self::assertSame(
            'https://example.test/wp-json/wp/v2/posts?search=m%E1%BB%99t%20hai',
            (string) $http->request?->getUri(),
        );
        self::assertSame('{"title":"Xin chào"}', (string) $http->request?->getBody());
        self::assertSame('application/json', $http->request?->getHeaderLine('Content-Type'));
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $http->request->getHeaderLine('X-Correlation-ID'));
    }

    public function testRouteCannotEscapeConfiguredRestRoot(): void
    {
        $http = new RecordingClient(new Response(200, [], '{}'));
        $this->expectException(WordPressSdkException::class);
        (new RequestExecutor('https://example.test/wp-json/', $http))->request('GET', '../secrets');
    }

    public function testPermissionFailureHasStableRedactedContext(): void
    {
        $http = new RecordingClient(new Response(403, [], '{"code":"rest_forbidden","message":"secret body"}'));
        try {
            (new RequestExecutor('https://example.test/wp-json/', $http))->request('GET', 'wp/v2/users');
            self::fail('Expected a WordPress SDK exception.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.auth.forbidden', $error->errorCode());
            self::assertSame('wp/v2/users', $error->getContext()['route']);
            self::assertSame($http->request?->getHeaderLine('X-Correlation-ID'), $error->getContext()['request_id']);
            self::assertStringNotContainsString('secret body', $error->getMessage());
        }
    }

    public function testWordPressSpecificFailuresHaveStableCategoriesWithoutLeakingMessages(): void
    {
        foreach (
            [
                [413, null, 'wordpresssdk.upload.toolarge'],
                [400, 'rest_upload_file_too_big', 'wordpresssdk.upload.toolarge'],
                [400, 'rest_upload_image_type_not_supported', 'wordpresssdk.upload.unsupported'],
                [500, 'rest_upload_sideload_error', 'wordpresssdk.upload.rejected'],
                [400, 'rest_upload_limited_space', 'wordpresssdk.upload.quota'],
                [400, 'rest_upload_user_quota_exceeded', 'wordpresssdk.upload.quota'],
                [501, 'rest_trash_not_supported', 'wordpresssdk.resource.trashunsupported'],
            ] as [$status, $wpCode, $expected]
        ) {
            $body = json_encode(['code' => $wpCode, 'message' => 'private upload detail'], JSON_THROW_ON_ERROR);
            $http = new RecordingClient(new Response($status, [], $body));
            try {
                (new RequestExecutor('https://example.test/wp-json/', $http))->request('POST', 'wp/v2/media');
                self::fail('Expected a WordPress exception.');
            } catch (WordPressSdkException $error) {
                self::assertSame($expected, $error->errorCode());
                self::assertSame($wpCode, $error->getContext()['wp_code'] ?? null);
                self::assertStringNotContainsString('private upload detail', $error->getMessage());
            }
        }
    }

    public function testInvalidResponseJsonFailsClearly(): void
    {
        $http = new RecordingClient(new Response(200, [], '<html>error</html>'));
        $this->expectException(WordPressSdkException::class);
        (new RequestExecutor('https://example.test/wp-json/', $http))->request('GET', 'wp/v2/posts');
    }

    public function testUnserializableBodyFailsBeforeNetwork(): void
    {
        $http = new RecordingClient(new Response(200, [], '{}'));
        try {
            (new RequestExecutor('https://example.test/wp-json/', $http))
                ->request('POST', 'wp/v2/posts', body: ['broken' => NAN]);
            self::fail('Expected a serialization error.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
            self::assertNull($http->request);
        }
    }

    public function testTransportExceptionIsWrappedWithoutRequestBody(): void
    {
        $http = new class implements ClientInterface {
            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                throw new class ('sdk-canary-secret') extends RuntimeException implements ClientExceptionInterface {
                };
            }
        };

        try {
            (new RequestExecutor('https://example.test/wp-json/', $http))->request('GET', 'wp/v2/posts');
            self::fail('Expected a transport exception.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.transport.failed', $error->errorCode());
            self::assertSame('wp/v2/posts', $error->getContext()['route']);
            self::assertNull($error->getPrevious());
            self::assertStringNotContainsString('sdk-canary-secret', (string) $error);
            self::assertStringNotContainsString(
                'sdk-canary-secret',
                json_encode($error->toLogArray(), JSON_THROW_ON_ERROR),
            );
        }
    }

    public function testScalarAndEmptyResponsesAreHandledSeparately(): void
    {
        $empty = new RecordingClient(new Response(204));
        $result = (new RequestExecutor('https://example.test/wp-json/', $empty))->request('DELETE', 'wp/v2/posts/1');
        self::assertSame([], $result->data);

        $scalar = new RecordingClient(new Response(200, [], 'true'));
        self::assertTrue((new RequestExecutor('https://example.test/wp-json/', $scalar))
            ->request('GET', 'wp/v2/abilities/example/run')->data);
    }

    public function testHttpFailureCategoriesAreStable(): void
    {
        foreach (
            [
                401 => 'wordpresssdk.auth.unauthorized',
                400 => 'wordpresssdk.validation.failed',
                404 => 'wordpresssdk.resource.missing',
                422 => 'wordpresssdk.validation.failed',
                429 => 'wordpresssdk.rate.limited',
                409 => 'wordpresssdk.api.failed',
                500 => 'wordpresssdk.server.failed',
            ] as $status => $expected
        ) {
            $http = new RecordingClient(new Response($status, [], '{"code":"rest_error"}'));
            try {
                (new RequestExecutor('https://example.test/wp-json/', $http))->request('GET', 'wp/v2/posts');
                self::fail('Expected an HTTP exception.');
            } catch (WordPressSdkException $error) {
                self::assertSame($expected, $error->errorCode());
                self::assertSame($status, $error->getCode());
            }
        }
    }

    public function testNonJsonHttpErrorsKeepPermissionCategory(): void
    {
        foreach (
            [
                [401, '<html>proxy login</html>', 'wordpresssdk.auth.unauthorized'],
                [403, 'true', 'wordpresssdk.auth.forbidden'],
            ] as [$status, $body, $expected]
        ) {
            $http = new RecordingClient(new Response($status, [], $body));
            try {
                (new RequestExecutor('https://example.test/wp-json/', $http))->request('GET', 'wp/v2/posts');
                self::fail('Expected an HTTP exception.');
            } catch (WordPressSdkException $error) {
                self::assertSame($expected, $error->errorCode());
                self::assertSame($status, $error->getCode());
                self::assertNull($error->getContext()['wp_code']);
                self::assertStringNotContainsString($body, $error->getMessage());
            }
        }
    }

    public function testQueryStyleRestRootKeepsRouteAndAdditionalParameters(): void
    {
        $http = new RecordingClient(new Response(200, [], '{}'));
        (new RequestExecutor('https://example.test/?rest_route=/', $http))
            ->request('GET', 'wp/v2/posts', ['page' => 2]);

        self::assertSame(
            'https://example.test/?rest_route=/wp/v2/posts&page=2',
            (string) $http->request?->getUri(),
        );
    }

    public function testNestedWordPressFiltersAreEncodedWithoutLosingValues(): void
    {
        $http = new RecordingClient(new Response(200, [], '[]'));
        (new RequestExecutor('https://example.test/wp-json/', $http))->request('GET', 'wp/v2/posts', [
            'include' => [2, 3],
            'categories' => ['terms' => [4, 5], 'operator' => 'AND'],
        ]);

        self::assertSame(
            'https://example.test/wp-json/wp/v2/posts?include%5B0%5D=2&include%5B1%5D=3'
                . '&categories%5Bterms%5D%5B0%5D=4&categories%5Bterms%5D%5B1%5D=5'
                . '&categories%5Boperator%5D=AND',
            (string) $http->request?->getUri(),
        );
    }

    public function testQueryRejectsUnsupportedValuesBeforeNetwork(): void
    {
        foreach ([['include' => [new stdClass()]], ['score' => NAN]] as $query) {
            $http = new RecordingClient(new Response(200, [], '[]'));
            try {
                (new RequestExecutor('https://example.test/wp-json/', $http))
                    ->request('GET', 'wp/v2/posts', $query);
                self::fail('Expected an invalid query exception.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
                self::assertNull($http->request);
            }
        }
    }

    public function testRecursiveAndExcessivelyNestedQueriesFailBeforeNetwork(): void
    {
        $recursive = ['search' => 'hello'];
        $recursive['loop'] = &$recursive;
        $deep = 'hello';
        for ($level = 0; $level < 34; $level++) {
            $deep = ['nested' => $deep];
        }
        foreach ([$recursive, ['deep' => $deep]] as $query) {
            $http = new RecordingClient(new Response(200, [], '[]'));
            try {
                (new RequestExecutor('https://example.test/wp-json/', $http))
                    ->request('GET', 'wp/v2/posts', $query);
                self::fail('Expected an invalid nested query exception.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
                self::assertNull($http->request);
            }
        }
    }
}
