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

    public function testDeleteTrashAndForceBehaviorMatchesIndependentRestForPostsAndPages(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        foreach (['posts', 'pages'] as $resource) {
            $id = null;
            try {
                $id = $site->{$resource}()->create(new ContentWrite(
                    title: 'SDK trash ' . bin2hex(random_bytes(5)),
                    status: 'publish',
                ))->id;
                $trashed = $site->{$resource}()->delete($id);
                self::assertFalse($trashed->permanent);
                self::assertSame($id, $trashed->record->id);
                self::assertSame('trash', $trashed->record->status);
                $independent = IndependentVerifier::readResource(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    $resource,
                    $id,
                );
                self::assertSame('trash', $independent['status'] ?? null);

                try {
                    $site->{$resource}()->delete($id);
                    self::fail('Expected a repeated Trash request to fail.');
                } catch (WordPressSdkException $error) {
                    self::assertSame(410, $error->getCode());
                    self::assertSame('wordpresssdk.api.failed', $error->errorCode());
                    self::assertSame('rest_already_trashed', $error->getContext()['wp_code']);
                }

                $deleted = $site->{$resource}()->delete($id, force: true);
                self::assertTrue($deleted->permanent);
                self::assertSame($id, $deleted->record->id);
                self::assertSame('trash', $deleted->record->status);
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

    public function testTypedRawTextObjectsPersistOnCreateAndUpdate(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        foreach (['posts', 'pages'] as $resource) {
            $id = null;
            try {
                $first = '<!-- wp:paragraph --><p>Raw object first</p><!-- /wp:paragraph -->';
                $created = $site->{$resource}()->create(new ContentWrite(
                    title: ['raw' => 'Raw object ' . bin2hex(random_bytes(4))],
                    content: ['raw' => $first],
                    excerpt: ['raw' => 'Initial excerpt'],
                    status: 'draft',
                ));
                $id = $created->id;
                $stored = IndependentVerifier::readResource(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    $resource,
                    $id,
                );
                foreach (
                    [
                        'content' => $first,
                        'excerpt' => 'Initial excerpt',
                        'title' => $created->title?->raw,
                    ] as $field => $expected
                ) {
                    $value = $stored[$field] ?? null;
                    self::assertIsArray($value);
                    self::assertSame($expected, $value['raw'] ?? null);
                }

                $second = '<!-- wp:heading {"level":3} --><h3>Raw object updated</h3><!-- /wp:heading -->';
                $updated = $site->{$resource}()->update($id, new ContentWrite(
                    title: ['raw' => 'Updated object title'],
                    content: ['raw' => $second],
                    excerpt: ['raw' => 'Updated excerpt'],
                ));
                self::assertSame('Updated object title', $updated->title?->raw);
                self::assertSame($second, $updated->content?->raw);
                self::assertSame('Updated excerpt', $updated->excerpt?->raw);
                $stored = IndependentVerifier::readResource(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    $resource,
                    $id,
                );
                foreach (
                    [
                        'title' => 'Updated object title',
                        'content' => $second,
                        'excerpt' => 'Updated excerpt',
                    ] as $field => $expected
                ) {
                    $value = $stored[$field] ?? null;
                    self::assertIsArray($value);
                    self::assertSame($expected, $value['raw'] ?? null);
                }
            } finally {
                if (is_int($id)) {
                    $site->{$resource}()->delete($id, force: true);
                }
            }
        }
    }

    public function testTypedOneShotListAndItemReadCoverRemainingNativeReadArguments(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        foreach (['posts', 'pages'] as $resource) {
            $ids = [];
            try {
                foreach (['first', 'second'] as $label) {
                    $ids[] = $site->{$resource}()->create(new ContentWrite(
                        title: 'SDK offset ' . $label . ' ' . bin2hex(random_bytes(4)),
                        status: 'publish',
                    ))->id;
                }
                $filters = [
                    'include' => $ids,
                    'orderby' => 'include',
                    'offset' => 1,
                    'per_page' => 1,
                    'context' => 'edit',
                ];
                $slice = $site->{$resource}()->list($filters);
                self::assertCount(1, $slice->items);
                self::assertSame($ids[1], $slice->items[0]->id);
                $independent = IndependentVerifier::listFilteredResources(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    $resource,
                    $filters,
                );
                self::assertCount(1, $independent);
                self::assertSame($ids[1], $independent[0]['id'] ?? null);

                $protectedId = $site->{$resource}()->create(new ContentWrite(
                    title: 'SDK protected ' . bin2hex(random_bytes(4)),
                    content: '<!-- wp:paragraph --><p>One two three four five six seven eight.</p>'
                        . '<!-- /wp:paragraph -->',
                    status: 'publish',
                    additional: ['password' => 'sdk-secret'],
                ))->id;
                $ids[] = $protectedId;
                $withoutPassword = $site->{$resource}()->get($protectedId, fields: ['content', 'excerpt']);
                self::assertNotNull($withoutPassword->content);
                self::assertTrue($withoutPassword->content->protected);
                self::assertSame('', $withoutPassword->content->rendered);
                $record = $site->{$resource}()->get(
                    $protectedId,
                    'view',
                    password: 'sdk-secret',
                    excerptLength: 3,
                    fields: ['excerpt'],
                );
                $raw = IndependentVerifier::readResource(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    $resource,
                    $protectedId,
                    ['context' => 'view', 'password' => 'sdk-secret', 'excerpt_length' => 3,
                        '_fields' => ['excerpt', 'id']],
                );
                self::assertSame($protectedId, $record->id);
                self::assertIsArray($raw['excerpt'] ?? null);
                self::assertNotNull($record->excerpt);
                self::assertSame($raw['excerpt']['rendered'] ?? null, $record->excerpt->rendered);
                self::assertStringContainsString('One two three', $record->excerpt->rendered ?? '');
            } finally {
                foreach ($ids as $id) {
                    $site->{$resource}()->delete($id, force: true);
                }
            }
        }
    }

    public function testItemReadContextsExcerptLengthAndProjectionMatchIndependentRest(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        $markup = '<!-- wp:paragraph --><p>Alpha Beta Gamma Delta Epsilon Zeta Eta Theta</p><!-- /wp:paragraph -->';

        foreach (['posts', 'pages'] as $resource) {
            $id = null;
            try {
                $id = $site->{$resource}()->create(new ContentWrite(
                    title: 'SDK item contexts ' . bin2hex(random_bytes(4)),
                    content: $markup,
                    status: 'publish',
                ))->id;

                $view = $site->{$resource}()->get($id);
                self::assertSame($id, $view->id);
                self::assertNotNull($view->content);
                self::assertNull($view->content->raw);
                self::assertStringContainsString('Alpha Beta Gamma', $view->content->rendered ?? '');
                $independentView = IndependentVerifier::readResource(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    $resource,
                    $id,
                    ['context' => 'view'],
                );
                $viewContent = $independentView['content'] ?? null;
                self::assertIsArray($viewContent);
                self::assertArrayNotHasKey('raw', $viewContent);
                self::assertSame($viewContent['rendered'] ?? null, $view->content->rendered);

                $edit = $site->{$resource}()->get($id, 'edit');
                self::assertSame($markup, $edit->content?->raw);
                $independentEdit = IndependentVerifier::readResource(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    $resource,
                    $id,
                );
                $editContent = $independentEdit['content'] ?? null;
                self::assertIsArray($editContent);
                self::assertSame($markup, $editContent['raw'] ?? null);

                $embed = $site->{$resource}()->get($id, 'embed');
                self::assertSame($id, $embed->id);
                self::assertNull($embed->content);
                self::assertNotNull($embed->title?->rendered);
                $independentEmbed = IndependentVerifier::readResource(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    $resource,
                    $id,
                    ['context' => 'embed'],
                );
                self::assertArrayNotHasKey('content', $independentEmbed);
                $embedTitle = $independentEmbed['title'] ?? null;
                self::assertIsArray($embedTitle);
                self::assertSame($embedTitle['rendered'] ?? null, $embed->title->rendered);

                $short = $site->{$resource}()->get($id, excerptLength: 3);
                $independentShort = IndependentVerifier::readResource(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    $resource,
                    $id,
                    ['context' => 'view', 'excerpt_length' => 3],
                );
                $rawExcerpt = $independentShort['excerpt'] ?? null;
                self::assertIsArray($rawExcerpt);
                self::assertNotNull($short->excerpt);
                self::assertSame($rawExcerpt['rendered'] ?? null, $short->excerpt->rendered);
                self::assertStringContainsString('Alpha Beta Gamma', $short->excerpt->rendered ?? '');
                self::assertStringNotContainsString('Delta', $short->excerpt->rendered ?? '');

                $projected = $site->{$resource}()->get($id, fields: 'title');
                $independentProjected = IndependentVerifier::readResource(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    $resource,
                    $id,
                    ['context' => 'view', '_fields' => 'title,id'],
                );
                self::assertSame($id, $projected->id);
                self::assertNull($projected->status);
                $projectedTitle = $independentProjected['title'] ?? null;
                self::assertIsArray($projectedTitle);
                self::assertSame($projectedTitle['rendered'] ?? null, $projected->title?->rendered);
            } finally {
                if (is_int($id)) {
                    $site->{$resource}()->delete($id, force: true);
                }
            }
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
