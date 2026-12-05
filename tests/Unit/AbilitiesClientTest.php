<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\AbilityCategoryRecord;
use JOOservices\WordPressSdk\Dto\AbilityInput;
use JOOservices\WordPressSdk\Dto\AbilityRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class AbilitiesClientTest extends TestCase
{
    public function testListDetailAndCategoriesPreserveWordPressMetadata(): void
    {
        $ability = ['name' => 'core/get-site-info', 'label' => 'Site', 'category' => 'site',
            'meta' => ['annotations' => ['readonly' => true]], 'input_schema' => ['type' => 'object']];
        $category = ['slug' => 'site', 'label' => 'Site', 'meta' => ['icon' => 'wordpress']];
        $http = new QueueClient([
            new Response(200, ['X-WP-Total' => '1', 'X-WP-TotalPages' => '1'], self::json([$ability])),
            new Response(200, [], self::json($ability)),
            new Response(200, ['X-WP-Total' => '1'], self::json([$category])),
            new Response(200, [], self::json($category)),
        ]);
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->abilities();

        $page = $client->list(1, ['category' => 'site']);
        self::assertSame(1, $page->total);
        self::assertInstanceOf(AbilityRecord::class, $page->items[0]);
        self::assertSame($ability, $page->items[0]->data);
        self::assertSame(['type' => 'object'], $client->get('core/get-site-info')->inputSchema);
        self::assertInstanceOf(AbilityCategoryRecord::class, $client->categories()->items[0]);
        self::assertSame($category, $client->getCategory('site')->data);
        self::assertSame('category=site&page=1', $http->requests[0]->getUri()->getQuery());
        self::assertSame(
            '/wp-json/wp-abilities/v1/abilities/core/get-site-info',
            $http->requests[1]->getUri()->getPath(),
        );
    }

    public function testRunSelectsMethodsFromLiveAnnotations(): void
    {
        foreach (
            [
                ['readonly' => true, 'GET'],
                ['destructive' => true, 'idempotent' => true, 'DELETE'],
                ['destructive' => false, 'POST'],
            ] as $case
        ) {
            $method = array_pop($case);
            $http = new QueueClient([
                new Response(200, [], self::json([
                    'name' => 'joowp/echo', 'label' => 'Echo', 'category' => 'sdk-fixture',
                    'meta' => ['annotations' => $case],
                ])),
                new Response(200, [], '{"ok":true}'),
            ]);
            $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->abilities();
            self::assertSame(['ok' => true], $client->run('joowp/echo', AbilityInput::of(['value' => 'hello']))->data);
            self::assertSame($method, $http->requests[1]->getMethod());
            if ($method === 'POST') {
                self::assertSame('{"input":{"value":"hello"}}', (string) $http->requests[1]->getBody());
            } else {
                self::assertSame('input%5Bvalue%5D=hello', $http->requests[1]->getUri()->getQuery());
            }
        }
    }

    public function testInvalidIdentifiersAndPageFailBeforeNetwork(): void
    {
        $http = new RecordingClient(new Response(200, [], '{}'));
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->abilities();
        foreach (
            [
                [static fn() => $client->get('../secret'), 'wordpresssdk.request.invalid'],
                [static fn() => $client->getCategory('Bad Slug'), 'wordpresssdk.request.invalid'],
                [static fn() => $client->list(0), 'wordpresssdk.pagination.invalid'],
                [static fn() => $client->categories(1, ['page' => 2]), 'wordpresssdk.pagination.invalid'],
                [static fn() => $client->runWithMethod('joowp/echo', 'TRACE'), 'wordpresssdk.request.invalid'],
            ] as [$action, $expected]
        ) {
            try {
                $action();
                self::fail('Expected SDK validation error.');
            } catch (WordPressSdkException $error) {
                self::assertSame($expected, $error->errorCode());
            }
        }
        self::assertNull($http->request);
    }

    public function testMalformedAbilityResponsesAreRejected(): void
    {
        foreach (
            [
                ['[]', 'get'],
                ['{"label":"Missing name","category":"site"}', 'get'],
                ['{"name":"core/get-site-info","label":"Site","category":"site","meta":"bad"}', 'get'],
                ['{"name":"other/name","label":"Other","category":"site"}', 'get'],
                ['[]', 'getCategory'],
                ['{"slug":"site","label":17}', 'getCategory'],
                ['{"slug":"other","label":"Other"}', 'getCategory'],
            ] as [$body, $operation]
        ) {
            $http = new QueueClient([new Response(200, [], $body)]);
            $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->abilities();
            try {
                $operation === 'get' ? $client->get('core/get-site-info') : $client->getCategory('site');
                self::fail('Expected malformed Ability response to fail.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
            }
        }
    }

    public function testNestedAnnotationAndNumericTopLevelKeysAreRejected(): void
    {
        $badAnnotation = [
            'name' => 'joowp/echo', 'label' => 'Echo', 'category' => 'sdk-fixture',
            'meta' => ['annotations' => 'bad'],
        ];
        $http = new QueueClient([new Response(200, [], self::json($badAnnotation))]);
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->abilities();
        try {
            $client->run('joowp/echo');
            self::fail('Expected malformed annotations to fail.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
        }

        foreach (
            [
                [static fn() => AbilityRecord::fromWordPress([
                    'name' => 'joowp/echo', 'label' => 'Echo', 'category' => 'sdk-fixture', 0 => 'bad',
                ])],
                [static fn() => AbilityCategoryRecord::fromWordPress([
                    'slug' => 'site', 'label' => 'Site', 0 => 'bad',
                ])],
            ] as [$action]
        ) {
            try {
                $action();
                self::fail('Expected numeric top-level key to fail.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
            }
        }
    }

    public function testExplicitMethodsPreserveInputTransportAndWordPressRejection(): void
    {
        $http = new QueueClient([
            new Response(200, [], '{"ok":true}'),
            new Response(405, [], '{"code":"rest_ability_invalid_method"}'),
        ]);
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->abilities();
        self::assertSame(
            ['ok' => true],
            $client->runWithMethod('joowp/echo', 'PATCH', AbilityInput::of(['text' => 'đậm']))->data,
        );
        self::assertSame('PATCH', $http->requests[0]->getMethod());
        self::assertSame('{"input":{"text":"đậm"}}', (string) $http->requests[0]->getBody());
        try {
            $client->runWithMethod('joowp/echo', 'PUT');
            self::fail('Expected WordPress 405.');
        } catch (WordPressSdkException $error) {
            self::assertSame(405, $error->getCode());
            self::assertSame('wordpresssdk.http.failed', $error->errorCode());
        }
    }

    /** @param mixed $value */
    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }
}
