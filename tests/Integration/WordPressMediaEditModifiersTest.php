<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Tests\ConsumerE2E\IndependentVerifier;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;

final class WordPressMediaEditModifiersTest extends TestCase
{
    private const IMAGE = 'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAUCAIAAAA7jDsBAAAACXBIWXMAAA7EAAAOxAGVKw4b'
        . 'AAAAGElEQVQokWPUSDnBgBsw4ZEblR6VJkkaAGcxAXyKGCIiAAAAAElFTkSuQmCC';

    public function testFlipRotateAndCropModifiersReturnPublicEditedAttachments(): void
    {
        $fixture = TestWordPress::load();
        $media = $fixture->client()->media();
        $bytes = base64_decode(self::IMAGE, true);
        $this->assertContractModifiers($fixture->version);
        $cases = [
            'flip' => ['type' => 'flip', 'args' => ['flip' => ['horizontal' => true, 'vertical' => false]]],
            'rotate' => ['type' => 'rotate', 'args' => ['angle' => 90]],
            'crop' => ['type' => 'crop', 'args' => ['left' => 0, 'top' => 0, 'width' => 50, 'height' => 50]],
        ];
        $ids = [];

        try {
            foreach ($cases as $name => $modifier) {
                $original = $media->uploads()->uploadBytes(
                    $bytes,
                    'sdk-edit-' . $name . '-' . bin2hex(random_bytes(4)) . '.png',
                    'image/png',
                );
                $ids[] = $original->id;
                self::assertIsString($original->sourceUrl);
                $edited = $media->edit($original->id, [
                    'src' => $original->sourceUrl,
                    'modifiers' => [$modifier],
                ]);
                $ids[] = $edited->id;
                self::assertNotSame($original->id, $edited->id, $name);
                self::assertIsString($edited->sourceUrl);
                $public = IndependentVerifier::readPublicHtml($fixture->url, $edited->sourceUrl);
                self::assertNotSame('', $public, $name);
                $size = getimagesizefromstring($public);
                self::assertIsArray($size, $name);
                self::assertSame('image/png', $size['mime'], $name);
                $stored = IndependentVerifier::readResource(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    'media',
                    $edited->id,
                );
                self::assertSame($edited->sourceUrl, $stored['source_url'] ?? null, $name);
            }
        } finally {
            foreach (array_reverse($ids) as $id) {
                $media->delete($id);
            }
        }
    }

    public function testEditMetadataAndLegacyCropArgumentsPersist(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        $media = $site->media();
        $bytes = base64_decode(self::IMAGE, true);
        $this->assertContractModifiers($fixture->version);
        $parent = $site->posts()->create(new ContentWrite(title: 'SDK edited media parent', status: 'draft'));
        $ids = [];

        try {
            $original = $media->uploads()->uploadBytes(
                $bytes,
                'sdk-edit-metadata-' . bin2hex(random_bytes(4)) . '.png',
                'image/png',
            );
            $ids[] = $original->id;
            self::assertIsString($original->sourceUrl);
            $withMetadata = $media->edit($original->id, [
                'src' => $original->sourceUrl,
                'modifiers' => [['type' => 'rotate', 'args' => ['angle' => 90]]],
                'alt_text' => 'Edited image alt',
                'title' => ['raw' => 'Edited image title'],
                'caption' => ['raw' => 'Edited image caption'],
                'description' => ['raw' => 'Edited image description'],
                'post' => $parent->id,
            ]);
            $ids[] = $withMetadata->id;
            $stored = IndependentVerifier::readResource(
                $fixture->url,
                $fixture->user,
                $fixture->password,
                'media',
                $withMetadata->id,
            );
            self::assertSame('Edited image alt', $stored['alt_text'] ?? null);
            self::assertSame($parent->id, $stored['post'] ?? null);
            foreach (['title', 'caption', 'description'] as $field) {
                $text = $stored[$field] ?? null;
                self::assertIsArray($text);
                self::assertSame('Edited image ' . $field, $text['raw'] ?? null);
            }

            $legacy = $media->edit($original->id, [
                'src' => $original->sourceUrl,
                'x' => 0,
                'y' => 0,
                'width' => 50,
                'height' => 50,
            ]);
            $ids[] = $legacy->id;
            self::assertNotSame($original->id, $legacy->id);
            self::assertIsString($legacy->sourceUrl);
            $public = IndependentVerifier::readPublicHtml($fixture->url, $legacy->sourceUrl);
            $size = getimagesizefromstring($public);
            self::assertIsArray($size);
            self::assertSame('image/png', $size['mime']);
        } finally {
            foreach (array_reverse($ids) as $id) {
                $media->delete($id);
            }
            $site->posts()->delete($parent->id, force: true);
        }
    }

    private function assertContractModifiers(string $version): void
    {
        $path = dirname(__DIR__, 2) . '/resources/wordpress/' . $version . '-rest-contract.json';
        $manifest = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        $routes = $manifest['routes'] ?? null;
        self::assertIsArray($routes);
        $route = $routes['/wp/v2/media/(?P<id>[\\d]+)/edit'] ?? null;
        self::assertIsArray($route);
        $endpoints = $route['endpoints'] ?? null;
        self::assertIsArray($endpoints);
        $endpoint = $endpoints[0] ?? null;
        self::assertIsArray($endpoint);
        $arguments = $endpoint['args'] ?? null;
        self::assertIsArray($arguments);
        $names = array_keys($arguments);
        sort($names);
        self::assertSame(
            ['alt_text', 'caption', 'description', 'height', 'modifiers', 'post',
                'rotation', 'src', 'title', 'width', 'x', 'y'],
            $names,
            'WordPress ' . $version . ' edit arguments',
        );
        $modifiers = $arguments['modifiers'] ?? null;
        self::assertIsArray($modifiers);
        $items = $modifiers['items'] ?? null;
        self::assertIsArray($items);
        $variants = $items['oneOf'] ?? null;
        self::assertIsArray($variants);
        $types = [];
        foreach ($variants as $variant) {
            self::assertIsArray($variant);
            $properties = $variant['properties'] ?? null;
            self::assertIsArray($properties);
            $type = $properties['type'] ?? null;
            self::assertIsArray($type);
            $enum = $type['enum'] ?? null;
            self::assertIsArray($enum);
            $name = $enum[0] ?? null;
            self::assertIsString($name);
            $types[] = $name;
        }
        sort($types);
        self::assertSame(['crop', 'flip', 'rotate'], $types, 'WordPress ' . $version . ' edit modifiers');
    }
}
