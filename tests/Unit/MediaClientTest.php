<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\MediaWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class MediaClientTest extends TestCase
{
    public function testBinaryUploadMetadataCrudAndActionsUseExpectedRoutes(): void
    {
        $http = new QueueClient([
            self::record(201, 5),
            new Response(200, ['X-WP-Total' => '1'], '[{"id":5}]'),
            new Response(200, [], '[{"id":5}]'),
            self::record(200, 5),
            self::record(200, 5),
            self::record(200, 5),
            self::record(200, 5),
            self::record(201, 6),
            self::record(200, 5),
            new Response(200, [], '{"deleted":true,"previous":{"id":5,"type":"attachment"}}'),
        ]);
        $media = (new SiteClient(new SiteConfig('https://example.test'), $http))->media();
        $source = (new Psr17Factory())->createStream('prefix-IMAGE');
        $source->seek(7);

        $uploaded = $media->uploads()->uploadStream(
            $source,
            'image.png',
            'image/png',
            new MediaWrite(altText: 'Alt', post: 3),
        );
        self::assertSame(5, $uploaded->id);
        self::assertSame(7, $source->tell());
        self::assertSame('IMAGE', (string) $http->requests[0]->getBody());
        self::assertSame('image/png', $http->requests[0]->getHeaderLine('Content-Type'));
        self::assertSame('attachment; filename="image.png"', $http->requests[0]->getHeaderLine('Content-Disposition'));
        self::assertSame(
            'https://example.test/wp-json/wp/v2/media?alt_text=Alt&post=3',
            (string) $http->requests[0]->getUri(),
        );

        self::assertSame(2, $media->list(['page' => '2', '_fields' => 'title'])->number);
        self::assertSame('page=2&_fields=title%2Cid', $http->requests[1]->getUri()->getQuery());
        self::assertSame(5, $media->page(['_fields' => ['title']], 1)->items[0]->id);
        self::assertStringContainsString('_fields%5B1%5D=id', $http->requests[2]->getUri()->getQuery());
        self::assertSame(5, $media->get(5, 'edit')->id);
        self::assertSame('context=edit', $http->requests[3]->getUri()->getQuery());

        $write = new MediaWrite(altText: 'New');
        self::assertSame(5, $media->update(5, $write)->id);
        self::assertSame(5, $media->replace(5, $write)->id);
        self::assertSame(5, $media->patch(5, $write)->id);
        self::assertSame(['POST', 'PUT', 'PATCH'], array_map(
            static fn($request): string => $request->getMethod(),
            array_slice($http->requests, 4, 3),
        ));
        self::assertSame('{"alt_text":"New"}', (string) $http->requests[4]->getBody());
        self::assertSame(6, $media->edit(5, ['src' => 'https://example.test/image.png', 'rotation' => 90])->id);
        self::assertSame('https://example.test/wp-json/wp/v2/media/5/edit', (string) $http->requests[7]->getUri());
        self::assertSame(5, $media->postProcess(5)->id);
        self::assertSame('{"action":"create-image-subsizes"}', (string) $http->requests[8]->getBody());
        self::assertSame(5, $media->delete(5)->record->id);
        self::assertSame('force=1', $http->requests[9]->getUri()->getQuery());
    }

    public function testMultipartUploadPreservesBinaryBodyAndCanOmitForce(): void
    {
        $http = new QueueClient([
            self::record(201, 8),
            new Response(200, [], '{"id":8,"type":"attachment","status":"trash"}'),
        ]);
        $media = (new SiteClient(new SiteConfig('https://example.test'), $http))->media();
        self::assertSame(8, $media->uploads()->uploadBytes("A\x00B", 'a.png', 'image/png', multipart: true)->id);
        self::assertStringContainsString("A\x00B", (string) $http->requests[0]->getBody());
        self::assertStringStartsWith(
            'multipart/form-data; boundary=joowp-',
            $http->requests[0]->getHeaderLine('Content-Type'),
        );
        $trashed = $media->delete(8, force: false);
        self::assertFalse($trashed->permanent);
        self::assertSame(8, $trashed->record->id);
        self::assertSame('', $http->requests[1]->getUri()->getQuery());
    }

    public function testRemoteUrlCreateUpdatesMetadataAfterWordPressSideload(): void
    {
        $http = new QueueClient([self::record(201, 9), self::record(200, 9), self::record(201, 10)]);
        $media = (new SiteClient(new SiteConfig('https://example.test'), $http))->media();
        self::assertSame(9, $media->uploads()->createFromUrl(
            'https://cdn.example.test/photo.png',
            new MediaWrite(altText: 'Remote', post: 7),
        )->id);
        self::assertSame(
            '{"url":"https://cdn.example.test/photo.png","post":7}',
            (string) $http->requests[0]->getBody(),
        );
        self::assertSame('/wp-json/wp/v2/media/9', $http->requests[1]->getUri()->getPath());
        self::assertSame('{"alt_text":"Remote","post":7}', (string) $http->requests[1]->getBody());
        self::assertSame(10, $media->uploads()->createFromUrl('https://cdn.example.test/second.png')->id);
        self::assertCount(3, $http->requests);
        foreach (
            [
            'file:///etc/passwd',
            'ftp://example.test/photo.png',
            'invalid',
            'https://user:password@example.test/photo.png',
            'https://example.test/photo.png#fragment',
            "https://example.test/photo.png\r\nX-Unsafe: value",
            ] as $url
        ) {
            $this->assertSdkError(
                static fn() => $media->uploads()->createFromUrl($url),
                'wordpresssdk.request.invalid',
            );
        }
        $this->assertSdkError(
            static fn() => $media->uploads()->createFromUrl(
                'https://example.test/a.png',
                new MediaWrite(additional: ['url' => 'https://example.test/b.png']),
            ),
            'wordpresssdk.request.invalid',
        );
    }

    public function testUrlSideloadMetadataFailureExposesCreatedAttachmentId(): void
    {
        $http = new QueueClient([
            self::record(201, 19),
            new Response(403, [], '{"code":"rest_forbidden"}'),
        ]);
        $media = (new SiteClient(new SiteConfig('https://example.test'), $http))->media();
        try {
            $media->uploads()->createFromUrl(
                'https://cdn.example.test/photo.png',
                new MediaWrite(altText: 'Denied'),
            );
            self::fail('Expected metadata permission failure.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.auth.forbidden', $error->errorCode());
            self::assertSame(19, $error->getContext()['attachment_id'] ?? null);
        }
    }

    public function testBodyIdMustMatchItemRouteBeforeUpdateOrEdit(): void
    {
        $http = new QueueClient([self::record(200, 5), self::record(200, 5)]);
        $media = (new SiteClient(new SiteConfig('https://example.test'), $http))->media();
        $conflict = new MediaWrite(additional: ['id' => 6]);
        foreach (['update', 'replace', 'patch'] as $method) {
            $this->assertSdkError(static fn() => $media->{$method}(5, $conflict), 'wordpresssdk.request.invalid');
        }
        $this->assertSdkError(
            static fn() => $media->edit(5, ['id' => 6, 'rotation' => 90]),
            'wordpresssdk.request.invalid',
        );
        self::assertCount(0, $http->requests);
        self::assertSame(5, $media->update(5, new MediaWrite(additional: ['id' => 5]))->id);
        self::assertSame(5, $media->edit(5, ['id' => 5, 'rotation' => 90])->id);
        self::assertCount(2, $http->requests);
    }

    public function testItemGetProjectionRetainsIdForStringAndArrayFields(): void
    {
        $http = new QueueClient([self::record(200, 7), self::record(200, 7)]);
        $media = (new SiteClient(new SiteConfig('https://example.test'), $http))->media();
        self::assertSame(7, $media->get(7, fields: 'title')->id);
        self::assertSame('context=view&_fields=title%2Cid', $http->requests[0]->getUri()->getQuery());
        self::assertSame(7, $media->get(7, fields: ['title'])->id);
        self::assertStringContainsString('_fields%5B1%5D=id', $http->requests[1]->getUri()->getQuery());
    }

    public function testInvalidIdsPagesAndResponsesAreRejected(): void
    {
        $http = new RecordingClient(self::record(200, 5));
        $media = (new SiteClient(new SiteConfig('https://example.test'), $http))->media();
        $this->assertSdkError(static fn() => $media->get(0), 'wordpresssdk.request.invalid');
        $this->assertSdkError(static fn() => $media->list(['page' => 0]), 'wordpresssdk.pagination.invalid');
        $this->assertSdkError(static fn() => $media->list(['page' => 'bad']), 'wordpresssdk.pagination.invalid');
        self::assertNull($http->request);

        $http = new RecordingClient(new Response(200, [], 'true'));
        $media = (new SiteClient(new SiteConfig('https://example.test'), $http))->media();
        $this->assertSdkError(static fn() => $media->get(1), 'wordpresssdk.response.invalid');
        $this->assertSdkError(static fn() => $media->delete(1), 'wordpresssdk.response.invalid');
        $this->assertSdkError(
            static fn() => $media->uploads()->uploadBytes('data', 'a.txt', 'text/plain'),
            'wordpresssdk.response.invalid',
        );
        $this->assertSdkError(
            static fn() => $media->uploads()->createFromUrl('https://example.test/a.png'),
            'wordpresssdk.response.invalid',
        );
    }

    /** @param callable(): mixed $action */
    private function assertSdkError(callable $action, string $expected): void
    {
        try {
            $action();
            self::fail('Expected SDK exception.');
        } catch (WordPressSdkException $error) {
            self::assertSame($expected, $error->errorCode());
        }
    }

    private static function record(int $status, int $id): Response
    {
        return new Response($status, [], '{"id":' . $id . ',"type":"attachment"}');
    }
}
