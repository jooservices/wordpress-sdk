<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Tests\ConsumerE2E\IndependentVerifier;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class WordPressContentUpdateArgumentsTest extends TestCase
{
    public function testEveryAdvertisedUpdateArgumentPersistsForAllThreeVerbs(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        $marker = 'sdkupdate' . bin2hex(random_bytes(5));
        $tagId = null;
        $categoryId = null;

        try {
            $tag = $site->request('POST', 'wp/v2/tags', body: ['name' => $marker]);
            self::assertIsArray($tag->data);
            $tagId = $tag->data['id'] ?? null;
            self::assertIsInt($tagId);
            $category = $site->request('POST', 'wp/v2/categories', body: ['name' => $marker]);
            self::assertIsArray($category->data);
            $categoryId = $category->data['id'] ?? null;
            self::assertIsInt($categoryId);

            foreach (['posts', 'pages'] as $resource) {
                $ids = [];
                try {
                    $baseline = $site->{$resource}()->create(new ContentWrite(
                        title: $marker . ' baseline',
                        status: 'draft',
                    ));
                    $ids[] = $baseline->id;
                    $authorId = $baseline->additional['author'] ?? null;
                    self::assertIsInt($authorId);
                    $fields = self::fieldNames($resource);
                    $this->assertMatchesContracts($resource, $fields);

                    foreach (['update' => 'POST', 'replace' => 'PUT', 'patch' => 'PATCH'] as $operation => $verb) {
                        foreach ($fields as $field) {
                            $title = $marker . ' ' . $resource . ' ' . $operation . ' ' . $field;
                            $created = $site->{$resource}()->create(new ContentWrite(
                                title: $title,
                                status: 'draft',
                            ));
                            $ids[] = $created->id;
                            $value = self::updatedValue(
                                $field,
                                $title,
                                $created->id,
                                $authorId,
                                $categoryId,
                                $tagId,
                                $baseline->id,
                            );
                            try {
                                $updated = $site->{$resource}()->{$operation}(
                                    $created->id,
                                    self::writeFor($field, $value),
                                );
                            } catch (Throwable $error) {
                                throw new RuntimeException(
                                    $resource . ' ' . $verb . ' ' . $field . ': ' . $error->getMessage(),
                                    previous: $error,
                                );
                            }
                            self::assertSame($created->id, $updated->id, $resource . ' ' . $verb . ' ' . $field);
                            $raw = IndependentVerifier::readResource(
                                $fixture->url,
                                $fixture->user,
                                $fixture->password,
                                $resource,
                                $created->id,
                            );
                            self::assertSame($created->id, $raw['id'] ?? null, $resource . ' ' . $verb . ' ' . $field);
                            $actual = $raw[$field] ?? null;
                            if (in_array($field, ['title', 'content', 'excerpt'], true)) {
                                self::assertIsArray($actual, $resource . ' ' . $verb . ' ' . $field);
                                $actual = $actual['raw'] ?? null;
                            }
                            self::assertSame($value, $actual, $resource . ' ' . $verb . ' ' . $field);
                        }
                    }
                } finally {
                    foreach (array_reverse($ids) as $id) {
                        $site->{$resource}()->delete($id, force: true);
                    }
                }
            }
        } finally {
            if (is_int($categoryId)) {
                $site->request('DELETE', 'wp/v2/categories/' . $categoryId, ['force' => true]);
            }
            if (is_int($tagId)) {
                $site->request('DELETE', 'wp/v2/tags/' . $tagId, ['force' => true]);
            }
        }
    }

    /** @return list<string> */
    private static function fieldNames(string $resource): array
    {
        $common = [
            'author', 'comment_status', 'content', 'date', 'date_gmt', 'excerpt',
            'featured_media', 'id', 'meta', 'password', 'ping_status', 'slug',
            'status', 'template', 'title',
        ];
        return array_merge($common, $resource === 'posts'
            ? ['categories', 'format', 'sticky', 'tags']
            : ['menu_order', 'parent']);
    }

    private static function updatedValue(
        string $field,
        string $title,
        int $id,
        int $authorId,
        int $categoryId,
        int $tagId,
        int $parentId,
    ): mixed {
        return match ($field) {
            'author' => $authorId,
            'categories' => [$categoryId],
            'comment_status', 'ping_status' => 'closed',
            'content' => '<!-- wp:paragraph --><p>Updated via SDK</p><!-- /wp:paragraph -->',
            'date', 'date_gmt' => '2020-01-02T03:04:05',
            'excerpt' => 'Updated via SDK',
            'featured_media' => 0,
            'format' => 'aside',
            'id' => $id,
            'menu_order' => 7,
            'meta' => ['footnotes' => 'SDK update note'],
            'parent' => $parentId,
            'password' => 'sdk-password',
            'slug' => str_replace(' ', '-', $title) . '-slug',
            'status' => 'publish',
            'sticky' => true,
            'tags' => [$tagId],
            'template' => '',
            'title' => $title . ' changed',
            default => throw new RuntimeException('Missing update argument fixture: ' . $field),
        };
    }

    private static function writeFor(string $field, mixed $value): ContentWrite
    {
        if (in_array($field, ['title', 'content', 'excerpt', 'status', 'slug'], true)) {
            if (!is_string($value)) {
                throw new RuntimeException('A common update field must be a string in this scenario.');
            }
            return new ContentWrite(
                title: $field === 'title' ? $value : null,
                content: $field === 'content' ? $value : null,
                excerpt: $field === 'excerpt' ? $value : null,
                status: $field === 'status' ? $value : null,
                slug: $field === 'slug' ? $value : null,
            );
        }

        return new ContentWrite(additional: [$field => $value]);
    }

    /** @param list<string> $fields */
    private function assertMatchesContracts(string $resource, array $fields): void
    {
        foreach (['7.1.5', '7.0.9', '6.9.12'] as $version) {
            $path = __DIR__ . '/../../resources/wordpress/' . $version . '-rest-contract.json';
            $manifest = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($manifest);
            $routes = $manifest['routes'] ?? null;
            self::assertIsArray($routes);
            $route = $routes['/wp/v2/' . $resource . '/(?P<id>[\\d]+)'] ?? null;
            self::assertIsArray($route);
            $endpoints = $route['endpoints'] ?? null;
            self::assertIsArray($endpoints);
            $expected = $fields;
            sort($expected);
            foreach (['POST', 'PUT', 'PATCH'] as $verb) {
                $matched = false;
                foreach ($endpoints as $endpoint) {
                    if (!is_array($endpoint)) {
                        continue;
                    }
                    $methods = $endpoint['methods'] ?? null;
                    if (!is_array($methods) || !in_array($verb, $methods, true)) {
                        continue;
                    }
                    $arguments = $endpoint['args'] ?? null;
                    self::assertIsArray($arguments);
                    $advertised = array_keys($arguments);
                    sort($advertised);
                    self::assertSame($advertised, $expected, $resource . ' ' . $verb . ' WordPress ' . $version);
                    $matched = true;
                    break;
                }
                self::assertTrue($matched, $resource . ' ' . $verb . ' WordPress ' . $version);
            }
        }
    }
}
