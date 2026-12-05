<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\ThemeRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class ThemesClientTest extends TestCase
{
    public function testCollectionAndItemMapAllKnownFieldsAndExtensions(): void
    {
        $data = [
            'stylesheet' => 'twentytwentysix',
            'name' => ['raw' => 'Twenty Twenty-Six', 'rendered' => '<b>Twenty Twenty-Six</b>'],
            'description' => ['raw' => 'Description'], 'author' => ['rendered' => 'WordPress'],
            'author_uri' => ['raw' => 'https://example.test/author'], 'theme_uri' => ['rendered' => '<a>Theme</a>'],
            'tags' => ['raw' => ['blog', 'full-site-editing'], 'rendered' => 'Blog'],
            'theme_supports' => ['title-tag' => true],
            'default_template_types' => [['slug' => 'single', 'title' => 'Single']],
            'default_template_part_areas' => [['area' => 'header', 'label' => 'Header']],
            'status' => 'active', 'version' => '1.0', 'template' => 'twentytwentysix',
            'template_uri' => 'https://example.test/template', 'stylesheet_uri' => 'https://example.test/style',
            'screenshot' => 'https://example.test/screenshot', 'textdomain' => 'twentytwentysix',
            'requires_wp' => '6.9', 'requires_php' => '8.3', 'is_block_theme' => true,
            'extension' => ['foo' => 'bar'],
        ];
        $json = json_encode($data, JSON_THROW_ON_ERROR);
        $http = new QueueClient([new Response(200, [], '[' . $json . ']'), new Response(200, [], $json)]);
        $client = new SiteClient(new SiteConfig('https://example.test'), $http);
        $list = $client->themes()->list(['status' => ['active']]);
        self::assertCount(1, $list);
        $record = $list[0];
        self::assertInstanceOf(ThemeRecord::class, $record);
        self::assertSame('twentytwentysix', $record->stylesheet);
        self::assertSame('Twenty Twenty-Six', $record->name?->raw);
        self::assertSame('<b>Twenty Twenty-Six</b>', $record->name->rendered);
        self::assertSame('Description', $record->description?->raw);
        self::assertSame('WordPress', $record->author?->rendered);
        self::assertSame('https://example.test/author', $record->authorUri?->raw);
        self::assertSame('<a>Theme</a>', $record->themeUri?->rendered);
        self::assertSame(['raw' => ['blog', 'full-site-editing'], 'rendered' => 'Blog'], $record->tags);
        self::assertSame(['title-tag' => true], $record->themeSupports);
        self::assertSame([['slug' => 'single', 'title' => 'Single']], $record->defaultTemplateTypes);
        self::assertSame([['area' => 'header', 'label' => 'Header']], $record->defaultTemplatePartAreas);
        self::assertSame('active', $record->status);
        self::assertSame('1.0', $record->version);
        self::assertSame('twentytwentysix', $record->template);
        self::assertSame('https://example.test/template', $record->templateUri);
        self::assertSame('https://example.test/style', $record->stylesheetUri);
        self::assertSame('https://example.test/screenshot', $record->screenshot);
        self::assertSame('twentytwentysix', $record->textdomain);
        self::assertSame('6.9', $record->requiresWp);
        self::assertSame('8.3', $record->requiresPhp);
        self::assertTrue($record->isBlockTheme);
        self::assertSame(['extension' => ['foo' => 'bar']], $record->additional);
        self::assertSame('/wp-json/wp/v2/themes', $http->requests[0]->getUri()->getPath());
        self::assertSame('status%5B0%5D=active', $http->requests[0]->getUri()->getQuery());
        self::assertSame('twentytwentysix', $client->themes()->get('twentytwentysix')->stylesheet);
        self::assertSame('/wp-json/wp/v2/themes/twentytwentysix', $http->requests[1]->getUri()->getPath());
    }

    public function testSparseProjectionAndInvalidFields(): void
    {
        $sparse = ThemeRecord::fromWordPress(['stylesheet' => 'child', 'future' => true]);
        self::assertNull($sparse->name);
        self::assertNull($sparse->themeSupports);
        self::assertNull($sparse->isBlockTheme);
        self::assertSame(['future' => true], $sparse->additional);
        foreach (
            [
                [], ['stylesheet' => ''], ['stylesheet' => 2], ['stylesheet' => 'x', 'status' => 'broken'],
                ['stylesheet' => 'x', 'name' => 'bad'], ['stylesheet' => 'x', 'name' => ['raw' => false]],
                ['stylesheet' => 'x', 'tags' => 'bad'], ['stylesheet' => 'x', 'tags' => ['raw' => 'bad']],
                ['stylesheet' => 'x', 'tags' => ['raw' => [false]]],
                ['stylesheet' => 'x', 'tags' => ['rendered' => false]],
                ['stylesheet' => 'x', 'tags' => ['raw' => null]],
                ['stylesheet' => 'x', 'tags' => ['rendered' => null]],
                ['stylesheet' => 'x', 'theme_supports' => ['bad']], ['stylesheet' => 'x', 'is_block_theme' => 1],
                ['stylesheet' => 'x', 'default_template_types' => ['bad']],
                ['stylesheet' => 'x', 'default_template_types' => 'bad'],
                ['stylesheet' => 'x', 'default_template_types' => [false]],
                ['stylesheet' => 'x', 'default_template_part_areas' => [[1 => 'bad']]],
                ['stylesheet' => 'x', 'default_template_part_areas' => [['ok', 'bad']]],
                ['stylesheet' => 'x', 'version' => 4], [0 => 'bad', 'stylesheet' => 'x'],
            ] as $bad
        ) {
            $this->assertError(static fn() => ThemeRecord::fromWordPress($bad), 'wordpresssdk.response.invalid');
        }
    }

    public function testMalformedResponsesIdentifiersAndHttpErrors(): void
    {
        foreach (['{"bad":1}', 'null', '[false]'] as $body) {
            $http = new RecordingClient(new Response(200, [], $body));
            $this->assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))->themes()->list(),
                'wordpresssdk.response.invalid',
            );
        }
        foreach (['[]', '{}', 'null'] as $body) {
            $http = new RecordingClient(new Response(200, [], $body));
            $this->assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))->themes()->get('theme'),
                'wordpresssdk.response.invalid',
            );
        }
        $client = new SiteClient(
            new SiteConfig('https://example.test'),
            new RecordingClient(new Response(200, [], '{}')),
        );
        foreach (['', '..', '.', '../theme', 'theme/..', 'theme.php/', '/theme', 'a/b/c', 'a?b', 'a%2Fb'] as $bad) {
            $this->assertError(static fn() => $client->themes()->get($bad), 'wordpresssdk.request.invalid');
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
                '{"code":"rest_theme_not_found","message":"private-canary"}',
            ));
            $this->assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))
                    ->themes()->get('missing'),
                $code,
            );
        }
        $http = new RecordingClient(new Response(200, [], '[]'));
        self::assertSame([], (new SiteClient(new SiteConfig('https://example.test'), $http))->themes()->list());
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
