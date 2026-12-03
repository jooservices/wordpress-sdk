<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\Client\Client\ClientBuilder;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Dto\RawRenderedField;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\ConsumerE2E\IndependentVerifier;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;

final class WordPressContentResourceTest extends TestCase
{
    public function testTypedPostAndPageCrudPreserveGutenbergContent(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        $markup = '<!-- wp:heading {"level":2} --><h2>Xin chào typed SDK</h2><!-- /wp:heading -->';

        foreach (['posts' => 'post', 'pages' => 'page'] as $resource => $type) {
            $id = null;
            try {
                $created = $site->{$resource}()->create(new ContentWrite(
                    title: 'SDK ' . $type . ' ' . bin2hex(random_bytes(5)),
                    content: $markup,
                    status: 'draft',
                ));
                $id = $created->id;
                self::assertSame($type, $created->type);
                self::assertSame('draft', $created->status);

                $edit = $site->{$resource}()->get($id, 'edit');
                self::assertInstanceOf(RawRenderedField::class, $edit->content);
                self::assertSame($markup, $edit->content->raw);
                self::assertIsString($edit->content->rendered);
                self::assertStringContainsString('Xin chào typed SDK', $edit->content->rendered);

                $published = $site->{$resource}()->update($id, new ContentWrite(status: 'publish'));
                self::assertSame('publish', $published->status);

                $replaced = $site->{$resource}()->replace($id, new ContentWrite(title: 'Replaced SDK title'));
                self::assertSame($id, $replaced->id);
                self::assertSame('Replaced SDK title', $replaced->title?->raw);

                $patched = $site->{$resource}()->patch($id, new ContentWrite(excerpt: 'Patched SDK excerpt'));
                self::assertSame($id, $patched->id);
                self::assertSame('Patched SDK excerpt', $patched->excerpt?->raw);

                $page = $site->{$resource}()->page([
                    'include' => [$id],
                    'context' => 'edit',
                    'status' => 'publish',
                ]);
                self::assertCount(1, $page->items);
                self::assertSame($id, $page->items[0]->id);
                self::assertSame($markup, $page->items[0]->content?->raw);

                foreach (['title', ['title']] as $projection) {
                    $projected = $site->{$resource}()->page(['include' => [$id], '_fields' => $projection]);
                    self::assertCount(1, $projected->items);
                    self::assertSame($id, $projected->items[0]->id);
                    self::assertSame('Replaced SDK title', $projected->items[0]->title?->rendered);
                }

                $independentList = IndependentVerifier::listResources(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    $resource,
                    $id,
                );
                self::assertCount(1, $independentList);
                self::assertSame($id, $independentList[0]['id'] ?? null);

                $independent = IndependentVerifier::readResource(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    $resource,
                    $id,
                );
                $content = $independent['content'] ?? null;
                self::assertIsArray($content);
                self::assertSame($markup, $content['raw'] ?? null);
                $rendered = $content['rendered'] ?? null;
                self::assertIsString($rendered);
                self::assertStringContainsString('Xin chào typed SDK', $rendered);
                $title = $independent['title'] ?? null;
                $excerpt = $independent['excerpt'] ?? null;
                self::assertIsArray($title);
                self::assertIsArray($excerpt);
                self::assertSame('Replaced SDK title', $title['raw'] ?? null);
                self::assertSame('Patched SDK excerpt', $excerpt['raw'] ?? null);
                self::assertSame('publish', $independent['status'] ?? null);

                $deleted = $site->{$resource}()->delete($id, force: true);
                self::assertTrue($deleted->permanent);
                self::assertSame($id, $deleted->record->id);
                self::assertSame(404, IndependentVerifier::resourceStatus(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    $resource,
                    $id,
                ));
                $id = null;
            } finally {
                if (is_int($id)) {
                    $site->{$resource}()->delete($id, force: true);
                }
            }
        }
    }

    public function testDeleteWithoutForceMovesContentToTrash(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        $id = $site->posts()->create(new ContentWrite(title: 'SDK trash ' . bin2hex(random_bytes(5))))->id;
        try {
            $trashed = $site->posts()->delete($id);
            self::assertFalse($trashed->permanent);
            self::assertSame('trash', $trashed->record->status);
            self::assertSame('trash', IndependentVerifier::readResource(
                $fixture->url,
                $fixture->user,
                $fixture->password,
                'posts',
                $id,
            )['status'] ?? null);
        } finally {
            $site->posts()->delete($id, force: true);
        }
    }

    public function testTypedClientsPreserveValidationAndPermissionErrors(): void
    {
        $fixture = TestWordPress::load();
        $admin = $fixture->client();
        $anonymous = SiteClient::withDiscovery(
            new SiteConfig($fixture->url, true),
            ClientBuilder::create()->build(),
        );

        foreach (['posts', 'pages'] as $resource) {
            $this->assertSdkError(
                static fn() => $admin->{$resource}()->create(new ContentWrite(status: 'not-a-wordpress-status')),
                'wordpresssdk.validation.failed',
            );
            $this->assertSdkError(
                static fn() => $admin->{$resource}()->page(['per_page' => 101]),
                'wordpresssdk.validation.failed',
            );
            $this->assertSdkError(
                static fn() => $anonymous->{$resource}()->page(['context' => 'edit']),
                'wordpresssdk.auth.unauthorized',
            );
            $this->assertSdkError(
                static fn() => $anonymous->{$resource}()->create(new ContentWrite(title: 'Forbidden')),
                'wordpresssdk.auth.unauthorized',
            );

            $id = $admin->{$resource}()->create(new ContentWrite(
                title: 'SDK permission ' . bin2hex(random_bytes(5)),
                status: 'draft',
            ))->id;
            try {
                $this->assertSdkError(
                    static fn() => $anonymous->{$resource}()->get($id, 'edit'),
                    'wordpresssdk.auth.unauthorized',
                );
                $this->assertSdkError(
                    static fn() => $admin->{$resource}()->get($id, 'invalid-context'),
                    'wordpresssdk.validation.failed',
                );
                foreach (['update', 'replace', 'patch'] as $method) {
                    $this->assertSdkError(
                        static fn() => $anonymous->{$resource}()->{$method}($id, new ContentWrite(status: 'publish')),
                        'wordpresssdk.auth.unauthorized',
                    );
                    $this->assertSdkError(
                        static fn() => $admin->{$resource}()->{$method}($id, new ContentWrite(status: 'bad-status')),
                        'wordpresssdk.validation.failed',
                    );
                }
                $this->assertSdkError(
                    static fn() => $anonymous->{$resource}()->delete($id, force: true),
                    'wordpresssdk.auth.unauthorized',
                );
                $this->assertSdkError(
                    static fn() => $admin->{$resource}()->get(999999999),
                    'wordpresssdk.resource.missing',
                );
                $this->assertSdkError(
                    static fn() => $admin->{$resource}()->delete(999999999, force: true),
                    'wordpresssdk.resource.missing',
                );
            } finally {
                $admin->{$resource}()->delete($id, force: true);
            }
        }
    }

    /** @param callable(): mixed $operation */
    private function assertSdkError(callable $operation, string $expected): void
    {
        try {
            $operation();
            self::fail('Expected a WordPress SDK error.');
        } catch (WordPressSdkException $error) {
            self::assertSame($expected, $error->errorCode());
        }
    }
}
