<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\FontFamilyDeletion;
use JOOservices\WordPressSdk\Dto\FontFamilyRecord;
use JOOservices\WordPressSdk\Dto\FontFamilyUpdate;
use JOOservices\WordPressSdk\Dto\FontFamilyWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Resource\FontFamiliesClient;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class FontFamiliesClientTest extends TestCase
{
    public function testCreateListGetUpdateAndDeleteUseStockRoutes(): void
    {
        $initial = self::record();
        $changed = self::record('Font tiếng Việt');
        $http = new QueueClient([
            self::response($initial, 201),
            self::response([$initial], 200, 1),
            self::response($initial),
            self::response($changed),
            self::response(['deleted' => true, 'previous' => $changed]),
        ]);
        $families = (new SiteClient('https://example.test', $http))->fontFamilies();
        $write = new FontFamilyWrite(['name' => 'JOO Font', 'slug' => 'joo-font', 'fontFamily' => 'system-ui']);
        $update = new FontFamilyUpdate(['name' => 'Font tiếng Việt']);

        self::assertSame($initial, $families->create($write)->data);
        $list = $families->list(['include' => [4], 'per_page' => 1]);
        self::assertSame(1, $list->total);
        self::assertSame($initial, $list->items[0]->data);
        self::assertSame($initial, $families->get(4, 'edit', ['font_family_settings'])->data);
        self::assertSame('Font tiếng Việt', $families->update(4, $update)->settings['name'] ?? null);
        $deleted = $families->delete(4);
        self::assertTrue($deleted->deleted);
        self::assertSame($changed, $deleted->record->data);

        self::assertSame('POST', $http->requests[0]->getMethod());
        self::assertSame('/wp-json/wp/v2/font-families', $http->requests[0]->getUri()->getPath());
        self::assertSame($write->toBody(), json_decode((string) $http->requests[0]->getBody(), true));
        self::assertSame('GET', $http->requests[1]->getMethod());
        self::assertSame('include%5B0%5D=4&per_page=1', $http->requests[1]->getUri()->getQuery());
        self::assertSame(
            'context=edit&_fields%5B0%5D=font_family_settings&_fields%5B1%5D=id',
            $http->requests[2]->getUri()->getQuery(),
        );
        self::assertSame('/wp-json/wp/v2/font-families/4', $http->requests[3]->getUri()->getPath());
        self::assertSame('POST', $http->requests[3]->getMethod());
        self::assertSame($update->toBody(), json_decode((string) $http->requests[3]->getBody(), true));
        self::assertSame('DELETE', $http->requests[4]->getMethod());
        self::assertSame('force=1', $http->requests[4]->getUri()->getQuery());
    }

    public function testPaginationOffsetAndSparseProjection(): void
    {
        $http = new QueueClient([
            self::response([['id' => 4]], 200, 1),
            self::response([['id' => 4]], 200, 1),
            self::response(['id' => 4]),
            self::response(['id' => 4]),
        ]);
        $families = (new SiteClient('https://example.test', $http))->fontFamilies();
        self::assertNull($families->page(['_fields' => 'theme_json_version'], 1)->items[0]->settings);
        self::assertSame(1, $families->list(['page' => '2', 'offset' => 1, '_fields' => ['id']])->number);
        self::assertSame(4, $families->get(4, fields: 'id')->id);
        self::assertSame(4, $families->get(4, fields: ['theme_json_version'])->id);
        self::assertStringContainsString('_fields=theme_json_version%2Cid', $http->requests[0]->getUri()->getQuery());
        self::assertStringContainsString('offset=1', $http->requests[1]->getUri()->getQuery());
    }

    public function testWritesValidateSettingsAndVersions(): void
    {
        foreach (
            [
            static fn() => new FontFamilyWrite([]),
            static fn() => new FontFamilyWrite(['name' => '', 'slug' => 'x', 'fontFamily' => 'x']),
            static fn() => new FontFamilyWrite(['name' => 'x', 'slug' => 'x', 'fontFamily' => 'x'], 4),
            static fn() => new FontFamilyWrite(['name' => 'x', 'slug' => 'x', 'fontFamily' => 'x', 'extra' => 1]),
            static fn() => new FontFamilyUpdate([]),
            static fn() => new FontFamilyUpdate(['slug' => 'new']),
            static fn() => new FontFamilyUpdate(['name' => ''], 4),
            static fn() => new FontFamilyUpdate(['name' => 3]),
            ] as $action
        ) {
            $this->assertSdkError($action, 'wordpresssdk.request.invalid');
        }
        self::assertSame(
            [
                'font_family_settings' => '{"name":"JOO","slug":"joo","fontFamily":"system-ui"}',
                'theme_json_version' => 2,
            ],
            (new FontFamilyWrite(['name' => 'JOO', 'slug' => 'joo', 'fontFamily' => 'system-ui'], 2))->toBody(),
        );
        self::assertSame(
            ['font_family_settings' => '{"preview":""}', 'theme_json_version' => 2],
            (new FontFamilyUpdate(['preview' => ''], 2))->toBody(),
        );
        $this->assertSdkError(
            static fn() => (new FontFamilyWrite([
                'name' => "\xff", 'slug' => 'joo', 'fontFamily' => 'system-ui',
            ]))->toBody(),
            'wordpresssdk.request.invalid',
        );
        $this->assertSdkError(
            static fn() => (new FontFamilyUpdate(['name' => "\xff"]))->toBody(),
            'wordpresssdk.request.invalid',
        );
    }

    public function testInvalidRequestsFailBeforeNetwork(): void
    {
        $http = new RecordingClient(self::response([]));
        $families = (new SiteClient('https://example.test', $http))->fontFamilies();
        $write = new FontFamilyUpdate(['name' => 'Changed']);
        foreach (
            [
            static fn() => $families->list(['page' => 0]),
            static fn() => $families->list(['page' => 'bad']),
            static fn() => $families->get(0),
            static fn() => $families->update(0, $write),
            static fn() => $families->delete(0),
            ] as $action
        ) {
            $this->assertSdkError($action, null);
        }
        self::assertNull($http->request);
    }

    public function testMalformedResponsesAndWrongIdsAreRejected(): void
    {
        foreach (
            [
            [static fn(FontFamiliesClient $c) => $c->create(new FontFamilyWrite([
                'name' => 'x', 'slug' => 'x', 'fontFamily' => 'x',
            ])), '[]'],
            [static fn(FontFamiliesClient $c) => $c->get(4), '{"id":5}'],
            [static fn(FontFamiliesClient $c) => $c->update(4, new FontFamilyUpdate(['name' => 'x'])), '{"id":5}'],
            [static fn(FontFamiliesClient $c) => $c->list(), '[{"id":4,"font_faces":["bad"]}]'],
            [static fn(FontFamiliesClient $c) => $c->delete(4), '{"deleted":true,"previous":{"id":5}}'],
            ] as [$action, $body]
        ) {
            $site = new SiteClient('https://example.test', new QueueClient([new Response(200, [], $body)]));
            $this->assertSdkError(static fn() => $action($site->fontFamilies()), 'wordpresssdk.response.invalid');
        }
        foreach (
            [
            ['id' => 4, 'font_family_settings' => ['bad']],
            ['id' => 4, 'font_family_settings' => ['name' => 3]],
            ['id' => 4, 'theme_json_version' => 4],
            ['id' => 4, 'font_faces' => ['4']],
            ['id' => 4, 0 => 'bad'],
            ['id' => 0],
            ] as $record
        ) {
            $this->assertSdkError(
                static fn() => FontFamilyRecord::fromWordPress($record),
                'wordpresssdk.response.invalid',
            );
        }
        $this->assertSdkError(static fn() => FontFamilyDeletion::fromWordPress([]), 'wordpresssdk.response.invalid');
        $this->assertSdkError(
            static fn() => FontFamilyDeletion::fromWordPress(['deleted' => true, 'id' => 4]),
            'wordpresssdk.response.invalid',
        );
        self::assertFalse(FontFamilyDeletion::fromWordPress(self::record())->deleted);
        self::assertSame([8], FontFamilyRecord::fromWordPress(['id' => 4, 'font_faces' => [8]])->fontFaces);
        $site = new SiteClient('https://example.test', new QueueClient([self::response(true)]));
        $this->assertSdkError(static fn() => $site->fontFamilies()->delete(4), 'wordpresssdk.response.invalid');
    }

    public function testWordPressErrorsRemainDistinct(): void
    {
        foreach (
            [
            [401, 'rest_forbidden', 'wordpresssdk.auth.unauthorized'],
            [403, 'rest_forbidden', 'wordpresssdk.auth.forbidden'],
            [404, 'rest_font_family_not_found', 'wordpresssdk.resource.missing'],
            [404, 'rest_no_route', 'wordpresssdk.route.unavailable'],
            ] as [$status, $wpCode, $sdkCode]
        ) {
            $site = new SiteClient('https://example.test', new QueueClient([
                new Response($status, [], self::json(['code' => $wpCode])),
            ]));
            $this->assertSdkError(static fn() => $site->fontFamilies()->get(4), $sdkCode);
        }
    }

    /** @return array<string, mixed> */
    private static function record(string $name = 'JOO Font'): array
    {
        return [
            'id' => 4,
            'font_family_settings' => ['name' => $name, 'slug' => 'joo-font', 'fontFamily' => 'system-ui'],
            'theme_json_version' => 3,
            'font_faces' => [],
        ];
    }

    /** @param mixed $data */
    private static function response(mixed $data, int $status = 200, ?int $total = null): Response
    {
        $headers = $total === null ? [] : ['X-WP-Total' => (string) $total, 'X-WP-TotalPages' => '1'];
        return new Response($status, $headers, self::json($data));
    }

    /** @param mixed $data */
    private static function json(mixed $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    private function assertSdkError(callable $action, ?string $code): void
    {
        try {
            $action();
            self::fail('Expected SDK error.');
        } catch (WordPressSdkException $error) {
            if ($code !== null) {
                self::assertSame($code, $error->errorCode());
            }
        }
    }
}
