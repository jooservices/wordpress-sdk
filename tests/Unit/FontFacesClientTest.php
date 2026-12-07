<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\FontFaceDeletion;
use JOOservices\WordPressSdk\Dto\FontFaceRecord;
use JOOservices\WordPressSdk\Dto\FontFaceWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Resource\FontFacesClient;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use PHPUnit\Framework\TestCase;

final class FontFacesClientTest extends TestCase
{
    public function testCrudAndProjectionUseChildRoutes(): void
    {
        $record = self::record();
        $http = new QueueClient([
            self::response($record, 201),
            self::response([$record], 200, 1),
            self::response($record),
            self::response(['deleted' => true, 'previous' => $record]),
        ]);
        $faces = (new SiteClient('https://example.test', $http))->fontFaces(4);
        $write = new FontFaceWrite(['fontFamily' => 'JOO', 'src' => 'https://example.test/a.ttf']);
        self::assertSame($record, $faces->create($write)->data);
        self::assertSame(1, $faces->page(['per_page' => 1], 1)->total);
        self::assertSame(8, $faces->get(8, 'edit', 'font_face_settings')->id);
        self::assertTrue($faces->delete(8)->deleted);
        self::assertSame('POST', $http->requests[0]->getMethod());
        self::assertSame('/wp-json/wp/v2/font-families/4/font-faces', $http->requests[0]->getUri()->getPath());
        self::assertSame($write->toBody(), json_decode((string) $http->requests[0]->getBody(), true));
        self::assertStringContainsString('per_page=1', $http->requests[1]->getUri()->getQuery());
        self::assertStringContainsString(
            '_fields=font_face_settings%2Cid%2Cparent',
            $http->requests[2]->getUri()->getQuery(),
        );
        self::assertSame('/wp-json/wp/v2/font-families/4/font-faces/8', $http->requests[3]->getUri()->getPath());
        self::assertSame('force=1', $http->requests[3]->getUri()->getQuery());
    }

