<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Tests\ConsumerE2E\IndependentVerifier;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use JOOservices\WordPressSdk\Tests\Fixtures\WordPressImageFixture;
use PHPUnit\Framework\TestCase;

final class WordPressContentFeaturedMediaTest extends TestCase
{
    public function testRealImageCanBeSetAndClearedOnPostAndPageWrites(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        $imageId = WordPressImageFixture::upload($fixture);

        try {
            $media = $site->request('GET', 'wp/v2/media/' . $imageId);
            self::assertIsArray($media->data);
            self::assertSame('image', $media->data['media_type'] ?? null);

            foreach (['posts', 'pages'] as $resource) {
                $ids = [];
                try {
                    $created = $site->{$resource}()->create(new ContentWrite(
                        title: 'SDK featured create ' . bin2hex(random_bytes(5)),
                        status: 'draft',
                        additional: ['featured_media' => $imageId],
                    ));
                    $ids[] = $created->id;
                    $this->assertStoredMedia($fixture, $resource, $created->id, $imageId);

                    foreach (['update', 'replace', 'patch'] as $operation) {
                        $original = $site->{$resource}()->create(new ContentWrite(
                            title: 'SDK featured ' . $operation . ' ' . bin2hex(random_bytes(5)),
                            status: 'draft',
                        ));
                        $ids[] = $original->id;
                        $this->assertStoredMedia($fixture, $resource, $original->id, 0);
                        $updated = $site->{$resource}()->{$operation}(
                            $original->id,
                            new ContentWrite(additional: ['featured_media' => $imageId]),
                        );
                        self::assertSame($original->id, $updated->id);
                        $this->assertStoredMedia($fixture, $resource, $original->id, $imageId);
                        $site->{$resource}()->{$operation}(
                            $original->id,
                            new ContentWrite(additional: ['featured_media' => 0]),
                        );
                        $this->assertStoredMedia($fixture, $resource, $original->id, 0);
                    }
                } finally {
                    foreach (array_reverse($ids) as $id) {
                        $site->{$resource}()->delete($id, force: true);
                    }
                }
            }
        } finally {
            $deleted = $site->request('DELETE', 'wp/v2/media/' . $imageId, ['force' => true]);
            self::assertIsArray($deleted->data);
            self::assertTrue($deleted->data['deleted'] ?? null);
        }
    }

    private function assertStoredMedia(TestWordPress $fixture, string $resource, int $id, int $expected): void
    {
        $stored = IndependentVerifier::readResource(
            $fixture->url,
            $fixture->user,
            $fixture->password,
            $resource,
            $id,
        );
        self::assertSame($expected, $stored['featured_media'] ?? null, $resource . ' ' . $id);
    }
}
