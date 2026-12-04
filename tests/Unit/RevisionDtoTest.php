<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\RevisionDeletion;
use JOOservices\WordPressSdk\Dto\RevisionRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use PHPUnit\Framework\TestCase;

final class RevisionDtoTest extends TestCase
{
    public function testRevisionKeepsRawRenderedFieldsAndExtensionData(): void
    {
        $record = RevisionRecord::fromWordPress([
            'id' => 9,
            'parent' => 3,
            'title' => ['raw' => 'Draft title', 'rendered' => 'Draft title'],
            'content' => ['raw' => '<!-- wp:paragraph -->'],
            'excerpt' => [],
            'author' => 4,
        ], 3);

        self::assertSame(9, $record->id);
        self::assertSame(3, $record->parent);
        self::assertSame('Draft title', $record->title?->raw);
        self::assertSame('<!-- wp:paragraph -->', $record->content?->raw);
        self::assertNull($record->excerpt?->raw);
        self::assertSame(['author' => 4], $record->additional);
        $minimal = RevisionRecord::fromWordPress(['id' => 1, 'parent' => 3], 3);
        self::assertNull($minimal->title);
        self::assertNull($minimal->content);
        self::assertNull($minimal->excerpt);
    }

    public function testRevisionRejectsInvalidIdentityParentAndTextFields(): void
    {
        foreach (
            [
                ['id' => 0, 'parent' => 3],
                ['id' => '9', 'parent' => 3],
                ['id' => 9, 'parent' => 4],
                ['id' => 9, 'parent' => 3, 'title' => 'wrong'],
                ['id' => 9, 'parent' => 3, 'content' => ['wrong']],
                ['id' => 9, 'parent' => 3, 'excerpt' => 3],
            ] as $data
        ) {
            $this->assertInvalid(static fn() => RevisionRecord::fromWordPress($data, 3));
        }
    }

    public function testDeletionRequiresWrapperAndValidPreviousRecord(): void
    {
        $deleted = RevisionDeletion::fromWordPress([
            'deleted' => true,
            'previous' => ['id' => 9, 'parent' => 3],
        ], 3);
        self::assertSame(9, $deleted->previous->id);

        foreach ([[], ['deleted' => false, 'previous' => []], ['deleted' => true, 'previous' => false]] as $data) {
            $this->assertInvalid(static fn() => RevisionDeletion::fromWordPress($data, 3));
        }
        $this->assertInvalid(static fn() => RevisionDeletion::fromWordPress([
            'deleted' => true,
            'previous' => ['id' => 9, 'parent' => 4],
        ], 3));
    }

    private function assertInvalid(callable $action): void
    {
        try {
            $action();
            self::fail('Expected an invalid WordPress revision response.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
        }
    }
}
