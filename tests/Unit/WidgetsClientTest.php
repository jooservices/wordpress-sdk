<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\WidgetDeletion;
use JOOservices\WordPressSdk\Dto\WidgetRecord;
use JOOservices\WordPressSdk\Dto\WidgetWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class WidgetsClientTest extends TestCase
{
    public function testSevenRoutesAndTypedFields(): void
    {
        $record = self::record();
        $http = new QueueClient([
            self::response([$record]), self::response($record), self::response($record, 201),
            self::response($record), self::response($record), self::response($record),
            self::response(['deleted' => true, 'previous' => $record]),
        ]);
        $widgets = (new SiteClient(new SiteConfig('https://example.test'), $http))->widgets();
        $listed = $widgets->list(['sidebar' => 'wp_inactive_widgets']);
        self::assertCount(1, $listed);
        self::assertInstanceOf(WidgetRecord::class, $listed[0]);
        self::assertSame('text-2', $listed[0]->id);
        self::assertSame('text', $listed[0]->idBase);
        self::assertSame('wp_inactive_widgets', $listed[0]->sidebar);
        self::assertSame('<p>đúng</p>', $listed[0]->rendered);
        self::assertSame('<input>', $listed[0]->renderedForm);
        self::assertSame(['raw' => ['text' => '<strong>đúng</strong>']], $listed[0]->instance);
        self::assertSame(['extension' => 4], $listed[0]->additional);
        self::assertSame('text-2', $widgets->get('text-2', ['context' => 'edit'])->id);
        $created = $widgets->create(WidgetWrite::raw(
            'text',
            'wp_inactive_widgets',
            ['text' => '<strong>đúng</strong>'],
        ));
        self::assertSame('text-2', $created->id);
        self::assertSame('text-2', $widgets->update(
            'text-2',
            new WidgetWrite(instance: ['raw' => ['text' => 'updated']]),
        )->id);
        self::assertSame('text-2', $widgets->replace(
            'text-2',
            new WidgetWrite(formData: 'widget-text%5B2%5D%5Btext%5D=put'),
        )->id);
        self::assertSame('text-2', $widgets->patch(
            'text-2',
            new WidgetWrite(id: 'text-2', additional: ['custom' => true]),
        )->id);
        $deleted = $widgets->delete('text-2');
        self::assertInstanceOf(WidgetDeletion::class, $deleted);
        self::assertTrue($deleted->deleted);
        self::assertSame('text-2', $deleted->record->id);

        self::assertSame(['GET', 'GET', 'POST', 'POST', 'PUT', 'PATCH', 'DELETE'], array_map(
            static fn($request): string => $request->getMethod(),
            $http->requests,
        ));
        self::assertSame([
            '/wp-json/wp/v2/widgets', '/wp-json/wp/v2/widgets/text-2',
            '/wp-json/wp/v2/widgets', '/wp-json/wp/v2/widgets/text-2',
            '/wp-json/wp/v2/widgets/text-2', '/wp-json/wp/v2/widgets/text-2',
            '/wp-json/wp/v2/widgets/text-2',
        ], array_map(static fn($request): string => $request->getUri()->getPath(), $http->requests));
        self::assertSame('sidebar=wp_inactive_widgets', $http->requests[0]->getUri()->getQuery());
        self::assertSame('context=edit', $http->requests[1]->getUri()->getQuery());
        self::assertSame([
            'id_base' => 'text', 'sidebar' => 'wp_inactive_widgets',
            'instance' => ['raw' => ['text' => '<strong>đúng</strong>']],
        ], self::body($http->requests[2]));
        self::assertSame(['instance' => ['raw' => ['text' => 'updated']]], self::body($http->requests[3]));
        self::assertSame(['form_data' => 'widget-text%5B2%5D%5Btext%5D=put'], self::body($http->requests[4]));
        self::assertSame(['id' => 'text-2', 'custom' => true], self::body($http->requests[5]));
        self::assertSame('force=1', $http->requests[6]->getUri()->getQuery());
    }

    public function testSparseRecordsAndNonForcedDeletion(): void
    {
        $http = new QueueClient([
            self::response([['sidebar' => 'wp_inactive_widgets']]),
            self::response(['sidebar' => 'wp_inactive_widgets']),
            self::response(['id' => 'text-2', 'sidebar' => 'wp_inactive_widgets']),
        ]);
        $widgets = (new SiteClient(new SiteConfig('https://example.test'), $http))->widgets();
        $listed = $widgets->list(['_fields' => 'sidebar']);
        self::assertNull($listed[0]->id);
        self::assertNull($listed[0]->instance);
        self::assertNull($listed[0]->renderedForm);
        self::assertSame('text-2', $widgets->get('text-2', ['_fields' => 'sidebar'])->id);
        $deactivated = $widgets->delete('text-2', false);
        self::assertFalse($deactivated->deleted);
        self::assertSame('text-2', $deactivated->record->id);
        self::assertSame('force=0', $http->requests[2]->getUri()->getQuery());
    }

    public function testInputValidation(): void
    {
        $widgets = (new SiteClient('https://example.test'))->widgets();
        foreach (
            [
            static fn() => $widgets->get('../users'),
            static fn() => $widgets->delete(''),
            static fn() => $widgets->patch('text/2', new WidgetWrite()),
            static fn() => (new WidgetWrite(idBase: 'text/slash'))->toBody(),
            static fn() => (new WidgetWrite(id: '../users'))->toBody(),
            static fn() => (new WidgetWrite(instance: ['raw' => []], formData: 'x'))->toBody(),
            static fn() => (new WidgetWrite(instance: ['text' => 'bad']))->toBody(),
            static fn() => (new WidgetWrite(instance: ['raw' => ['not-object']]))->toBody(),
            static fn() => (new WidgetWrite(instance: ['raw' => [], 'encoded' => 'a', 'hash' => 'b']))->toBody(),
            static fn() => (new WidgetWrite(sidebar: 'side', additional: ['sidebar' => 'other']))->toBody(),
            static fn() => $widgets->update('text-2', new WidgetWrite(id: 'text-3')),
            ] as $action
        ) {
            self::assertCode($action, 'wordpresssdk.request.invalid');
        }
        self::assertSame(
            ['instance' => ['encoded' => 'a', 'hash' => 'b']],
            (new WidgetWrite(instance: ['encoded' => 'a', 'hash' => 'b']))->toBody(),
        );
    }

    public function testMalformedResponsesAndWordPressErrors(): void
    {
        foreach (['{"wrong":"shape"}', '[1]', '[[]]'] as $body) {
            $widgets = self::withResponse(new Response(200, [], $body));
            self::assertCode(static fn() => $widgets->list(), 'wordpresssdk.response.invalid');
        }
        foreach (
            [
                ['id' => '../bad'], ['id' => 'other'], ['id' => 3],
                ['id' => 'text-2', 'id_base' => 1], ['id' => 'text-2', 'sidebar' => false],
                ['id' => 'text-2', 'rendered' => []], ['id' => 'text-2', 'rendered_form' => []],
                ['id' => 'text-2', 'instance' => [1]],
                ['id' => 'text-2', 'instance' => ['encoded' => 3]],
                ['id' => 'text-2', 'instance' => ['hash' => false]],
                ['id' => 'text-2', 'instance' => ['raw' => [1]]],
            ] as $data
        ) {
            self::assertCode(
                static fn() => WidgetRecord::fromWordPress($data, 'text-2'),
                'wordpresssdk.response.invalid',
            );
        }
        self::assertNull(WidgetRecord::fromWordPress(['rendered_form' => null])->renderedForm);
        self::assertNull(WidgetRecord::fromWordPress(['instance' => null])->instance);
        self::assertCode(
            static fn() => WidgetDeletion::fromWordPress(['deleted' => false], 'text-2'),
            'wordpresssdk.response.invalid',
        );
        self::assertCode(
            static fn() => WidgetDeletion::fromWordPress(['deleted' => true], 'text-2'),
            'wordpresssdk.response.invalid',
        );
        self::assertCode(
            static fn() => WidgetDeletion::fromWordPress(['deleted' => true, 'previous' => []], 'text-2'),
            'wordpresssdk.response.invalid',
        );
        self::assertCode(
            static fn() => self::withResponse(self::response(['sidebar' => 'side'], 201))->create(new WidgetWrite()),
            'wordpresssdk.response.invalid',
        );
        foreach (
            [
            [401, 'wordpresssdk.auth.unauthorized'],
            [403, 'wordpresssdk.auth.forbidden'],
            [404, 'wordpresssdk.resource.missing'],
            ] as [$status, $code]
        ) {
            $widgets = self::withResponse(self::response(['code' => 'rest_error'], $status));
            self::assertCode(static fn() => $widgets->get('missing'), $code);
        }
    }

    /** @return array<string, mixed> */
    private static function record(): array
    {
        return ['id' => 'text-2', 'id_base' => 'text', 'sidebar' => 'wp_inactive_widgets',
            'rendered' => '<p>đúng</p>', 'rendered_form' => '<input>',
            'instance' => ['raw' => ['text' => '<strong>đúng</strong>']], 'extension' => 4];
    }

    /** @param array<array-key, mixed> $data */
    private static function response(array $data, int $status = 200): Response
    {
        return new Response($status, [], json_encode($data, JSON_THROW_ON_ERROR));
    }

    private static function withResponse(Response $response): \JOOservices\WordPressSdk\Resource\WidgetsClient
    {
        return (new SiteClient(new SiteConfig('https://example.test'), new QueueClient([$response])))->widgets();
    }

    /** @return array<string, mixed> */
    private static function body(\Psr\Http\Message\RequestInterface $request): array
    {
        $body = json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        $fields = [];
        foreach ($body as $name => $value) {
            self::assertIsString($name);
            $fields[$name] = $value;
        }
        return $fields;
    }

    private static function assertCode(\Closure $action, string $expected): void
    {
        try {
            $action();
            self::fail('Expected SDK error.');
        } catch (WordPressSdkException $error) {
            self::assertSame($expected, $error->errorCode());
        }
    }
}
