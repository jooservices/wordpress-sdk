<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Dto\MediaWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Tests\ConsumerE2E\IndependentVerifier;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;

final class WordPressMediaCreateArgumentsTest extends TestCase
{
    private const IMAGE = 'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAUCAIAAAA7jDsBAAAACXBIWXMAAA7EAAAOxAGVKw4b'
        . 'AAAAGElEQVQokWPUSDnBgBsw4ZEblR6VJkkaAGcxAXyKGCIiAAAAAElFTkSuQmCC';

    public function testAdvertisedMediaCreateArgumentsHaveRepresentativeOutcomes(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        $media = $site->media();
        $bytes = base64_decode(self::IMAGE, true);
        $parent = $site->posts()->create(new ContentWrite(title: 'Media argument parent', status: 'draft'));
        try {
            $me = $site->request('GET', 'wp/v2/users/me')->data;
            self::assertIsArray($me);
            $author = $me['id'] ?? null;
            self::assertIsInt($author);
            $cases = self::cases($author, $parent->id, $fixture->version);
            self::assertAdvertisedArgumentNames($fixture->version, array_keys($cases));

            foreach ($cases as $argument => $value) {
                $created = null;
                try {
                    $created = $media->uploads()->uploadBytes(
                        $bytes,
                        'sdk-media-arg-' . $argument . '-' . bin2hex(random_bytes(4)) . '.png',
                        'image/png',
                        new MediaWrite(additional: [$argument => $value]),
                    );
                    $raw = IndependentVerifier::readResource(
                        $fixture->url,
                        $fixture->user,
                        $fixture->password,
                        'media',
                        $created->id,
                    );
                    self::assertSame($created->id, $raw['id'] ?? null, $argument);
                    if (in_array($argument, ['convert_format', 'generate_sub_sizes'], true)) {
                        self::assertSame('image/png', $raw['mime_type'] ?? null, $argument);
                        continue;
                    }
                    $actual = $raw[$argument] ?? null;
                    if (in_array($argument, ['title', 'caption', 'description'], true)) {
                        self::assertIsArray($actual, $argument);
                        $actual = $actual['raw'] ?? null;
                    }
                    self::assertSame($argument === 'status' ? 'inherit' : $value, $actual, $argument);
                } finally {
                    if ($created !== null) {
                        $media->delete($created->id);
                    }
                }
            }
        } finally {
            $site->posts()->delete($parent->id, force: true);
        }
    }

    public function testAdvertisedFeaturedMediaArgumentReturnsErrorAndOrphanIsCleaned(): void
    {
        $fixture = TestWordPress::load();
        $media = $fixture->client()->media();
        $bytes = base64_decode(self::IMAGE, true);
        $marker = 'sdk-featured-error-' . bin2hex(random_bytes(5));

        try {
            $media->uploads()->uploadBytes(
                $bytes,
                $marker . '.png',
                'image/png',
                new MediaWrite(additional: ['featured_media' => 0]),
            );
            self::fail('Expected WordPress to reject featured_media on an attachment.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.validation.failed', $error->errorCode());
            self::assertSame('rest_no_featured_media', $error->getContext()['wp_code'] ?? null);
        } finally {
            foreach ($media->list(['search' => $marker, 'per_page' => 100])->items as $orphan) {
                $media->delete($orphan->id);
            }
        }
        self::assertSame([], $media->list(['search' => $marker, 'per_page' => 100])->items);
    }

    /** @return array<string, mixed> */
    private static function cases(int $author, int $parent, string $version): array
    {
        $cases = [
            'alt_text' => 'SDK alternative text',
            'author' => $author,
            'caption' => 'SDK caption',
            'comment_status' => 'closed',
            'date' => '2020-01-02T03:04:05',
            'date_gmt' => '2020-01-02T03:04:05',
            'description' => 'SDK description',
            'meta' => [],
            'ping_status' => 'closed',
            'post' => $parent,
            'slug' => 'sdk-media-argument-' . bin2hex(random_bytes(4)),
            'status' => 'draft',
            'template' => '',
            'title' => 'SDK title',
        ];
        if ($version === '7.1.5') {
            $cases['convert_format'] = false;
            $cases['generate_sub_sizes'] = false;
        }
        return $cases;
    }

    /** @param list<string> $covered */
    private static function assertAdvertisedArgumentNames(string $version, array $covered): void
    {
        $path = dirname(__DIR__, 2) . '/resources/wordpress/' . $version . '-rest-contract.json';
        $manifest = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        $routes = $manifest['routes'] ?? null;
        self::assertIsArray($routes);
        $route = $routes['/wp/v2/media'] ?? null;
        self::assertIsArray($route);
        $endpoints = $route['endpoints'] ?? null;
        self::assertIsArray($endpoints);
        $advertised = null;
        foreach ($endpoints as $endpoint) {
            if (is_array($endpoint) && ($endpoint['methods'] ?? null) === ['POST']) {
                $arguments = $endpoint['args'] ?? null;
                self::assertIsArray($arguments);
                $advertised = array_keys($arguments);
                break;
            }
        }
        self::assertIsArray($advertised);
        $covered[] = 'featured_media';
        if ($version === '7.1.5') {
            $covered[] = 'url'; // Separate createFromUrl contract; live success remains open.
        }
        sort($advertised);
        sort($covered);
        self::assertSame($advertised, $covered, 'WordPress ' . $version . ' media POST');
    }
}
