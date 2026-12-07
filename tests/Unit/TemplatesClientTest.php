<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\TemplateRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class TemplatesClientTest extends TestCase
{
    public function testTemplateAndPartReadsPreserveContentAndExactIds(): void
    {
        $kinds = [
            ['templates', 'wp_template', 'twentytwentyfive//404', 'wp/v2/templates'],
            ['templateParts', 'wp_template_part', 'twentytwentyfive//header', 'wp/v2/template-parts'],
        ];
        foreach ($kinds as [$method, $type, $id, $route]) {
            $record = self::record($id, $type);
            $json = json_encode($record, JSON_THROW_ON_ERROR);
            $http = new QueueClient([
                new Response(200, [], '[' . $json . ']'),
                new Response(200, [], $json),
            ]);
            $client = new SiteClient(new SiteConfig('https://example.test'), $http);
            $items = $client->$method()->list(['context' => 'edit', 'area' => 'header']);
            self::assertCount(1, $items);
            self::assertInstanceOf(TemplateRecord::class, $items[0]);
            self::assertSame($record, $items[0]->data);
            self::assertSame($type, $items[0]->type);
            self::assertSame('twentytwentyfive', $items[0]->theme);
            self::assertSame('<p><strong>Văn bản</strong></p>', $items[0]->content?->raw);
            self::assertSame('Header', $items[0]->title?->raw);
            self::assertNull($items[0]->origin);
            self::assertSame('header', $items[0]->area);
            self::assertSame(0, $items[0]->wpId);
            self::assertSame('/wp-json/' . $route, $http->requests[0]->getUri()->getPath());
            self::assertSame('context=edit&area=header', $http->requests[0]->getUri()->getQuery());

            $item = $client->$method()->get($id, ['context' => 'edit']);
            self::assertSame($record, $item->data);
            self::assertSame('/wp-json/' . $route . '/' . $id, $http->requests[1]->getUri()->getPath());
            self::assertSame('context=edit', $http->requests[1]->getUri()->getQuery());
        }
    }

    public function testEmptyCollectionAndSparseItem(): void
    {
        $id = 'vendor/child//single';
        $http = new QueueClient([
            new Response(200, [], '[]'),
            new Response(200, [], json_encode(['id' => $id, 'type' => 'wp_template'], JSON_THROW_ON_ERROR)),
        ]);
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->templates();
        self::assertSame([], $client->list());
        $record = $client->get($id, ['_fields' => 'id,type']);
        self::assertSame($id, $record->id);
        self::assertNull($record->content);
        self::assertNull($record->title);
        self::assertNull($record->wpId);
        self::assertSame('/wp-json/wp/v2/templates/vendor/child//single', $http->requests[1]->getUri()->getPath());
    }

    public function testInvalidIdsFailBeforeHttp(): void
    {
        $invalid = ['', '404', '../secret//x', 'theme//..', 'theme//.', 'theme///x', 'theme//x/y', 'theme//x?bad'];
        foreach ($invalid as $id) {
            $http = new RecordingClient(new Response(200, [], '{}'));
            $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->templates();
            self::assertError(static fn() => $client->get($id), 'wordpresssdk.request.invalid');
            self::assertNull($http->request);
        }
    }

    public function testMalformedResponsesAndTypeMismatches(): void
    {
        $id = 'theme//single';
        foreach (['null', '[null]', '[[]]', '[{}]'] as $body) {
            $http = new QueueClient([new Response(200, [], $body)]);
            self::assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))->templates()->list(),
                'wordpresssdk.response.invalid',
            );
        }
        foreach (['[]', '{}', '{"id":"other//single","type":"wp_template"}'] as $body) {
            $http = new QueueClient([new Response(200, [], $body)]);
            self::assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))->templates()->get($id),
                'wordpresssdk.response.invalid',
            );
        }
        $invalid = [
            ['id' => '', 'type' => 'wp_template'],
            ['id' => 1, 'type' => 'wp_template'],
            ['id' => $id, 'type' => 'wp_template_part'],
            ['id' => $id, 'type' => 'wp_template', 'wp_id' => -1],
            ['id' => $id, 'type' => 'wp_template', 'wp_id' => '1'],
            ['id' => $id, 'type' => 'wp_template', 'origin' => []],
            ['id' => $id, 'type' => 'wp_template', 'content' => 'bad'],
            ['id' => $id, 'type' => 'wp_template', 'title' => ['raw' => false]],
            [0 => 'bad', 'id' => $id, 'type' => 'wp_template'],
        ];
        foreach ($invalid as $data) {
            self::assertError(
                static fn() => TemplateRecord::fromWordPress($data, 'wp_template'),
                'wordpresssdk.response.invalid',
            );
        }
    }

    /** @return array<string, mixed> */
    private static function record(string $id, string $type): array
    {
        return [
            'id' => $id,
            'type' => $type,
            'theme' => 'twentytwentyfive',
            'slug' => 'header',
            'title' => ['raw' => 'Header', 'rendered' => 'Header'],
            'content' => ['raw' => '<p><strong>Văn bản</strong></p>'],
            'status' => 'publish', 'source' => 'theme', 'origin' => null,
            'area' => 'header', 'wp_id' => 0, 'future' => ['nested' => true],
        ];
    }

    /** @param callable(): mixed $action */
    private static function assertError(callable $action, string $code): void
    {
        try {
            $action();
            self::fail('Expected SDK error');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
        }
    }
}
