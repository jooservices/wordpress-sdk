<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\Client\Client\ClientBuilder;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Dto\MediaWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\ConsumerE2E\IndependentVerifier;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;

final class WordPressMediaTest extends TestCase
{
    private const IMAGE = 'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAUCAIAAAA7jDsBAAAACXBIWXMAAA7EAAAOxAGVKw4b'
        . 'AAAAGElEQVQokWPUSDnBgBsw4ZEblR6VJkkaAGcxAXyKGCIiAAAAAElFTkSuQmCC';

    public function testBinaryAndMultipartUploadsMetadataActionsAndIndependentAsset(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        $media = $site->media();
        $bytes = base64_decode(self::IMAGE, true);
        $post = $site->posts()->create(new ContentWrite(title: 'SDK media parent', status: 'draft'));
        $ids = [];

        try {
            foreach ([false, true] as $multipart) {
                $created = $media->uploads()->uploadBytes(
                    $bytes,
                    'sdk-media-' . bin2hex(random_bytes(5)) . '.png',
                    'image/png',
                    new MediaWrite(
                        altText: 'Original alt',
                        post: $post->id,
                        title: ['raw' => 'SDK uploaded title'],
                        caption: ['raw' => 'SDK uploaded caption'],
                        description: ['raw' => 'SDK uploaded description'],
                    ),
                    multipart: $multipart,
                );
                $ids[] = $created->id;
                self::assertSame('image/png', $created->mimeType);
                self::assertSame('image', $created->mediaType);
                self::assertSame('Original alt', $created->altText);
                self::assertSame($post->id, $created->post);
                self::assertIsString($created->sourceUrl);
                self::assertSame($bytes, IndependentVerifier::readPublicHtml($fixture->url, $created->sourceUrl));

                $raw = IndependentVerifier::readResource(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    'media',
                    $created->id,
                );
                self::assertSame('Original alt', $raw['alt_text'] ?? null);
                self::assertSame($post->id, $raw['post'] ?? null);
                foreach (['title', 'caption', 'description'] as $field) {
                    $text = $raw[$field] ?? null;
                    self::assertIsArray($text);
                    self::assertSame('SDK uploaded ' . $field, $text['raw'] ?? null);
                }
                self::assertSame($created->id, $media->get($created->id, 'edit')->id);
                self::assertSame($created->id, $media->get($created->id, 'edit', 'title')->id);
                $projected = IndependentVerifier::readResource(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    'media',
                    $created->id,
                    ['context' => 'edit', '_fields' => 'title,id'],
                );
                self::assertSame($created->id, $projected['id'] ?? null);
                self::assertSame($created->id, $media->list(['include' => [$created->id]])->items[0]->id);
                self::assertSame($created->id, $media->page(['include' => [$created->id]])->items[0]->id);

                foreach (['update', 'replace', 'patch'] as $method) {
                    $value = 'Alt from ' . $method;
                    self::assertSame($value, $media->{$method}(
                        $created->id,
                        new MediaWrite(altText: $value),
                    )->altText);
                    $stored = IndependentVerifier::readResource(
                        $fixture->url,
                        $fixture->user,
                        $fixture->password,
                        'media',
                        $created->id,
                    );
                    self::assertSame($value, $stored['alt_text'] ?? null);
                    self::assertSame($post->id, $stored['post'] ?? null);
                }
                foreach (['update' => 'title', 'replace' => 'caption', 'patch' => 'description'] as $method => $field) {
                    $value = 'Raw ' . $field . ' from ' . $method;
                    $write = match ($field) {
                        'title' => new MediaWrite(title: ['raw' => $value]),
                        'caption' => new MediaWrite(caption: ['raw' => $value]),
                        'description' => new MediaWrite(description: ['raw' => $value]),
                    };
                    self::assertSame($created->id, $media->{$method}($created->id, $write)->id);
                    $stored = IndependentVerifier::readResource(
                        $fixture->url,
                        $fixture->user,
                        $fixture->password,
                        'media',
                        $created->id,
                    );
                    $text = $stored[$field] ?? null;
                    self::assertIsArray($text);
                    self::assertSame($value, $text['raw'] ?? null);
                }
                self::assertSame($created->id, $media->postProcess($created->id)->id);

                $edited = $media->edit($created->id, ['src' => $created->sourceUrl, 'rotation' => 90]);
                $ids[] = $edited->id;
                self::assertNotSame($created->id, $edited->id);
                self::assertIsString($edited->sourceUrl);
                self::assertNotSame($bytes, IndependentVerifier::readPublicHtml($fixture->url, $edited->sourceUrl));
                $editedRaw = IndependentVerifier::readResource(
                    $fixture->url,
                    $fixture->user,
                    $fixture->password,
                    'media',
                    $edited->id,
                );
                self::assertSame($edited->sourceUrl, $editedRaw['source_url'] ?? null);

                foreach ([$edited->id, $created->id] as $id) {
                    self::assertSame($id, $media->delete($id)->previous->id);
                    self::assertSame(404, IndependentVerifier::resourceStatus(
                        $fixture->url,
                        $fixture->user,
                        $fixture->password,
                        'media',
                        $id,
                    ));
                    $ids = array_values(array_diff($ids, [$id]));
                }
            }
        } finally {
            foreach (array_reverse($ids) as $id) {
                $media->delete($id);
            }
            $site->posts()->delete($post->id, force: true);
        }
    }

