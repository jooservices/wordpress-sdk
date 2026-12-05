<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\SidebarRecord;
use JOOservices\WordPressSdk\Dto\SidebarWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class SidebarsClientTest extends TestCase
{
    public function testFiveRoutesAndEveryStockField(): void
    {
        $record = self::record();
        $http = new QueueClient([
            self::response([$record]), self::response($record), self::response($record),
            self::response($record), self::response($record),
        ]);
        $sidebars = (new SiteClient(new SiteConfig('https://example.test'), $http))->sidebars();
        $listed = $sidebars->list(['context' => 'edit']);
        self::assertCount(1, $listed);
        $sidebar = $listed[0];
        self::assertInstanceOf(SidebarRecord::class, $sidebar);
        self::assertSame('sidebar-1', $sidebar->id);
        self::assertSame('Sidebar', $sidebar->name);
        self::assertSame('Description', $sidebar->description);
        self::assertSame('extra', $sidebar->cssClass);
        self::assertSame('active', $sidebar->status);
        self::assertSame(['text-2', 'block-3'], $sidebar->widgets);
        self::assertSame('<section>', $sidebar->beforeWidget);
        self::assertSame('</section>', $sidebar->afterWidget);
        self::assertSame('<h2>', $sidebar->beforeTitle);
        self::assertSame('</h2>', $sidebar->afterTitle);
        self::assertSame(['extension' => ['x' => 1]], $sidebar->additional);
        self::assertSame('sidebar-1', $sidebars->get('sidebar-1', ['context' => 'edit'])->id);
        self::assertSame(
            ['text-2', 'block-3'],
            $sidebars->update('sidebar-1', new SidebarWrite(['text-2', 'block-3']))->widgets,
        );
        self::assertSame('sidebar-1', $sidebars->replace('sidebar-1', new SidebarWrite(['block-3']))->id);
        self::assertSame(
            'sidebar-1',
            $sidebars->patch('sidebar-1', new SidebarWrite([], ['extension' => 'value']))->id,
        );
        self::assertSame(['GET', 'GET', 'POST', 'PUT', 'PATCH'], array_map(
            static fn($request): string => $request->getMethod(),
            $http->requests,
        ));
        self::assertSame([
            '/wp-json/wp/v2/sidebars', '/wp-json/wp/v2/sidebars/sidebar-1',
            '/wp-json/wp/v2/sidebars/sidebar-1', '/wp-json/wp/v2/sidebars/sidebar-1',
            '/wp-json/wp/v2/sidebars/sidebar-1',
        ], array_map(static fn($request): string => $request->getUri()->getPath(), $http->requests));
        self::assertSame('context=edit', $http->requests[0]->getUri()->getQuery());
        self::assertSame('context=edit', $http->requests[1]->getUri()->getQuery());
        self::assertSame(['widgets' => ['text-2', 'block-3']], self::body($http->requests[2]));
        self::assertSame(['widgets' => ['block-3']], self::body($http->requests[3]));
        self::assertSame(['extension' => 'value', 'widgets' => []], self::body($http->requests[4]));
    }

    public function testSparseCollectionAndItem(): void
    {
        $http = new QueueClient([
            self::response([['name' => 'Sidebar']]),
            self::response([[]]),
            self::response(['name' => 'Sidebar']),
        ]);
        $sidebars = (new SiteClient(new SiteConfig('https://example.test'), $http))->sidebars();
        $listed = $sidebars->list(['_fields' => 'name']);
        self::assertNull($listed[0]->id);
        self::assertNull($listed[0]->widgets);
        self::assertNull($listed[0]->status);
        self::assertNull($sidebars->list(['_fields' => 'extension'])[0]->id);
        self::assertSame('sidebar-1', $sidebars->get('sidebar-1', ['_fields' => 'name'])->id);
        self::assertSame('_fields=name', $http->requests[0]->getUri()->getQuery());
        self::assertSame('_fields=extension', $http->requests[1]->getUri()->getQuery());
        self::assertSame('_fields=name', $http->requests[2]->getUri()->getQuery());
        self::assertSame('footer.sidebar', SidebarRecord::fromWordPress(['id' => 'footer.sidebar'])->id);
        self::assertSame([['id' => 'text-2']], SidebarRecord::fromWordPress([
            'widgets' => [['id' => 'text-2']],
        ])->widgets);
    }

    public function testInputValidation(): void
    {
        $sidebars = (new SiteClient('https://example.test'))->sidebars();
        foreach (
            [
            static fn() => $sidebars->get('../users'),
            static fn() => $sidebars->get('footer.sidebar'),
            static fn() => $sidebars->update('', new SidebarWrite()),
            static fn() => $sidebars->patch('a/b', new SidebarWrite()),
            static fn() => (new SidebarWrite(['text-2', 'text-2']))->toBody(),
            static fn() => (new SidebarWrite(['../unsafe']))->toBody(),
            static fn() => (new SidebarWrite([3]))->toBody(),
            static fn() => (new SidebarWrite(['text-2'], ['widgets' => []]))->toBody(),
            static fn() => (new SidebarWrite(['text-2' => 'bad']))->toBody(),
            ] as $action
        ) {
            self::assertCode($action, 'wordpresssdk.request.invalid');
        }
        self::assertSame([], (new SidebarWrite())->toBody());
        self::assertSame(['widgets' => []], (new SidebarWrite([]))->toBody());
    }

    public function testMalformedResponsesAndWordPressErrors(): void
    {
        foreach (['{"wrong":"shape"}', '[2]', '[[1]]'] as $body) {
            self::assertCode(
                static fn() => self::withResponse(new Response(200, [], $body))->list(),
                'wordpresssdk.response.invalid',
            );
        }
        foreach (
            [
                ['id' => 'other'], ['id' => 3],
            ['name' => false], ['description' => []], ['class' => 3],
            ['status' => 'unknown'], ['status' => []],
            ['before_widget' => 3], ['after_widget' => 3],
            ['before_title' => 3], ['after_title' => 3],
            ['widgets' => 'bad'], ['widgets' => ['bad' => 'value']],
            ['widgets' => [3]], ['widgets' => ['../unsafe']],
            ['widgets' => [[3]]],
            ['widgets' => [['id' => 'text-2', 0 => 'bad']]],
            ] as $data
        ) {
            self::assertCode(
                static fn() => SidebarRecord::fromWordPress($data, 'sidebar-1'),
                'wordpresssdk.response.invalid',
            );
        }
        self::assertCode(
            static fn() => self::withResponse(self::response(['id' => 'other']))->get('sidebar-1'),
            'wordpresssdk.response.invalid',
        );
        self::assertCode(
            static fn() => self::withResponse(self::response(['id' => 'other']))
                ->update('sidebar-1', new SidebarWrite([])),
            'wordpresssdk.response.invalid',
        );
        self::assertCode(
            static fn() => self::withResponse(self::response([1]))->get('sidebar-1'),
            'wordpresssdk.response.invalid',
        );
        foreach (
            [
            [401, 'wordpresssdk.auth.unauthorized'],
            [403, 'wordpresssdk.auth.forbidden'],
            [404, 'wordpresssdk.resource.missing'],
            ] as [$status, $code]
        ) {
            $sidebars = self::withResponse(self::response(['code' => 'rest_error'], $status));
            self::assertCode(static fn() => $sidebars->get('missing'), $code);
        }
    }

    /** @return array<string, mixed> */
    private static function record(): array
    {
        return [
            'id' => 'sidebar-1', 'name' => 'Sidebar', 'description' => 'Description',
            'class' => 'extra', 'status' => 'active', 'widgets' => ['text-2', 'block-3'],
            'before_widget' => '<section>', 'after_widget' => '</section>',
            'before_title' => '<h2>', 'after_title' => '</h2>', 'extension' => ['x' => 1],
        ];
    }

    /** @param array<array-key, mixed> $data */
    private static function response(array $data, int $status = 200): Response
    {
        return new Response($status, [], json_encode($data, JSON_THROW_ON_ERROR));
    }

    private static function withResponse(Response $response): \JOOservices\WordPressSdk\Resource\SidebarsClient
    {
        return (new SiteClient(new SiteConfig('https://example.test'), new QueueClient([$response])))->sidebars();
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
