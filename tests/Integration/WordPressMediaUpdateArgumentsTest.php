<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Dto\MediaWrite;
use JOOservices\WordPressSdk\Tests\ConsumerE2E\IndependentVerifier;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class WordPressMediaUpdateArgumentsTest extends TestCase
{
    private const IMAGE = 'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAUCAIAAAA7jDsBAAAACXBIWXMAAA7EAAAOxAGVKw4b'
        . 'AAAAGElEQVQokWPUSDnBgBsw4ZEblR6VJkkaAGcxAXyKGCIiAAAAAElFTkSuQmCC';

    public function testEveryAdvertisedMediaItemWriteArgumentPersistsForAllVerbs(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        $media = $site->media();
        $bytes = base64_decode(self::IMAGE, true);
        $marker = 'sdkmediawrite' . bin2hex(random_bytes(5));
        $parent = $site->posts()->create(new ContentWrite(title: $marker . ' parent', status: 'draft'));
        $ids = [];

        try {
            $me = $site->request('GET', 'wp/v2/users/me')->data;
            self::assertIsArray($me);
            $author = $me['id'] ?? null;
            self::assertIsInt($author);
            $fields = self::fields();
            self::assertMatchesContracts($fixture->version, $fields);

            foreach (['update' => 'POST', 'replace' => 'PUT', 'patch' => 'PATCH'] as $operation => $verb) {
                foreach ($fields as $field) {
                    $created = $media->uploads()->uploadBytes(
                        $bytes,
                        $marker . '-' . $operation . '-' . $field . '-' . bin2hex(random_bytes(3)) . '.png',
                        'image/png',
                    );
                    $ids[] = $created->id;
                    $value = self::value($field, $created->id, $author, $parent->id, $marker);
                    try {
                        $updated = $media->{$operation}($created->id, new MediaWrite(additional: [$field => $value]));
                    } catch (Throwable $error) {
                        throw new RuntimeException(
                            $verb . ' ' . $field . ': ' . $error->getMessage(),
                            previous: $error,
                        );
                    }
                    self::assertSame($created->id, $updated->id, $verb . ' ' . $field);
                    $raw = IndependentVerifier::readResource(
                        $fixture->url,
                        $fixture->user,
                        $fixture->password,
                        'media',
                        $created->id,
                    );
                    $actual = $raw[$field] ?? null;
                    if (in_array($field, ['title', 'caption', 'description'], true)) {
                        self::assertIsArray($actual, $verb . ' ' . $field);
                        $actual = $actual['raw'] ?? null;
                    }
                    self::assertSame($value, $actual, $verb . ' ' . $field);
                }
            }
        } finally {
            foreach (array_reverse($ids) as $id) {
                $media->delete($id);
            }
            $site->posts()->delete($parent->id, force: true);
        }
    }

    /** @return list<string> */
    private static function fields(): array
    {
        return [
            'alt_text', 'author', 'caption', 'comment_status', 'date', 'date_gmt',
            'description', 'featured_media', 'id', 'meta', 'ping_status', 'post',
            'slug', 'status', 'template', 'title',
        ];
    }

    private static function value(string $field, int $id, int $author, int $parent, string $marker): mixed
    {
        return match ($field) {
            'alt_text' => 'SDK updated alternative text',
            'author' => $author,
            'caption' => 'SDK updated caption',
            'comment_status', 'ping_status' => 'closed',
            'date', 'date_gmt' => '2020-01-02T03:04:05',
            'description' => 'SDK updated description',
            'featured_media' => 0,
            'id' => $id,
            'meta' => [],
            'post' => $parent,
            'slug' => $marker . '-slug-' . bin2hex(random_bytes(4)),
            'status' => 'private',
            'template' => '',
            'title' => $marker . ' changed',
            default => throw new RuntimeException('Missing media update value: ' . $field),
        };
    }

    /** @param list<string> $fields */
    private static function assertMatchesContracts(string $version, array $fields): void
    {
        $path = dirname(__DIR__, 2) . '/resources/wordpress/' . $version . '-rest-contract.json';
        $manifest = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        $routes = $manifest['routes'] ?? null;
        self::assertIsArray($routes);
        $route = $routes['/wp/v2/media/(?P<id>[\d]+)'] ?? null;
        self::assertIsArray($route);
        $endpoints = $route['endpoints'] ?? null;
        self::assertIsArray($endpoints);
        $expected = $fields;
        sort($expected);
        foreach (['POST', 'PUT', 'PATCH'] as $verb) {
            $matched = false;
            foreach ($endpoints as $endpoint) {
                if (! is_array($endpoint)) {
                    continue;
                }
                $methods = $endpoint['methods'] ?? null;
                if (! is_array($methods) || ! in_array($verb, $methods, true)) {
                    continue;
                }
                $arguments = $endpoint['args'] ?? null;
                self::assertIsArray($arguments);
                $advertised = array_keys($arguments);
                sort($advertised);
                self::assertSame($expected, $advertised, $verb . ' WordPress ' . $version);
                $matched = true;
                break;
            }
            self::assertTrue($matched, $verb . ' WordPress ' . $version);
        }
    }
}
