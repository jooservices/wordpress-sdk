<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\ContentDeletion;
use JOOservices\WordPressSdk\Dto\ContentRecord;
use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use PHPUnit\Framework\TestCase;

final class ContentDtoTest extends TestCase
{
    public function testKnownFieldsAreTypedAndUnknownFieldsRemainAvailable(): void
    {
        $record = ContentRecord::fromWordPress([
            'id' => 21,
            'type' => 'post',
            'status' => 'draft',
            'slug' => 'hello',
            'link' => 'https://example.test/hello/',
            'title' => ['raw' => 'Xin chào', 'rendered' => 'Xin chào'],
            'content' => ['raw' => '<!-- wp:paragraph -->', 'rendered' => '<p>Xin chào</p>'],
            'excerpt' => ['rendered' => '<p>Excerpt</p>'],
            'categories' => [3, 4],
            'plugin_field' => ['nested' => true],
        ], 'post');

        self::assertSame(21, $record->id);
        self::assertSame('post', $record->type);
        self::assertSame('draft', $record->status);
        self::assertSame('hello', $record->slug);
        self::assertSame('https://example.test/hello/', $record->link);
        self::assertSame('Xin chào', $record->title?->raw);
        self::assertSame('<!-- wp:paragraph -->', $record->content?->raw);
        self::assertSame('<p>Excerpt</p>', $record->excerpt?->rendered);
        self::assertSame(['categories' => [3, 4], 'plugin_field' => ['nested' => true]], $record->additional);
    }

    public function testSparseContextAndEmptyTextObjectRemainRepresentable(): void
    {
        $record = ContentRecord::fromWordPress(['id' => 2, 'title' => []], 'page');
        self::assertSame('page', $record->type);
        self::assertNull($record->status);
        self::assertNull($record->slug);
        self::assertNull($record->link);
        self::assertNull($record->title?->raw);
        self::assertNull($record->content);
        self::assertNull($record->excerpt);
    }

    public function testMalformedKnownFieldsFailWithStableResponseCode(): void
    {
        foreach (
            [
                [['id' => '2'], 'post'],
                [['id' => 0], 'post'],
                [['id' => 2, 'type' => 'page'], 'post'],
                [['id' => 2, 'status' => 12], 'post'],
                [['id' => 2, 'slug' => false], 'post'],
                [['id' => 2, 'link' => []], 'post'],
                [['id' => 2, 'title' => 'bad'], 'post'],
                [['id' => 2, 'content' => [['raw' => 'bad']]], 'post'],
                [['id' => 2, 'excerpt' => ['rendered' => 2]], 'post'],
            ] as [$data, $type]
        ) {
            try {
                ContentRecord::fromWordPress($data, $type);
                self::fail('Expected an invalid content record.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
            }
        }
    }

    public function testWriteBodyIncludesCommonAndTypeSpecificFieldsWithoutCollisions(): void
    {
        $write = new ContentWrite(
            title: 'Xin chào',
            content: '<!-- wp:paragraph --><p>Xin chào</p><!-- /wp:paragraph -->',
            excerpt: 'Short',
            status: 'draft',
            slug: 'hello',
            additional: ['categories' => [3], 'meta' => ['source' => 'sdk']],
        );
        self::assertSame([
            'title' => 'Xin chào',
            'content' => '<!-- wp:paragraph --><p>Xin chào</p><!-- /wp:paragraph -->',
            'excerpt' => 'Short',
            'status' => 'draft',
            'slug' => 'hello',
            'categories' => [3],
            'meta' => ['source' => 'sdk'],
        ], $write->toBody());
        self::assertSame([], (new ContentWrite())->toBody());

        try {
            (new ContentWrite(title: 'first', additional: ['title' => 'second']))->toBody();
            self::fail('Expected duplicate field rejection.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
        }
        try {
            (new ContentWrite(additional: ['status' => 'publish']))->toBody();
            self::fail('Expected reserved field rejection.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
        }
    }

    public function testWriteBodyPreservesRawTextObjectsAndRejectsMalformedObjects(): void
    {
        $write = new ContentWrite(
            title: ['raw' => 'A title'],
            content: ['raw' => '<!-- wp:paragraph --><p>Body</p><!-- /wp:paragraph -->'],
            excerpt: ['raw' => 'Summary'],
        );
        self::assertSame([
            'title' => ['raw' => 'A title'],
            'content' => ['raw' => '<!-- wp:paragraph --><p>Body</p><!-- /wp:paragraph -->'],
            'excerpt' => ['raw' => 'Summary'],
        ], $write->toBody());

        foreach (
            [
                new ContentWrite(title: []),
                new ContentWrite(content: ['raw' => 7]),
                new ContentWrite(excerpt: ['raw' => 'Summary', 'rendered' => 'Ignored']),
            ] as $invalid
        ) {
            try {
                $invalid->toBody();
                self::fail('Expected malformed raw text object rejection.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
            }
        }
    }

    public function testDeletionDistinguishesTrashFromPermanentRemoval(): void
    {
        $trash = ContentDeletion::fromWordPress(['id' => 9, 'status' => 'trash'], 'post');
        self::assertFalse($trash->permanent);
        self::assertSame(9, $trash->record->id);
        self::assertSame('trash', $trash->record->status);

        $permanent = ContentDeletion::fromWordPress([
            'deleted' => true,
            'previous' => ['id' => 9, 'type' => 'post'],
        ], 'post');
        self::assertTrue($permanent->permanent);
        self::assertSame(9, $permanent->record->id);

        foreach ([['deleted' => false], ['deleted' => true, 'previous' => 'bad']] as $malformed) {
            try {
                ContentDeletion::fromWordPress($malformed, 'post');
                self::fail('Expected invalid deletion response.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
            }
        }
    }
}
