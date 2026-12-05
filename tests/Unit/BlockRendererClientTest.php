<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\BlockRenderInput;
use JOOservices\WordPressSdk\Dto\BlockRenderResult;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class BlockRendererClientTest extends TestCase
{
    public function testGetAndPostPreserveNestedAttributesAndUnicodeMarkup(): void
    {
        $html = '<div class="joowp-render"><strong>Tiếng Việt 😊</strong></div>';
        $json = json_encode(['rendered' => $html, 'extension' => ['source' => 'fixture']], JSON_THROW_ON_ERROR);
        $http = new QueueClient([new Response(200, [], $json), new Response(200, [], $json)]);
        $site = new SiteClient(new SiteConfig('https://example.test'), $http);
        $input = new BlockRenderInput(
            'joowp-sdk/echo',
            ['message' => 'Tiếng Việt 😊', 'options' => ['tone' => 'bold', 'meta' => ['level' => 2]]],
            'edit',
            57,
            ['future' => 'ok'],
        );
        $get = $site->blockRenderer()->get($input);
        $post = $site->blockRenderer()->render($input);
        self::assertInstanceOf(BlockRenderResult::class, $get);
        self::assertSame($html, $get->rendered);
        self::assertSame(['extension' => ['source' => 'fixture']], $get->additional);
        self::assertSame($html, $post->rendered);
        self::assertSame('GET', $http->requests[0]->getMethod());
        self::assertSame('POST', $http->requests[1]->getMethod());
        self::assertSame('/wp-json/wp/v2/block-renderer/joowp-sdk/echo', $http->requests[0]->getUri()->getPath());
        $query = $http->requests[0]->getUri()->getQuery();
        foreach (
            ['context=edit', 'attributes%5Bmessage%5D=Ti%E1%BA%BFng%20Vi%E1%BB%87t%20%F0%9F%98%8A',
                'attributes%5Boptions%5D%5Btone%5D=bold', 'attributes%5Boptions%5D%5Bmeta%5D%5Blevel%5D=2',
                'post_id=57', 'future=ok'] as $fragment
        ) {
            self::assertStringContainsString($fragment, $query);
        }
        $body = json_decode((string) $http->requests[1]->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($input->toParams(), $body);
        self::assertArrayNotHasKey('name', $body);
    }

    public function testDefaultInputSparseResultAndValidation(): void
    {
        $input = new BlockRenderInput('core/latest-posts');
        self::assertSame('wp/v2/block-renderer/core/latest-posts', $input->route());
        self::assertSame(['context' => 'edit'], $input->toParams());
        $empty = BlockRenderResult::fromWordPress(['rendered' => '']);
        self::assertSame('', $empty->rendered);
        self::assertSame([], $empty->additional);
        foreach (['', 'bad', 'Core/latest-posts', 'core/with_underscore', '../core/echo'] as $name) {
            $this->assertError(static fn() => new BlockRenderInput($name), 'wordpresssdk.request.invalid');
        }
        $this->assertError(
            static fn() => new BlockRenderInput('core/latest-posts', context: 'wrong'),
            'wordpresssdk.request.invalid',
        );
        $this->assertError(
            static fn() => new BlockRenderInput('core/latest-posts', context: 'view'),
            'wordpresssdk.request.invalid',
        );
        $this->assertError(
            static fn() => new BlockRenderInput('core/latest-posts', attributes: ['bad']),
            'wordpresssdk.request.invalid',
        );
        $this->assertError(
            static fn() => new BlockRenderInput('core/latest-posts', attributes: ['' => 'bad']),
            'wordpresssdk.request.invalid',
        );
        $this->assertError(
            static fn() => new BlockRenderInput('core/latest-posts', attributes: [2 => 'bad']),
            'wordpresssdk.request.invalid',
        );
        foreach (
            [['name' => 'other'], ['context' => 'other'], ['attributes' => []], ['post_id' => 2],
                ['' => true], [0 => true]] as $extra
        ) {
            $this->assertError(
                static fn() => (new BlockRenderInput('core/latest-posts', additional: $extra))->toParams(),
                'wordpresssdk.request.invalid',
            );
        }
    }

    public function testMalformedResponsesAndWordPressFailures(): void
    {
        foreach (['null', '[]', '{}', '[{"rendered":"bad"}]', '{"rendered":false}', '{"other":1}'] as $body) {
            $http = new RecordingClient(new Response(200, [], $body));
            $site = new SiteClient(new SiteConfig('https://example.test'), $http);
            $this->assertError(
                static fn() => $site->blockRenderer()->get(new BlockRenderInput('core/latest-posts')),
                'wordpresssdk.response.invalid',
            );
        }
        $this->assertError(
            static fn() => BlockRenderResult::fromWordPress(['rendered' => '<p>ok</p>', 0 => 'bad']),
            'wordpresssdk.response.invalid',
        );
        foreach (
            [
                401 => 'wordpresssdk.auth.unauthorized',
                403 => 'wordpresssdk.auth.forbidden',
                404 => 'wordpresssdk.resource.missing',
                400 => 'wordpresssdk.validation.failed',
            ] as $status => $code
        ) {
            $http = new RecordingClient(new Response(
                $status,
                [],
                '{"code":"block_invalid","message":"private-canary"}',
            ));
            $site = new SiteClient(new SiteConfig('https://example.test'), $http);
            $this->assertError(
                static fn() => $site->blockRenderer()->render(new BlockRenderInput('core/latest-posts')),
                $code,
            );
        }
    }

    /** @param callable(): mixed $action */
    private function assertError(callable $action, string $code): void
    {
        try {
            $action();
            self::fail('Expected SDK error.');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
            self::assertStringNotContainsString('private-canary', $error->getMessage());
        }
    }
}
