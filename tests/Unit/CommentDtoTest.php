<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\CommentDeletion;
use JOOservices\WordPressSdk\Dto\CommentRecord;
use JOOservices\WordPressSdk\Dto\CommentWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use PHPUnit\Framework\TestCase;

final class CommentDtoTest extends TestCase
{
    public function testRecordRetainsTypedKnownAndUnknownFields(): void
    {
        $record = CommentRecord::fromWordPress([
            'id' => 5, 'post' => 4, 'parent' => 0, 'author' => 3,
            'author_name' => 'Jane', 'status' => 'approved', 'type' => 'comment',
            'link' => 'https://example.test/?p=4#comment-5',
            'content' => ['raw' => '<strong>Hello</strong>', 'rendered' => '<p><strong>Hello</strong></p>'],
            'meta' => ['rating' => 5],
        ]);
        self::assertSame(5, $record->id);
        self::assertSame(4, $record->post);
        self::assertSame(0, $record->parent);
        self::assertSame(3, $record->author);
        self::assertSame('Jane', $record->authorName);
        self::assertSame('approved', $record->status);
        self::assertSame('comment', $record->type);
        self::assertSame('https://example.test/?p=4#comment-5', $record->link);
        self::assertSame('<strong>Hello</strong>', $record->content?->raw);
        self::assertSame(['meta' => ['rating' => 5]], $record->additional);
        $sparse = CommentRecord::fromWordPress(['id' => 9]);
        self::assertNull($sparse->post);
        self::assertNull($sparse->parent);
        self::assertNull($sparse->author);
        self::assertNull($sparse->authorName);
        self::assertNull($sparse->status);
        self::assertNull($sparse->type);
        self::assertNull($sparse->link);
        self::assertNull($sparse->content);
    }

    public function testInvalidKnownRecordFieldsAreRejected(): void
    {
        foreach (
            [
            [], ['id' => 0], ['id' => '2'], ['id' => 2, 'post' => -1],
            ['id' => 2, 'post' => '4'], ['id' => 2, 'parent' => -1],
            ['id' => 2, 'author' => false], ['id' => 2, 'author_name' => []],
            ['id' => 2, 'status' => 1], ['id' => 2, 'type' => []],
            ['id' => 2, 'link' => 5], ['id' => 2, 'content' => 'raw'],
            ['id' => 2, 'content' => [['raw' => 'x']]],
            ] as $data
        ) {
            $this->assertSdkError(static fn() => CommentRecord::fromWordPress($data), 'wordpresssdk.response.invalid');
        }
    }

    public function testWriteAndDeletionContracts(): void
    {
        $write = new CommentWrite(
            content: ['raw' => '<b>Hi</b>'],
            post: 4,
            parent: 0,
            author: 3,
            status: 'approve',
            additional: ['author_name' => 'Jane'],
        );
        self::assertSame([
            'content' => ['raw' => '<b>Hi</b>'], 'post' => 4, 'parent' => 0,
            'author' => 3, 'status' => 'approve', 'author_name' => 'Jane',
        ], $write->toBody());
        self::assertSame(['content' => 'plain'], (new CommentWrite(content: 'plain'))->toBody());
        self::assertSame([], (new CommentWrite())->toBody());
        foreach ([[], ['raw' => 2], ['rendered' => 'no'], ['raw' => 'x', 'rendered' => 'y']] as $invalid) {
            $this->assertSdkError(
                static fn() => (new CommentWrite(content: $invalid))->toBody(),
                'wordpresssdk.request.invalid',
            );
        }
        foreach (
            [
            static fn() => new CommentWrite(post: 0),
            static fn() => new CommentWrite(parent: -1),
            static fn() => new CommentWrite(author: -1),
            static fn() => (new CommentWrite(content: 'a', additional: ['content' => 'b']))->toBody(),
            ] as $invalid
        ) {
            $this->assertSdkError($invalid, 'wordpresssdk.request.invalid');
        }
        $trashed = CommentDeletion::fromWordPress(['id' => 8, 'status' => 'trash']);
        self::assertFalse($trashed->permanent);
        self::assertSame(8, $trashed->record->id);
        $deleted = CommentDeletion::fromWordPress(['deleted' => true, 'previous' => ['id' => 8]]);
        self::assertTrue($deleted->permanent);
        self::assertSame(8, $deleted->record->id);
        foreach ([['deleted' => false], ['deleted' => true], ['deleted' => true, 'previous' => ['id' => 0]]] as $data) {
            $this->assertSdkError(
                static fn() => CommentDeletion::fromWordPress($data),
                'wordpresssdk.response.invalid',
            );
        }
    }

    /** @param callable(): mixed $action */
    private function assertSdkError(callable $action, string $code): void
    {
        try {
            $action();
            self::fail('Expected SDK exception.');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
        }
    }
}
