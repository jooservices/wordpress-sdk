<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\UrlDetailsRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class UrlDetailsClientTest extends TestCase
{
    private const URL = 'https://wordpress.org/joowp-sdk-url-details-192';

    public function testTypedMetadataAndQueryPreserveWordPressData(): void
    {
        $data = self::record();
        $http = new QueueClient([new Response(200, [], json_encode($data, JSON_THROW_ON_ERROR))]);
        $record = (new SiteClient('https://example.test', $http))->urlDetails()->get(self::URL);
        self::assertInstanceOf(UrlDetailsRecord::class, $record);
        self::assertSame($data, $record->data);
        self::assertSame('JOO & WP', $record->title);
        self::assertSame('Mô tả & tiếp', $record->description);
        self::assertSame($data['icon'], $record->icon);
        self::assertSame($data['image'], $record->image);
        self::assertSame('/wp-json/wp-block-editor/v1/url-details', $http->requests[0]->getUri()->getPath());
        self::assertSame('url=' . rawurlencode(self::URL), $http->requests[0]->getUri()->getQuery());
    }

    public function testInvalidUrlsFailBeforeHttp(): void
    {
        foreach (['', '/relative', 'ftp://example.test/a', 'https://', 'javascript:alert(1)'] as $url) {
            $http = new RecordingClient(new Response(200, [], '{}'));
            self::assertError(
                static fn() => (new SiteClient('https://example.test', $http))->urlDetails()->get($url),
                'wordpresssdk.request.invalid',
            );
            self::assertNull($http->request);
        }
    }

    public function testMalformedSuccessfulResponsesFail(): void
    {
        $invalid = ['null', '[]', '{}', '[1]', '{"title":false,"icon":"","description":"","image":"}'];
        foreach ($invalid as $payload) {
            $http = new QueueClient([new Response(200, [], $payload)]);
            self::assertError(
                static fn() => (new SiteClient('https://example.test', $http))->urlDetails()->get(self::URL),
                'wordpresssdk.response.invalid',
            );
        }
        $data = self::record();
        $data[0] = 'bad';
        self::assertError(static fn() => UrlDetailsRecord::fromWordPress($data), 'wordpresssdk.response.invalid');
        $data = self::record();
        $data['title'] = false;
        self::assertError(static fn() => UrlDetailsRecord::fromWordPress($data), 'wordpresssdk.response.invalid');
    }

    public function testForbiddenAndMissingErrorsKeepCategories(): void
    {
        $errors = [
            [403, 'rest_cannot_view_url_details', 'wordpresssdk.auth.forbidden'],
            [404, 'rest_invalid_url', 'wordpresssdk.resource.missing'],
        ];
        foreach ($errors as [$status, $code, $expected]) {
            $payload = ['code' => $code, 'message' => 'Denied', 'data' => ['status' => $status]];
            $body = json_encode($payload, JSON_THROW_ON_ERROR);
            $http = new QueueClient([new Response($status, [], $body)]);
            self::assertError(
                static fn() => (new SiteClient('https://example.test', $http))->urlDetails()->get(self::URL),
                $expected,
            );
        }
    }

    /** @return array<string, mixed> */
    private static function record(): array
    {
        return [
            'title' => 'JOO & WP',
            'icon' => 'https://wordpress.org/joowp-icon.ico',
            'description' => 'Mô tả & tiếp',
            'image' => 'https://wordpress.org/joowp-image.png',
            'custom' => ['enabled' => true],
        ];
    }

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
