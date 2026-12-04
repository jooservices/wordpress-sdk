<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Tests\ConsumerE2E\IndependentVerifier;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;

final class WordPressCustomPostTypeTest extends TestCase
{
    private const PLUGIN = 'wp/v2/plugins/sdk-custom-post-type/sdk-custom-post-type';

    public function testDiscoveredCustomTypeUsesItsActualNamespaceAndBase(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        $site->request('POST', self::PLUGIN, body: ['status' => 'active']);
        $id = null;

        try {
            $type = $site->discovery()->postType('sdk_book');
            self::assertSame('sdk_book', $type->slug);
            self::assertSame('sdk/v1', $type->namespace);
            self::assertSame('library-items', $type->base);
            self::assertSame('sdk/v1/library-items', $type->route);

            $books = $site->postType('sdk_book');
            $markup = '<!-- wp:paragraph --><p>SDK custom book</p><!-- /wp:paragraph -->';
            $created = $books->create(new ContentWrite(
                title: 'SDK book ' . bin2hex(random_bytes(5)),
                content: $markup,
                status: 'draft',
            ));
            $id = $created->id;
            self::assertSame('sdk_book', $created->type);
            self::assertSame($markup, $books->get($id, 'edit')->content?->raw);

            $raw = IndependentVerifier::readContentRoute(
                $fixture->url,
                $fixture->user,
                $fixture->password,
                $type->route,
                $id,
            );
            $content = $raw['content'] ?? null;
            self::assertIsArray($content);
            self::assertSame($markup, $content['raw'] ?? null);

            $published = $books->update($id, new ContentWrite(status: 'publish'));
            self::assertSame('publish', $published->status);
            self::assertSame($id, $books->list(['include' => [$id]])->items[0]->id);
            self::assertSame('publish', IndependentVerifier::readContentRoute(
                $fixture->url,
                $fixture->user,
                $fixture->password,
                $type->route,
                $id,
            )['status'] ?? null);
        } finally {
            if (is_int($id)) {
                $site->postType('sdk_book')->delete($id, force: true);
            }
            $inactive = $site->request('POST', self::PLUGIN, body: ['status' => 'inactive']);
            self::assertIsArray($inactive->data);
            self::assertSame('inactive', $inactive->data['status'] ?? null);
        }
    }
}
