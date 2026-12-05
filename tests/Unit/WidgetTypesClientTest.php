<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\WidgetEncodeResult;
use JOOservices\WordPressSdk\Dto\WidgetRenderResult;
use JOOservices\WordPressSdk\Dto\WidgetTypeRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class WidgetTypesClientTest extends TestCase
{
    public function testFourRoutesAndTypedResultsPreserveServerFieldsAndHtml(): void
    {
        $record = self::widget();
        $encode = [
            'form' => '<input value="đúng">', 'preview' => '<strong>đúng</strong>',
            'instance' => ['text' => 'đúng'], 'extra' => 3,
        ];
        $render = ['preview' => '<div><strong>đúng</strong></div>', 'extension' => true];
        $http = new QueueClient([
            self::response([$record]), self::response($record), self::response($encode), self::response($render),
        ]);
        $widgets = (new SiteClient(new SiteConfig('https://example.test'), $http))->widgetTypes();

        $listed = $widgets->list(['context' => 'edit']);
        self::assertCount(1, $listed);
        self::assertInstanceOf(WidgetTypeRecord::class, $listed[0]);
        self::assertSame('text', $listed[0]->id);
        self::assertSame('Text', $listed[0]->name);
        self::assertSame('Description', $listed[0]->description);
        self::assertFalse($listed[0]->isMulti);
        self::assertSame('WP_Widget_Text', $listed[0]->classname);
        self::assertSame(['extension' => 'kept'], $listed[0]->additional);
        self::assertSame('text', $widgets->get('text')->id);

        $encoded = $widgets->encode('text', ['title' => 'Probe'], 'widget-text[2][title]=Probe');
        self::assertInstanceOf(WidgetEncodeResult::class, $encoded);
        self::assertSame($encode['form'], $encoded->form);
        self::assertSame($encode['preview'], $encoded->preview);
        self::assertSame($encode['instance'], $encoded->instance);
        self::assertSame(['extra' => 3], $encoded->additional);
        $rendered = $widgets->render('text', ['text' => '<strong>đúng</strong>']);
        self::assertInstanceOf(WidgetRenderResult::class, $rendered);
        self::assertSame($render['preview'], $rendered->preview);
        self::assertSame(['extension' => true], $rendered->additional);

        self::assertSame(['GET', 'GET', 'POST', 'POST'], array_map(
            static fn($request): string => $request->getMethod(),
            $http->requests,
        ));
        self::assertSame([
            '/wp-json/wp/v2/widget-types',
            '/wp-json/wp/v2/widget-types/text',
            '/wp-json/wp/v2/widget-types/text/encode',
            '/wp-json/wp/v2/widget-types/text/render',
        ], array_map(static fn($request): string => $request->getUri()->getPath(), $http->requests));
        self::assertSame('context=edit', $http->requests[0]->getUri()->getQuery());
        self::assertSame(
            ['instance' => ['title' => 'Probe'], 'form_data' => 'widget-text[2][title]=Probe'],
            json_decode((string) $http->requests[2]->getBody(), true, 512, JSON_THROW_ON_ERROR)
        );
        self::assertSame(
            ['instance' => ['text' => '<strong>đúng</strong>']],
            json_decode((string) $http->requests[3]->getBody(), true, 512, JSON_THROW_ON_ERROR)
        );
    }

    public function testOptionalFieldsAndOptionalRequestBodies(): void
    {
        $http = new QueueClient([
            self::response([]), self::response(['id' => 'text', 'other' => 1]),
            self::response(['form' => '', 'preview' => '', 'instance' => []]),
            self::response(['preview' => '']),
        ]);
        $widgets = (new SiteClient(new SiteConfig('https://example.test'), $http))->widgetTypes();
        self::assertSame([], $widgets->list());
        $item = $widgets->get('text', ['context' => 'embed']);
        self::assertNull($item->name);
        self::assertNull($item->description);
        self::assertNull($item->isMulti);
        self::assertNull($item->classname);
        self::assertSame(['other' => 1], $item->additional);
        self::assertSame('', $widgets->encode('text')->form);
        self::assertSame('', $widgets->render('text')->preview);
        self::assertSame('context=embed', $http->requests[1]->getUri()->getQuery());
        self::assertSame([], json_decode((string) $http->requests[2]->getBody(), true, 512, JSON_THROW_ON_ERROR));
        self::assertSame([], json_decode((string) $http->requests[3]->getBody(), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testRejectsInvalidIdentifiersAndInstanceBodies(): void
    {
        $widgets = (new SiteClient('https://example.test'))->widgetTypes();
        foreach (
            [
            static fn() => $widgets->get('../users'),
            static fn() => $widgets->encode('text/slash'),
            static fn() => $widgets->render(''),
            static fn() => $widgets->encode('text', [1, 2]),
            static fn() => $widgets->render('text', [2 => 'bad']),
            ] as $action
        ) {
            self::assertCode($action, 'wordpresssdk.request.invalid');
        }
    }

    public function testRejectsMalformedResponseAndWrongIdentity(): void
    {
        foreach (['{}', '{"id":"other"}', '{"id":"text","name":3}', '{"id":"text","is_multi":"yes"}'] as $body) {
            $widgets = (new SiteClient(new SiteConfig('https://example.test'), new QueueClient([
                new Response(200, [], $body),
            ])))->widgetTypes();
            self::assertCode(static fn() => $widgets->get('text'), 'wordpresssdk.response.invalid');
        }
        foreach (['{"wrong":"shape"}', '[1]', '[[]]'] as $body) {
            $widgets = (new SiteClient(new SiteConfig('https://example.test'), new QueueClient([
                new Response(200, [], $body),
            ])))->widgetTypes();
            self::assertCode(static fn() => $widgets->list(), 'wordpresssdk.response.invalid');
        }
        foreach (
            [
            ['form' => 1, 'preview' => '', 'instance' => []],
            ['form' => '', 'preview' => 1, 'instance' => []],
            ['form' => '', 'preview' => '', 'instance' => [1]],
            ['form' => '', 'preview' => ''],
            ] as $data
        ) {
            self::assertCode(static fn() => WidgetEncodeResult::fromWordPress($data), 'wordpresssdk.response.invalid');
        }
        self::assertCode(
            static fn() => WidgetRenderResult::fromWordPress(['preview' => []]),
            'wordpresssdk.response.invalid',
        );
        self::assertCode(
            static fn() => WidgetTypeRecord::fromWordPress(['id' => 'text', 'classname' => []]),
            'wordpresssdk.response.invalid',
        );
    }

    public function testWordPressErrorsRetainPermissionAndMissingCategories(): void
    {
        foreach (
            [
            [401, 'wordpresssdk.auth.unauthorized'],
            [403, 'wordpresssdk.auth.forbidden'],
            [404, 'wordpresssdk.resource.missing'],
            ] as [$status, $code]
        ) {
            $widgets = (new SiteClient(new SiteConfig('https://example.test'), new QueueClient([
                self::response(['code' => 'rest_forbidden'], $status),
            ])))->widgetTypes();
            self::assertCode(static fn() => $widgets->render('text'), $code);
        }
    }

    /** @return array<string, mixed> */
    private static function widget(): array
    {
        return ['id' => 'text', 'name' => 'Text', 'description' => 'Description',
            'is_multi' => false, 'classname' => 'WP_Widget_Text', 'extension' => 'kept'];
    }

    /** @param array<array-key, mixed> $data */
    private static function response(array $data, int $status = 200): Response
    {
        return new Response($status, [], json_encode($data, JSON_THROW_ON_ERROR));
    }

    private static function assertCode(\Closure $action, string $code): void
    {
        try {
            $action();
            self::fail('Expected SDK error was not raised.');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
        }
    }
}
