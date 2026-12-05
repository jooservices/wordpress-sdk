<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\BlockTypeRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class BlockTypesClientTest extends TestCase
{
    public function testThreeRoutesReturnTypedMetadataAndPreserveNestedSchemas(): void
    {
        $data = [
            'name' => 'core/paragraph', 'title' => 'Paragraph', 'description' => 'Text',
            'category' => 'text', 'icon' => 'editor-paragraph', 'api_version' => 3,
            'is_dynamic' => false, 'attributes' => ['content' => ['type' => 'rich-text', 'source' => 'html']],
            'supports' => ['color' => ['text' => true]], 'allowed_blocks' => ['core/image'],
            'ancestor' => ['core/group'], 'parent' => ['core/columns'],
            'keywords' => ['text'], 'uses_context' => ['postId'],
            'styles' => [['name' => 'default', 'label' => 'Default']],
            'variations' => [['name' => 'lead', 'attributes' => ['fontSize' => 'large']]],
            'block_hooks' => ['core/heading' => 'after'], 'provides_context' => ['postId' => 'postId'],
            'selectors' => ['root' => 'p'], 'example' => ['attributes' => ['content' => 'Hello']],
            'textdomain' => 'default', 'script' => 'script', 'editor_script' => 'editor-script',
            'view_script' => 'view-script', 'style' => 'style', 'editor_style' => 'editor-style',
            'script_handles' => ['script-handle'], 'editor_script_handles' => ['editor-script-handle'],
            'view_script_handles' => ['view-script-handle'], 'view_script_module_ids' => ['view-module'],
            'style_handles' => ['style-handle'], 'editor_style_handles' => ['editor-style-handle'],
            'view_style_handles' => ['view-style-handle'], 'extension' => ['future' => true],
        ];
        $json = json_encode($data, JSON_THROW_ON_ERROR);
        $http = new QueueClient([
            new Response(200, [], '[' . $json . ']'),
            new Response(200, [], '[' . $json . ']'),
            new Response(200, [], $json),
        ]);
        $client = new SiteClient(new SiteConfig('https://example.test'), $http);
        $list = $client->blockTypes()->list(['context' => 'edit', 'namespace' => 'core']);
        $namespaced = $client->blockTypes()->forNamespace('core', ['context' => 'view']);
        $item = $client->blockTypes()->get('core', 'paragraph', ['_fields' => 'name,title']);
        self::assertCount(1, $list);
        self::assertCount(1, $namespaced);
        self::assertInstanceOf(BlockTypeRecord::class, $item);
        self::assertSame('core/paragraph', $item->name);
        self::assertSame('Paragraph', $item->title);
        self::assertSame('Text', $item->description);
        self::assertSame('text', $item->category);
        self::assertSame('editor-paragraph', $item->icon);
        self::assertSame(3, $item->apiVersion);
        self::assertFalse($item->isDynamic);
        self::assertSame(['content' => ['type' => 'rich-text', 'source' => 'html']], $item->attributes);
        self::assertSame(['color' => ['text' => true]], $item->supports);
        self::assertSame(['core/image'], $item->allowedBlocks);
        self::assertSame(['core/group'], $item->ancestor);
        self::assertSame(['core/columns'], $item->parent);
        self::assertSame(['text'], $item->keywords);
        self::assertSame(['postId'], $item->usesContext);
        self::assertSame([['name' => 'default', 'label' => 'Default']], $item->styles);
        self::assertSame([['name' => 'lead', 'attributes' => ['fontSize' => 'large']]], $item->variations);
        self::assertSame(['core/heading' => 'after'], $item->blockHooks);
        self::assertSame(['postId' => 'postId'], $item->providesContext);
        self::assertSame(['root' => 'p'], $item->selectors);
        self::assertSame(['attributes' => ['content' => 'Hello']], $item->example);
        self::assertSame('default', $item->textdomain);
        self::assertSame('script', $item->script);
        self::assertSame('editor-script', $item->editorScript);
        self::assertSame('view-script', $item->viewScript);
        self::assertSame('style', $item->style);
        self::assertSame('editor-style', $item->editorStyle);
        self::assertSame(['script-handle'], $item->scriptHandles);
        self::assertSame(['editor-script-handle'], $item->editorScriptHandles);
        self::assertSame(['view-script-handle'], $item->viewScriptHandles);
        self::assertSame(['view-module'], $item->viewScriptModuleIds);
        self::assertSame(['style-handle'], $item->styleHandles);
        self::assertSame(['editor-style-handle'], $item->editorStyleHandles);
        self::assertSame(['view-style-handle'], $item->viewStyleHandles);
        self::assertSame(['extension' => ['future' => true]], $item->additional);
        self::assertSame('/wp-json/wp/v2/block-types', $http->requests[0]->getUri()->getPath());
        self::assertSame('context=edit&namespace=core', $http->requests[0]->getUri()->getQuery());
        self::assertSame('/wp-json/wp/v2/block-types/core', $http->requests[1]->getUri()->getPath());
        self::assertSame('/wp-json/wp/v2/block-types/core/paragraph', $http->requests[2]->getUri()->getPath());
        self::assertSame('_fields=name%2Ctitle', $http->requests[2]->getUri()->getQuery());
    }

    public function testSparseAndMalformedRecords(): void
    {
        $sparse = BlockTypeRecord::fromWordPress(['name' => 'core/paragraph', 'future' => ['value' => 1]]);
        self::assertNull($sparse->title);
        self::assertNull($sparse->attributes);
        self::assertNull($sparse->allowedBlocks);
        self::assertNull($sparse->styles);
        self::assertSame(['future' => ['value' => 1]], $sparse->additional);
        $nullable = BlockTypeRecord::fromWordPress([
            'name' => 'core/paragraph', 'category' => null, 'attributes' => null, 'parent' => null,
        ]);
        self::assertNull($nullable->category);
        self::assertNull($nullable->attributes);
        self::assertNull($nullable->parent);
        foreach (
            [
                [], ['name' => 4], ['name' => 'bad'], ['name' => 'core/paragraph', 'api_version' => '3'],
                ['name' => 'core/paragraph', 'category' => false],
                ['name' => 'core/paragraph', 'attributes' => ['bad']],
                ['name' => 'core/paragraph', 'allowed_blocks' => 'bad'],
                ['name' => 'core/paragraph', 'allowed_blocks' => [false]],
                ['name' => 'core/paragraph', 'styles' => 'bad'],
                ['name' => 'core/paragraph', 'styles' => ['bad']],
                ['name' => 'core/paragraph', 'variations' => [[1 => 'bad']]],
                ['name' => 'core/paragraph', 'title' => false],
                ['name' => 'core/paragraph', 'is_dynamic' => 'yes'],
                [0 => 'bad', 'name' => 'core/paragraph'],
            ] as $bad
        ) {
            $this->assertError(static fn() => BlockTypeRecord::fromWordPress($bad), 'wordpresssdk.response.invalid');
        }
    }

    public function testMalformedResponsesPathsAndWordPressErrors(): void
    {
        foreach (['{"bad":1}', 'null', '[false]'] as $body) {
            $http = new RecordingClient(new Response(200, [], $body));
            $this->assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))
                    ->blockTypes()->list(),
                'wordpresssdk.response.invalid',
            );
        }
        foreach (['[]', '{}', 'null', '{"name":"core/other"}'] as $body) {
            $http = new RecordingClient(new Response(200, [], $body));
            $this->assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))
                    ->blockTypes()->get('core', 'paragraph'),
                'wordpresssdk.response.invalid',
            );
        }
        $client = new SiteClient(
            new SiteConfig('https://example.test'),
            new RecordingClient(new Response(200, [], '[]')),
        );
        foreach (['', '../core', 'core/paragraph', 'bad?name'] as $bad) {
            $this->assertError(
                static fn() => $client->blockTypes()->forNamespace($bad),
                'wordpresssdk.request.invalid',
            );
            $this->assertError(
                static fn() => $client->blockTypes()->get('core', $bad),
                'wordpresssdk.request.invalid',
            );
        }
        foreach (
            [
                401 => 'wordpresssdk.auth.unauthorized',
                403 => 'wordpresssdk.auth.forbidden',
                404 => 'wordpresssdk.resource.missing',
            ] as $status => $code
        ) {
            $http = new RecordingClient(new Response(
                $status,
                [],
                '{"code":"rest_block_type_invalid","message":"private-canary"}',
            ));
            $this->assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))
                    ->blockTypes()->get('core', 'missing'),
                $code,
            );
        }
        $http = new RecordingClient(new Response(200, [], '[]'));
        self::assertSame([], (new SiteClient(new SiteConfig('https://example.test'), $http))->blockTypes()->list());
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
