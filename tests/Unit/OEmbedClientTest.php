<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\OEmbedResult;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class OEmbedClientTest extends TestCase
{
    public function testTypedResponsePreservesHtmlAndQuery(): void
    {
        $html = '<blockquote><strong>Tiếng Việt 😊</strong></blockquote>'
            . '<iframe src="https://example.test/embed/1"></iframe>';
        $http = new RecordingClient(new Response(200, [], json_encode([
            'type' => 'rich', 'version' => '1.0', 'title' => 'Tiếng Việt 😊', 'html' => $html,
            'width' => 580, 'height' => 320, 'provider_name' => 'Example',
            'provider_url' => 'https://example.test/', 'author_name' => 'Editor',
        ], JSON_THROW_ON_ERROR)));
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $result = $site->oEmbed()->embed('https://example.test/post/?q=%C4%91%C3%BAng', 580);
        self::assertInstanceOf(OEmbedResult::class, $result);
        self::assertSame('rich', $result->type);
        self::assertSame('1.0', $result->version);
        self::assertSame('Tiếng Việt 😊', $result->title);
        self::assertSame($html, $result->html);
        self::assertSame(580, $result->width);
        self::assertSame(320, $result->height);
        self::assertSame('Example', $result->providerName);
        self::assertSame('https://example.test/', $result->providerUrl);
        self::assertSame(['author_name' => 'Editor'], $result->additional);
        self::assertNotNull($http->request);
        self::assertSame('GET', $http->request->getMethod());
        self::assertSame('/wp-json/oembed/1.0/embed', $http->request->getUri()->getPath());
        self::assertSame(
            'url=https%3A%2F%2Fexample.test%2Fpost%2F%3Fq%3D%25C4%2591%25C3%25BAng&format=json&maxwidth=580',
            $http->request->getUri()->getQuery(),
        );
    }

    public function testValidationAndMalformedResponses(): void
    {
        $http = new RecordingClient(new Response(200, [], '{}'));
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        foreach (
            ['', '/relative', 'ftp://example.test/post', 'not a URL',
                'https://user@example.test/post', 'https://user:secret@example.test/post',
                'https://example.test/post#fragment'] as $url
        ) {
            self::assertCode('wordpresssdk.request.invalid', static fn() => $site->oEmbed()->embed($url));
        }
        self::assertCode(
            'wordpresssdk.request.invalid',
            static fn() => $site->oEmbed()->embed('https://example.test/post', 0),
        );
        self::assertNull($http->request);
        foreach (['{}', '[]', 'null', '{"type":"rich","version":"1.0","title":"ok","html":false}'] as $body) {
            $client = new SiteClient(
                new SiteConfig('https://example.test'),
                new RecordingClient(new Response(200, [], $body)),
            );
            self::assertCode(
                'wordpresssdk.response.invalid',
                static fn() => $client->oEmbed()->embed('https://example.test/post'),
            );
        }
        self::assertCode('wordpresssdk.response.invalid', static fn() => OEmbedResult::fromWordPress([
            'type' => 'rich', 'version' => '1.0', 'title' => 'ok', 'html' => '<p>ok</p>', 'width' => -1,
        ]));
        self::assertCode('wordpresssdk.response.invalid', static fn() => OEmbedResult::fromWordPress([
            'type' => 'rich', 'version' => '1.0', 'title' => 'ok', 'html' => '<p>ok</p>', 0 => 'bad',
        ]));
    }

    public function testWordPressFailuresKeepErrorCategories(): void
    {
        foreach ([403 => 'wordpresssdk.auth.forbidden', 404 => 'wordpresssdk.resource.missing'] as $status => $code) {
            $client = new SiteClient(new SiteConfig('https://example.test'), new RecordingClient(new Response(
                $status,
                [],
                '{"code":"oembed_error","message":"private-canary"}',
            )));
            self::assertCode($code, static fn() => $client->oEmbed()->embed('https://example.test/post'));
        }
    }

    public function testXmlFormatKeepsRawPayloadAndRejectsUnexpectedResponse(): void
    {
        $xml = '<?xml version="1.0"?><oembed><html>&lt;strong&gt;đúng&lt;/strong&gt;</html></oembed>';
        $http = new RecordingClient(new Response(200, ['Content-Type' => 'text/xml; charset=UTF-8'], $xml));
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $result = $site->oEmbed()->embedXml('https://example.test/post', 600);
        self::assertSame($xml, $result->body);
        self::assertSame(200, $result->status);
        self::assertNotNull($http->request);
        self::assertSame(
            'url=https%3A%2F%2Fexample.test%2Fpost&format=xml&maxwidth=600',
            $http->request->getUri()->getQuery(),
        );
        foreach (
            [new Response(200, ['Content-Type' => 'application/json'], $xml),
                new Response(200, ['Content-Type' => 'text/xml; charset=UTF-8'], '<other/>')] as $response
        ) {
            $client = new SiteClient(new SiteConfig('https://example.test'), new RecordingClient($response));
            self::assertCode(
                'wordpresssdk.response.invalid',
                static fn() => $client->oEmbed()->embedXml('https://example.test/post'),
            );
        }
    }

    /** @param callable(): mixed $action */
    private static function assertCode(string $code, callable $action): void
    {
        try {
            $action();
            self::fail('Expected SDK exception.');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
            self::assertStringNotContainsString('private-canary', $error->getMessage());
        }
    }
}
