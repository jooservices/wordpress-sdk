<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\TermDeletion;
use JOOservices\WordPressSdk\Dto\TermRecord;
use JOOservices\WordPressSdk\Dto\TermWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use PHPUnit\Framework\TestCase;

final class TermDtoTest extends TestCase
{
    public function testTypedTermAndSparseProjection(): void
    {
        $record = TermRecord::fromWordPress([
            'id' => 4, 'name' => 'News', 'slug' => 'news', 'description' => 'Recent',
            'taxonomy' => 'category', 'link' => 'https://example.test/category/news/',
            'parent' => 0, 'count' => 2, 'meta' => ['colour' => 'red'], 'other' => 1,
        ]);
        self::assertSame(4, $record->id);
        self::assertSame('News', $record->name);
        self::assertSame('news', $record->slug);
        self::assertSame('Recent', $record->description);
        self::assertSame('category', $record->taxonomy);
        self::assertSame('https://example.test/category/news/', $record->link);
        self::assertSame(0, $record->parent);
        self::assertSame(2, $record->count);
        self::assertSame(['colour' => 'red'], $record->meta);
        self::assertSame(['other' => 1], $record->additional);
        $sparse = TermRecord::fromWordPress(['id' => 7]);
        foreach (['name', 'slug', 'description', 'taxonomy', 'link', 'parent', 'count', 'meta'] as $field) {
            self::assertNull($sparse->{$field});
        }
    }

    public function testInvalidTermResponseIsRejected(): void
    {
        foreach (
            [
            [], ['id' => 0], ['id' => '2'], ['id' => 1, 'name' => []],
            ['id' => 1, 'slug' => 2], ['id' => 1, 'description' => false],
            ['id' => 1, 'taxonomy' => []], ['id' => 1, 'link' => 1],
            ['id' => 1, 'parent' => -1], ['id' => 1, 'parent' => '2'],
            ['id' => 1, 'count' => -1], ['id' => 1, 'count' => false],
            ['id' => 1, 'meta' => 'x'],
            ] as $data
        ) {
            $this->assertError(static fn() => TermRecord::fromWordPress($data), 'wordpresssdk.response.invalid');
        }
    }

    public function testTermWriteAndPermanentDeletion(): void
    {
        self::assertSame([], (new TermWrite())->toBody());
        self::assertSame([
            'name' => 'News', 'description' => 'Recent', 'slug' => 'news',
            'parent' => 0, 'meta' => ['colour' => 'red'], 'id' => 4,
        ], (new TermWrite('News', 'Recent', 'news', 0, ['colour' => 'red'], ['id' => 4]))->toBody());
        self::assertSame(4, TermDeletion::fromWordPress(['deleted' => true, 'previous' => ['id' => 4]])->record->id);
        $this->assertError(static fn() => new TermWrite(parent: -1), 'wordpresssdk.request.invalid');
        $this->assertError(
            static fn() => (new TermWrite(name: 'a', additional: ['name' => 'b']))->toBody(),
            'wordpresssdk.request.invalid',
        );
        $invalidDeletions = [
            [], ['deleted' => false], ['deleted' => true], ['deleted' => true, 'previous' => ['id' => 0]],
        ];
        foreach ($invalidDeletions as $data) {
            $this->assertError(static fn() => TermDeletion::fromWordPress($data), 'wordpresssdk.response.invalid');
        }
    }

    /** @param callable(): mixed $action */
    private function assertError(callable $action, string $code): void
    {
        try {
            $action();
            self::fail('Expected SDK error.');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
        }
    }
}