    public function testUploadTypeSizeValidationAndPermissionErrors(): void
    {
        $fixture = TestWordPress::load();
        $admin = $fixture->client();
        $anonymous = SiteClient::withDiscovery(
            new SiteConfig($fixture->url, true),
            ClientBuilder::create()->build(),
        );
        $this->assertSdkError(
            static fn() => $admin->media()->uploads()->uploadBytes(
                'MZbad',
                'sdk-blocked.exe',
                'application/x-msdownload',
            ),
            'wordpresssdk.upload.rejected',
            'rest_upload_sideload_error',
        );
        $this->assertSdkError(
            static fn() => $admin->media()->uploads()->uploadBytes('large', 'sdk-size.txt', 'text/plain', maxBytes: 2),
            'wordpresssdk.upload.toolarge',
        );
        $this->assertSdkError(
            static fn() => $anonymous->media()->uploads()->uploadBytes('text', 'sdk-private.txt', 'text/plain'),
            'wordpresssdk.auth.unauthorized',
        );
        $this->assertSdkError(
            static fn() => $admin->media()->get(999999999),
            'wordpresssdk.resource.missing',
        );
    }

    public function testAttachmentActionsRequirePermissionAndMissingItemsFail(): void
    {
        $fixture = TestWordPress::load();
        $admin = $fixture->client();
        $anonymous = SiteClient::withDiscovery(
            new SiteConfig($fixture->url, true),
            ClientBuilder::create()->build(),
        );
        $bytes = base64_decode(self::IMAGE, true);
        $created = $admin->media()->uploads()->uploadBytes(
            $bytes,
            'sdk-access-' . bin2hex(random_bytes(5)) . '.png',
            'image/png',
        );
        try {
            foreach (['update', 'replace', 'patch'] as $method) {
                $this->assertSdkError(
                    static fn() => $anonymous->media()->{$method}($created->id, new MediaWrite(altText: 'denied')),
                    'wordpresssdk.auth.unauthorized',
                );
            }
            $this->assertSdkError(
                static fn() => $anonymous->media()->edit(
                    $created->id,
                    ['src' => $created->sourceUrl, 'rotation' => 90],
                ),
                'wordpresssdk.auth.unauthorized',
            );
            $this->assertSdkError(
                static fn() => $anonymous->media()->postProcess($created->id),
                'wordpresssdk.auth.unauthorized',
            );
            $this->assertSdkError(
                static fn() => $anonymous->media()->delete($created->id),
                'wordpresssdk.auth.unauthorized',
            );
            $this->assertSdkError(
                static fn() => $admin->media()->delete($created->id, force: false),
                'wordpresssdk.resource.trashunsupported',
                'rest_trash_not_supported',
            );
            self::assertSame($created->id, $admin->media()->get($created->id)->id);
            $this->assertSdkError(
                static fn() => $admin->media()->update(999999999, new MediaWrite(altText: 'missing')),
                'wordpresssdk.resource.missing',
            );
        } finally {
            $admin->media()->delete($created->id);
        }
    }

    /** @param callable(): mixed $action */
    private function assertSdkError(callable $action, string $expected, ?string $wpCode = null): void
    {
        try {
            $action();
            self::fail('Expected SDK exception.');
        } catch (WordPressSdkException $error) {
            self::assertSame($expected, $error->errorCode());
            if ($wpCode !== null) {
                self::assertSame($wpCode, $error->getContext()['wp_code'] ?? null);
            }
        }
    }
}