    public function testUploadSendsRealMultipartFileAndRestoresCallerStream(): void
    {
        $http = new class implements ClientInterface {
            public ?RequestInterface $request = null;
            public string $body = '';

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->request = $request;
                $this->body = (string) $request->getBody();
                return new Response(201, [], json_encode(FontFacesClientTest::record(), JSON_THROW_ON_ERROR));
            }
        };
        $faces = (new SiteClient('https://example.test', $http))->fontFaces(4);
        $write = FontFaceWrite::forUpload(['fontFamily' => 'JOO']);
        $source = (new \Nyholm\Psr7\Factory\Psr17Factory())->createStream('prefix-font-content');
        $source->seek(7);
        self::assertSame(8, $faces->uploadStream($source, 'a.ttf', 'font/ttf', $write)->id);
        self::assertSame(7, $source->tell());
        $request = $http->request;
        self::assertNotNull($request);
        self::assertSame('POST', $request->getMethod());
        self::assertStringStartsWith('multipart/form-data; boundary=', $request->getHeaderLine('Content-Type'));
        $body = $http->body;
        self::assertStringContainsString('name="font_face_settings"', $body);
        self::assertStringContainsString('"src":"file-0"', $body);
        self::assertStringContainsString('name="file-0"; filename="a.ttf"', $body);
        self::assertStringContainsString('font-content', $body);
    }

    public function testOffsetStringPageAndArrayProjectionKeepIdentity(): void
    {
        $http = new QueueClient([
            self::response([['id' => 8, 'parent' => 4]], 200, 1),
            self::response(['id' => 8, 'parent' => 4]),
        ]);
        $faces = (new SiteClient('https://example.test', $http))->fontFaces(4);
        $page = $faces->list(['page' => '2', 'offset' => 1, '_fields' => ['font_face_settings']]);
        self::assertSame(1, $page->number);
        self::assertSame(8, $page->items[0]->id);
        self::assertSame(8, $faces->get(8, fields: ['id', 'parent'])->id);
        self::assertStringContainsString('offset=1', $http->requests[0]->getUri()->getQuery());
        self::assertStringContainsString('_fields%5B1%5D=id', $http->requests[0]->getUri()->getQuery());
        self::assertStringContainsString('_fields%5B2%5D=parent', $http->requests[0]->getUri()->getQuery());
        self::assertStringNotContainsString('_fields%5B2%5D=', $http->requests[1]->getUri()->getQuery());
    }

    public function testUploadBytesAndInvalidUploads(): void
    {
        $http = new QueueClient([self::response(self::record(), 201)]);
        $faces = (new SiteClient('https://example.test', $http))->fontFaces(4);
        $upload = FontFaceWrite::forUpload(['fontFamily' => 'JOO']);
        self::assertSame(8, $faces->uploadBytes('bytes', 'a.woff2', 'font/woff2', $upload)->id);
        foreach (
            [
                ['a.ttf', 'font/woff2', $upload, null],
                ['a.xyz', 'font/ttf', $upload, null],
                ['a.ttf', 'font/ttf', new FontFaceWrite(['fontFamily' => 'JOO', 'src' => 'a']), null],
            ] as [$filename, $mimeType, $write, $maxBytes]
        ) {
            $this->assertSdkError(
                static fn() => $faces->uploadBytes('bytes', $filename, $mimeType, $write, $maxBytes),
                'wordpresssdk.request.invalid',
            );
        }
        $this->assertSdkError(
            static fn() => $faces->uploadBytes('bytes', 'a.ttf', 'font/ttf', $upload, 1),
            'wordpresssdk.upload.toolarge',
        );
        self::assertCount(1, $http->requests);
    }

    public function testSettingsAndRecordsRejectMalformedData(): void
    {
        foreach (
            [
                static fn() => new FontFaceWrite([]),
                static fn() => new FontFaceWrite(['fontFamily' => '', 'src' => 'a']),
                static fn() => new FontFaceWrite(['fontFamily' => 'JOO', 'src' => '']),
                static fn() => new FontFaceWrite(['fontFamily' => 'JOO', 'src' => []]),
                static fn() => new FontFaceWrite(['fontFamily' => 'JOO', 'src' => ['a', '']]),
                static fn() => new FontFaceWrite(['fontFamily' => 'JOO', 'src' => 1]),
                static fn() => new FontFaceWrite(['fontFamily' => 'JOO', 'src' => 'a'], 4),
                static fn() => FontFaceWrite::forUpload(['fontFamily' => 'JOO', 'src' => 'a']),
                static fn() => (new FontFaceWrite(['fontFamily' => 'JOO', 'src' => "\xff"]))->toBody(),
            ] as $action
        ) {
            $this->assertSdkError($action, 'wordpresssdk.request.invalid');
        }
        self::assertSame('file-0', FontFaceWrite::forUpload(['fontFamily' => 'JOO'], 2)->settings['src']);
        $sources = new FontFaceWrite(['fontFamily' => 'JOO', 'src' => ['a', 'b']]);
        self::assertSame(['a', 'b'], $sources->settings['src']);
        foreach (
            [
                ['id' => 0, 'parent' => 4],
                ['id' => 8, 'parent' => 0],
                ['id' => 8, 'parent' => 4, 'font_face_settings' => []],
            ['id' => 8, 'parent' => 4, 'font_face_settings' => ['fontFamily' => 'JOO', 0 => 'bad']],
                ['id' => 8, 'parent' => 4, 'theme_json_version' => 9],
                ['id' => 8, 'parent' => 4, 0 => 'bad'],
            ] as $data
        ) {
            $this->assertSdkError(static fn() => FontFaceRecord::fromWordPress($data), 'wordpresssdk.response.invalid');
        }
        $this->assertSdkError(static fn() => FontFaceDeletion::fromWordPress([]), 'wordpresssdk.response.invalid');
        $this->assertSdkError(
            static fn() => FontFaceDeletion::fromWordPress(['deleted' => true]),
            'wordpresssdk.response.invalid',
        );
        self::assertFalse(FontFaceDeletion::fromWordPress(self::record())->deleted);
    }

    public function testInvalidRequestsAndResponsesAreRejected(): void
    {
        $http = new RecordingClient(self::response([]));
        $site = new SiteClient('https://example.test', $http);
        $this->assertSdkError(static fn() => $site->fontFaces(0), 'wordpresssdk.request.invalid');
        $faces = $site->fontFaces(4);
        foreach (
            [
                static fn() => $faces->list(['page' => 0]),
                static fn() => $faces->list(['page' => 'bad']),
                static fn() => $faces->get(0),
                static fn() => $faces->delete(0),
            ] as $action
        ) {
            $this->assertSdkError($action, null);
        }
        self::assertNull($http->request);
        foreach (
            [
                [static fn(FontFacesClient $c) => $c->create(
                    new FontFaceWrite(['fontFamily' => 'JOO', 'src' => 'a']),
                ), '[]'],
                [static fn(FontFacesClient $c) => $c->get(8), '{"id":9,"parent":4}'],
                [static fn(FontFacesClient $c) => $c->get(8), '{"id":8,"parent":9}'],
                [static fn(FontFacesClient $c) => $c->list(), '[{"id":8,"parent":9}]'],
                [static fn(FontFacesClient $c) => $c->delete(8), '{"deleted":true,"previous":{"id":9,"parent":4}}'],
                [static fn(FontFacesClient $c) => $c->delete(8), 'true'],
            ] as [$action, $body]
        ) {
            $client = (new SiteClient('https://example.test', new QueueClient([
                new Response(200, [], $body),
            ])))->fontFaces(4);
            $this->assertSdkError(static fn() => $action($client), 'wordpresssdk.response.invalid');
        }
    }

    /** @return array<string, mixed> */
    public static function record(): array
    {
        return [
            'id' => 8,
            'parent' => 4,
            'font_face_settings' => ['fontFamily' => 'JOO', 'src' => 'https://example.test/a.ttf'],
            'theme_json_version' => 3,
        ];
    }

    private static function response(mixed $data, int $status = 200, ?int $total = null): Response
    {
        $headers = $total === null ? [] : ['X-WP-Total' => (string) $total, 'X-WP-TotalPages' => '1'];
        return new Response($status, $headers, json_encode($data, JSON_THROW_ON_ERROR));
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
