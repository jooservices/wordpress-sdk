<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Tests\ConsumerE2E\IndependentVerifier;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class WordPressContentCreateArgumentsTest extends TestCase
{
    public function testEveryAdvertisedPostAndPageCreateArgumentPersists(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        $marker = 'sdkcreate' . bin2hex(random_bytes(5));
        $tagId = null;

        try {
            $tagResponse = $site->request('POST', 'wp/v2/tags', body: ['name' => $marker]);
            self::assertIsArray($tagResponse->data);
            $tagId = $tagResponse->data['id'] ?? null;
            self::assertIsInt($tagId);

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
                    $categoryIds = $baseline->additional['categories'] ?? null;
                    $cases = self::commonCases($marker, $authorId);
                    if ($resource === 'posts') {
                        self::assertIsArray($categoryIds);
                        $categoryId = $categoryIds[0] ?? null;
                        self::assertIsInt($categoryId);
                        $cases += self::postCases($categoryId, $tagId);
                    } else {
                        $cases += self::pageCases($baseline->id);
                    }
                    $this->assertMatchesContracts($resource, $cases);

                    foreach ($cases as $argument => $value) {
                        $write = self::writeFor($argument, $value, $marker . ' ' . $argument);
                        try {
                            $created = $site->{$resource}()->create($write);
                        } catch (Throwable $error) {
                            throw new RuntimeException(
                                $resource . ' ' . $argument . ': ' . $error->getMessage(),
                                previous: $error,
                            );
                        }
                        $ids[] = $created->id;
                        $raw = IndependentVerifier::readResource(
                            $fixture->url,
                            $fixture->user,
                            $fixture->password,
                            $resource,
                            $created->id,
                        );
                        self::assertSame($created->id, $raw['id'] ?? null, $resource . ' ' . $argument);
                        $actual = $raw[$argument] ?? null;
                        if (in_array($argument, ['title', 'content', 'excerpt'], true)) {
                            self::assertIsArray($actual, $resource . ' ' . $argument);
                            $actual = $actual['raw'] ?? null;
                        }
                        self::assertSame($value, $actual, $resource . ' ' . $argument);
                    }
                } finally {
                    foreach (array_reverse($ids) as $id) {
                        $site->{$resource}()->delete($id, force: true);
                    }
                }
            }
        } finally {
            if (is_int($tagId)) {
                $site->request('DELETE', 'wp/v2/tags/' . $tagId, ['force' => true]);
            }
        }
    }

    /** @return array<string, mixed> */
    private static function commonCases(string $marker, int $authorId): array
    {
        return [
            'author' => $authorId,
            'comment_status' => 'closed',
            'content' => '<!-- wp:paragraph --><p>SDK create</p><!-- /wp:paragraph -->',
            'date' => '2020-01-02T03:04:05',
            'date_gmt' => '2020-01-02T03:04:05',
            'excerpt' => 'SDK create excerpt',
            'featured_media' => 0,
            'meta' => ['footnotes' => 'SDK create note'],
            'password' => $marker . 'secret',
            'ping_status' => 'closed',
            'slug' => $marker . '-slug',
            'status' => 'publish',
            'template' => '',
            'title' => $marker . ' custom title',
        ];
    }

    /** @return array<string, mixed> */
    private static function postCases(int $categoryId, int $tagId): array
    {
        return [
            'categories' => [$categoryId],
            'format' => 'aside',
            'sticky' => true,
            'tags' => [$tagId],
        ];
    }

    /** @return array<string, mixed> */
    private static function pageCases(int $parentId): array
    {
        return [
            'menu_order' => 7,
            'parent' => $parentId,
        ];
    }

    private static function writeFor(string $field, mixed $value, string $title): ContentWrite
    {
        if (in_array($field, ['title', 'content', 'excerpt', 'status', 'slug'], true)) {
            if (!is_string($value)) {
                throw new RuntimeException('A common create field must be a string in this scenario.');
            }
            return new ContentWrite(
                title: $field === 'title' ? $value : $title,
                content: $field === 'content' ? $value : null,
                excerpt: $field === 'excerpt' ? $value : null,
                status: $field === 'status' ? $value : 'draft',
                slug: $field === 'slug' ? $value : null,
            );
        }

        return new ContentWrite(title: $title, status: 'draft', additional: [$field => $value]);
    }

    /** @param array<string, mixed> $cases */
    private function assertMatchesContracts(string $resource, array $cases): void
    {
        foreach (['7.1.5', '7.0.9', '6.9.12'] as $version) {
            $path = __DIR__ . '/../../resources/wordpress/' . $version . '-rest-contract.json';
            $manifest = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($manifest);
            $routes = $manifest['routes'] ?? null;
            self::assertIsArray($routes);
            $route = $routes['/wp/v2/' . $resource] ?? null;
            self::assertIsArray($route);
            $endpoints = $route['endpoints'] ?? null;
            self::assertIsArray($endpoints);
            $post = null;
            foreach ($endpoints as $endpoint) {
                if (!is_array($endpoint)) {
                    continue;
                }
                $methods = $endpoint['methods'] ?? null;
                if (is_array($methods) && in_array('POST', $methods, true)) {
                    $post = $endpoint;
                    break;
                }
            }
            self::assertIsArray($post);
            $arguments = $post['args'] ?? null;
            self::assertIsArray($arguments);
            $advertised = array_keys($arguments);
            $covered = array_keys($cases);
            sort($advertised);
            sort($covered);
            self::assertSame($advertised, $covered, $resource . ' WordPress ' . $version);
        }
    }
}
