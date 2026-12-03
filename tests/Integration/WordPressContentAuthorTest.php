<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Tests\ConsumerE2E\IndependentVerifier;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;

final class WordPressContentAuthorTest extends TestCase
{
    public function testNonDefaultAuthorPersistsOnCreateAndEveryUpdateVerb(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        $me = $site->request('GET', 'wp/v2/users/me', ['context' => 'edit']);
        self::assertIsArray($me->data);
        $adminId = $me->data['id'] ?? null;
        self::assertIsInt($adminId);

        $marker = 'sdkauthor' . bin2hex(random_bytes(5));
        $createdUser = $site->request('POST', 'wp/v2/users', body: [
            'username' => $marker,
            'email' => $marker . '@example.invalid',
            'password' => bin2hex(random_bytes(20)),
            'roles' => ['author'],
        ]);
        self::assertIsArray($createdUser->data);
        $authorId = $createdUser->data['id'] ?? null;
        self::assertIsInt($authorId);
        self::assertNotSame($adminId, $authorId);

        try {
            foreach (['posts', 'pages'] as $resource) {
                $ids = [];
                try {
                    $created = $site->{$resource}()->create(new ContentWrite(
                        title: $marker . ' ' . $resource . ' create',
                        status: 'draft',
                        additional: ['author' => $authorId],
                    ));
                    $ids[] = $created->id;
                    $this->assertStoredAuthor($fixture, $resource, $created->id, $authorId);

                    foreach (['update', 'replace', 'patch'] as $operation) {
                        $original = $site->{$resource}()->create(new ContentWrite(
                            title: $marker . ' ' . $resource . ' ' . $operation,
                            status: 'draft',
                        ));
                        $ids[] = $original->id;
                        $this->assertStoredAuthor($fixture, $resource, $original->id, $adminId);
                        $updated = $site->{$resource}()->{$operation}(
                            $original->id,
                            new ContentWrite(additional: ['author' => $authorId]),
                        );
                        self::assertSame($original->id, $updated->id);
                        $this->assertStoredAuthor($fixture, $resource, $original->id, $authorId);
                    }
                } finally {
                    foreach (array_reverse($ids) as $id) {
                        $site->{$resource}()->delete($id, force: true);
                    }
                }
            }
        } finally {
            $deleted = $site->request('DELETE', 'wp/v2/users/' . $authorId, [
                'force' => true,
                'reassign' => $adminId,
            ]);
            self::assertIsArray($deleted->data);
            self::assertTrue($deleted->data['deleted'] ?? null);
        }
    }

    private function assertStoredAuthor(TestWordPress $fixture, string $resource, int $id, int $expected): void
    {
        $stored = IndependentVerifier::readResource(
            $fixture->url,
            $fixture->user,
            $fixture->password,
            $resource,
            $id,
        );
        self::assertSame($expected, $stored['author'] ?? null, $resource . ' ' . $id);
    }
}
