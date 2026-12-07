<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\TermWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Resource\TaxonomyTermsClient;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class PatternCategoriesClientTest extends TestCase
{
    public function testSevenOperationsUseExactStockRouteAndMethods(): void
    {
        $record = '{"id":9,"name":"Pattern","taxonomy":"wp_pattern_category"}';
        $http = new QueueClient([
            new Response(201, [], $record),
            new Response(200, ['X-WP-Total' => '1', 'X-WP-TotalPages' => '1'], '[' . $record . ']'),
            new Response(200, [], $record),
            new Response(200, [], $record),
            new Response(200, [], $record),
            new Response(200, [], $record),
            new Response(200, [], '{"deleted":true,"previous":' . $record . '}'),
        ]);
        $terms = new TaxonomyTermsClient(
            new SiteClient('https://example.test', $http),
            'wp/v2/wp_pattern_category',
            'wp_pattern_category',
            false,
        );
        self::assertSame(9, $terms->create(new TermWrite(name: 'Pattern'))->id);
        self::assertSame(9, $terms->list(['include' => [9], '_fields' => 'name'])->items[0]->id);
        self::assertSame(9, $terms->get(9, 'edit', 'name')->id);
        foreach (['update', 'replace', 'patch'] as $method) {
            self::assertSame(9, $terms->{$method}(9, new TermWrite(description: $method))->id);
        }
        self::assertSame(9, $terms->delete(9)->record->id);
        self::assertSame(['POST', 'GET', 'GET', 'POST', 'PUT', 'PATCH', 'DELETE'], array_map(
            static fn($request): string => $request->getMethod(),
            $http->requests,
        ));
        self::assertSame('/wp-json/wp/v2/wp_pattern_category', $http->requests[0]->getUri()->getPath());
        self::assertSame('/wp-json/wp/v2/wp_pattern_category/9', $http->requests[6]->getUri()->getPath());
        self::assertSame('{"name":"Pattern"}', (string) $http->requests[0]->getBody());
        self::assertSame('{"description":"patch"}', (string) $http->requests[5]->getBody());
        self::assertSame('force=1', $http->requests[6]->getUri()->getQuery());
        self::assertStringContainsString('_fields=name%2Cid', $http->requests[1]->getUri()->getQuery());
    }

    public function testPatternCategoryValidationAndResponseTaxonomy(): void
    {
        $http = new RecordingClient(new Response(200, [], '{"id":9,"taxonomy":"category"}'));
        $terms = new TaxonomyTermsClient(
            new SiteClient('https://example.test', $http),
            'wp/v2/wp_pattern_category',
            'wp_pattern_category',
            false,
        );
        foreach (
            [
            static fn() => $terms->get(0),
            static fn() => $terms->create(new TermWrite(name: 'Bad', parent: 1)),
            static fn() => $terms->patch(9, new TermWrite(additional: ['id' => 10])),
            ] as $action
        ) {
            try {
                $action();
                self::fail('Expected invalid pattern-category request.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
            }
        }
        self::assertNull($http->request);
        try {
            $terms->get(9);
            self::fail('Expected taxonomy mismatch.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
        }
    }

    public function testWordPressPermissionAndMissingErrorsRemainDistinct(): void
    {
        $cases = [
            [401, 'rest_forbidden', 'wordpresssdk.auth.unauthorized'],
            [403, 'rest_forbidden', 'wordpresssdk.auth.forbidden'],
            [404, 'rest_term_invalid', 'wordpresssdk.resource.missing'],
        ];
        foreach ($cases as [$status, $wordPressCode, $sdkCode]) {
            $http = new QueueClient([new Response($status, [], '{"code":"' . $wordPressCode . '"}')]);
            $terms = new TaxonomyTermsClient(
                new SiteClient('https://example.test', $http),
                'wp/v2/wp_pattern_category',
                'wp_pattern_category',
                false,
            );
            try {
                $terms->get(9);
                self::fail('Expected WordPress error.');
            } catch (WordPressSdkException $error) {
                self::assertSame($sdkCode, $error->errorCode());
            }
        }
    }
}
