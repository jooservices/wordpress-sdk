<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\MediaDeletion;
use JOOservices\WordPressSdk\Dto\MediaRecord;
use JOOservices\WordPressSdk\Dto\MediaWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use PHPUnit\Framework\TestCase;

final class MediaDtoTest extends TestCase
{
    public function testMediaRecordTypesKnownFieldsAndPreservesExtensions(): void
    {
        $record = MediaRecord::fromWordPress([
            'id' => 7, 'type' => 'attachment', 'status' => 'inherit',
            'source_url' => 'https://example.test/image.png', 'mime_type' => 'image/png',
            'media_type' => 'image', 'alt_text' => 'Alt', 'post' => 3,
            'title' => ['raw' => 'Title'], 'caption' => ['rendered' => '<p>Caption</p>'],
            'description' => [], 'media_details' => ['width' => 10], 'plugin_field' => true,
        ]);
        self::assertSame(7, $record->id);
        self::assertSame('image/png', $record->mimeType);
        self::assertSame('image', $record->mediaType);
        self::assertSame('Alt', $record->altText);
        self::assertSame(3, $record->post);
        self::assertSame('Title', $record->title?->raw);
        self::assertSame('<p>Caption</p>', $record->caption?->rendered);
        self::assertNull($record->description?->raw);
        self::assertSame(['width' => 10], $record->mediaDetails);
        self::assertSame(['plugin_field' => true], $record->additional);

        $sparse = MediaRecord::fromWordPress(['id' => 2]);
        self::assertNull($sparse->sourceUrl);
        self::assertNull($sparse->status);
        self::assertNull($sparse->mimeType);
        self::assertNull($sparse->mediaType);
        self::assertNull($sparse->altText);
        self::assertNull($sparse->post);
        self::assertNull($sparse->title);
        self::assertNull($sparse->caption);
        self::assertNull($sparse->description);
        self::assertSame([], $sparse->mediaDetails);
    }

    public function testInvalidKnownFieldsAreRejected(): void
    {
        foreach (
            [
                ['id' => 0], ['id' => '2'], ['id' => 2, 'type' => 'post'],
                ['id' => 2, 'post' => -1], ['id' => 2, 'post' => '3'],
                ['id' => 2, 'media_details' => 'bad'], ['id' => 2, 'status' => 1],
                ['id' => 2, 'source_url' => []], ['id' => 2, 'mime_type' => false],
                ['id' => 2, 'media_type' => 9], ['id' => 2, 'alt_text' => []],
                ['id' => 2, 'title' => 'bad'], ['id' => 2, 'caption' => [['raw' => 'bad']]],
                ['id' => 2, 'description' => ['raw' => 3]],
            ] as $data
        ) {
            $this->assertSdkError(
                static fn() => MediaRecord::fromWordPress($data),
                'wordpresssdk.response.invalid',
            );
        }
        $this->assertSdkError(
            static fn() => MediaDeletion::fromWordPress(['deleted' => false]),
            'wordpresssdk.response.invalid',
        );
        $this->assertSdkError(
            static fn() => MediaDeletion::fromWordPress(['deleted' => true, 'previous' => ['id' => 0]]),
            'wordpresssdk.response.invalid',
        );
    }

    public function testWriteAndDeleteContracts(): void
    {
        $write = new MediaWrite(
            altText: 'Photo',
            post: 3,
            title: 'Title',
            caption: 'Caption',
            description: 'Description',
            additional: ['meta' => ['license' => 'MIT']],
        );
        self::assertSame([
            'alt_text' => 'Photo', 'post' => 3, 'title' => 'Title', 'caption' => 'Caption',
            'description' => 'Description', 'meta' => ['license' => 'MIT'],
        ], $write->toBody());
        self::assertSame([], (new MediaWrite())->toBody());
        self::assertSame(['title' => ''], (new MediaWrite(title: ['raw' => '']))->toBody());
        self::assertSame(['title' => '0'], (new MediaWrite(title: ['raw' => '0']))->toBody());
        self::assertSame([
            'title' => 'Raw title',
            'caption' => ['raw' => 'Raw caption'],
            'description' => ['raw' => 'Raw description'],
        ], (new MediaWrite(
            title: ['raw' => 'Raw title'],
            caption: ['raw' => 'Raw caption'],
            description: ['raw' => 'Raw description'],
        ))->toBody());
        foreach ([[], ['raw' => 2], ['rendered' => 'Unsupported'], ['raw' => 'A', 'rendered' => 'B']] as $invalid) {
            $this->assertSdkError(
                static fn() => (new MediaWrite(title: $invalid))->toBody(),
                'wordpresssdk.request.invalid',
            );
        }
        $this->assertSdkError(static fn() => new MediaWrite(post: -1), 'wordpresssdk.request.invalid');
        $this->assertSdkError(
            static fn() => (new MediaWrite(altText: 'A', additional: ['alt_text' => 'B']))->toBody(),
            'wordpresssdk.request.invalid',
        );
        $deletion = MediaDeletion::fromWordPress(['deleted' => true, 'previous' => ['id' => 5]]);
        self::assertTrue($deletion->permanent);
        self::assertSame(5, $deletion->record->id);
        $trashed = MediaDeletion::fromWordPress(['id' => 6, 'type' => 'attachment', 'status' => 'trash']);
        self::assertFalse($trashed->permanent);
        self::assertSame('trash', $trashed->record->status);
    }

    private function assertSdkError(callable $action, string $expected): void
    {
        try {
            $action();
            self::fail('Expected SDK exception.');
        } catch (WordPressSdkException $error) {
            self::assertSame($expected, $error->errorCode());
        }
    }
}
