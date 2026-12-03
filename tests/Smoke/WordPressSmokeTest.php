<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Smoke;

use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;

final class WordPressSmokeTest extends TestCase
{
    public function testCreateReadAndDeleteDraftOnDisposableWordPress(): void
    {
        $client = TestWordPress::load()->client();
        $created = $client->request('POST', 'wp/v2/posts', body: [
            'title' => 'SDK smoke ' . bin2hex(random_bytes(4)),
            'content' => 'Smoke test content',
            'status' => 'draft',
        ]);
        self::assertIsArray($created->data);
        $id = $created->data['id'] ?? null;
        self::assertIsInt($id);

        try {
            $read = $client->request('GET', 'wp/v2/posts/' . $id, ['context' => 'edit']);
            self::assertIsArray($read->data);
            self::assertSame($id, $read->data['id']);
            $content = $read->data['content'] ?? null;
            self::assertIsArray($content);
            self::assertSame('Smoke test content', $content['raw']);
        } finally {
            $deleted = $client->request('DELETE', 'wp/v2/posts/' . $id, ['force' => true]);
            self::assertSame(200, $deleted->status);
        }
    }
}
