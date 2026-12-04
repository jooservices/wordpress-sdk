<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\ApiResponse;
use JOOservices\WordPressSdk\Dto\HttpResult;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\DiscoverySequenceClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class ResponseContractTest extends TestCase
{
    public function testReadHydratesKnownAndUnknownJsonAndKeepsRequestId(): void
    {
        $site = new SiteClient('https://example.test', new RecordingClient(
            new Response(200, ['X-WP-Total' => '1'], '{"id":7,"future":{"value":true}}'),
        ));
        $response = $site->read('wp/v2/posts/7');
        self::assertSame(['id' => 7, 'future' => ['value' => true]], $response->data);
        self::assertSame(1, $response->total());
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $response->requestId);
        self::assertNull(ApiResponse::fromHttpResult(new HttpResult(204, '', [], 'rid'))->data);
    }

    public function testMalformedJsonNeverLeaksBody(): void
    {
        try {
            ApiResponse::fromHttpResult(new HttpResult(200, '{sdk-canary-secret', [], 'rid'));
            self::fail('Expected invalid JSON.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
            self::assertSame('rid', $error->getContext()['request_id']);
            self::assertStringNotContainsString('sdk-canary-secret', (string) $error);
        }
    }

    public function testStatusAndWordPressCodeProduceSafeCategories(): void
    {
        foreach (
            [
            [400, '{"code":"rest_invalid_param"}', 'wordpresssdk.validation.failed'],
            [422, '{}', 'wordpresssdk.validation.failed'],
            [401, 'not-json sdk-canary-secret', 'wordpresssdk.auth.unauthorized'],
            [403, '{}', 'wordpresssdk.auth.forbidden'],
            [404, '{"code":"rest_no_route"}', 'wordpresssdk.route.unavailable'],
            [404, '{"code":"rest_post_invalid_id"}', 'wordpresssdk.resource.missing'],
            [429, '{}', 'wordpresssdk.rate.limited'],
            [500, '{}', 'wordpresssdk.server.failed'],
            [418, '{}', 'wordpresssdk.http.failed'],
            ] as [$status, $body, $code]
        ) {
            try {
                (new SiteClient('https://example.test', new RecordingClient(
                    new Response($status, [], $body),
                )))->request('GET', 'wp/v2/posts');
                self::fail('Expected WordPress error.');
            } catch (WordPressSdkException $error) {
                self::assertSame($code, $error->errorCode());
                self::assertSame($status, $error->getCode());
                self::assertStringNotContainsString('sdk-canary-secret', (string) $error);
                self::assertArrayNotHasKey('wp_code', $error->getContext());
            }
        }
    }

    public function testNestedQueryFiltersAreEncodedAndInvalidValuesAreRejected(): void
    {
        $http = new RecordingClient(new Response(200, [], '{}'));
        $site = new SiteClient('https://example.test', $http);
        $site->read('wp/v2/posts', ['_fields' => ['id', 'title'], 'tax_relation' => ['terms' => [1, 2]]]);
        self::assertNotNull($http->request);
        self::assertSame(
            'https://example.test/wp-json/wp/v2/posts?_fields%5B0%5D=id&_fields%5B1%5D=title'
            . '&tax_relation%5Bterms%5D%5B0%5D=1&tax_relation%5Bterms%5D%5B1%5D=2',
            (string) $http->request->getUri(),
        );
        $tooDeep = 'leaf';
        for ($i = 0; $i < 34; ++$i) {
            $tooDeep = [$tooDeep];
        }
        foreach ([new \stdClass(), $tooDeep] as $invalid) {
            try {
                $site->read('wp/v2/posts', ['filter' => $invalid]);
                self::fail('Expected invalid filter.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
            }
        }
    }

    public function testSitePaginatorReturnsTypedPage(): void
    {
        $http = new DiscoverySequenceClient(new Response(
            200,
            ['X-WP-Total' => '1', 'X-WP-TotalPages' => '1'],
            '[{"id":7}]',
        ));
        $page = (new SiteClient('https://example.test', $http))
            ->paginate('wp/v2/posts', ['per_page' => 1])->page();
        self::assertSame([['id' => 7]], $page->items);
        self::assertSame(1, $page->totalPages);
    }
}
