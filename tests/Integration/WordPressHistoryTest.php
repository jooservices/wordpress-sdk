<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\WordPressSdk\Dto\ContentWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Tests\ConsumerE2E\IndependentVerifier;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;

final class WordPressHistoryTest extends TestCase
{
    private const PLUGIN = 'wp/v2/plugins/sdk-custom-post-type/sdk-custom-post-type';

    public function testBuiltInAndCustomContentHistoryMatchesIndependentWordPress(): void
    {
        $fixture = TestWordPress::load();
        $site = $fixture->client();
        $site->request('POST', self::PLUGIN, body: ['status' => 'active']);

        try {
            $routes = [
                'post' => 'wp/v2/posts',
                'page' => 'wp/v2/pages',
                'sdk_book' => 'sdk/v1/library-items',
            ];
            foreach ($routes as $type => $route) {
                $client = match ($type) {
                    'post' => $site->posts(),
                    'page' => $site->pages(),
                    default => $site->postType($type),
                };
                $created = $client->create(new ContentWrite(
                    title: 'SDK history ' . bin2hex(random_bytes(5)),
                    content: 'First version',
                    status: 'publish',
                ));
                $id = $created->id;

                try {
                    $client->update($id, new ContentWrite(content: 'Second version'));
                    $revisions = $client->revisions($id)->list(['context' => 'edit']);
                    self::assertNotEmpty($revisions->items, $type);
                    $revision = $revisions->items[0];
                    self::assertSame($id, $revision->parent);
                    $loadedRevision = $client->revisions($id)->get($revision->id, 'edit');
                    self::assertSame($revision->id, $loadedRevision->id);
                    $rawRevision = IndependentVerifier::readContentRoute(
                        $fixture->url,
                        $fixture->user,
                        $fixture->password,
                        $route . '/' . $id . '/revisions',
                        $revision->id,
                    );
                    self::assertSame($revision->id, $rawRevision['id'] ?? null);
                    self::assertSame($id, $rawRevision['parent'] ?? null);
                    $revisionContent = $rawRevision['content'] ?? null;
                    self::assertIsArray($revisionContent);
                    self::assertSame($revisionContent['raw'] ?? null, $loadedRevision->content?->raw);

                    $autosave = $client->autosaves($id)->create(new ContentWrite(content: 'Autosaved version'));
                    self::assertSame($id, $autosave->parent);
                    self::assertSame('Autosaved version', $autosave->content?->raw);
                    self::assertSame($autosave->id, $client->autosaves($id)->get($autosave->id, 'edit')->id);
                    self::assertSame($autosave->id, $client->autosaves($id)->list(['context' => 'edit'])->items[0]->id);
                    $rawAutosave = IndependentVerifier::readContentRoute(
                        $fixture->url,
                        $fixture->user,
                        $fixture->password,
                        $route . '/' . $id . '/autosaves',
                        $autosave->id,
                    );
                    $autosaveContent = $rawAutosave['content'] ?? null;
                    self::assertIsArray($autosaveContent);
                    self::assertSame('Autosaved version', $autosaveContent['raw'] ?? null);
                    self::assertSame('Second version', $client->get($id, 'edit')->content?->raw);

                    if ($type === 'sdk_book') {
                        $deleted = $client->revisions($id)->delete($revision->id);
                        self::assertTrue($deleted->deleted);
                        self::assertSame($revision->id, $deleted->previous->id);
                    } else {
                        try {
                            $client->revisions($id)->delete($revision->id);
                            self::fail('WordPress unexpectedly allowed default revision deletion.');
                        } catch (WordPressSdkException $error) {
                            self::assertSame('wordpresssdk.auth.forbidden', $error->errorCode());
                            self::assertSame('rest_cannot_delete', $error->getContext()['wp_code'] ?? null);
                        }
                    }
                    self::assertSame($type === 'sdk_book' ? 404 : 200, IndependentVerifier::contentRouteStatus(
                        $fixture->url,
                        $fixture->user,
                        $fixture->password,
                        $route . '/' . $id . '/revisions',
                        $revision->id,
                    ));
                } finally {
                    $client->delete($id, force: true);
                }
            }

            $notes = $site->postType('sdk_note');
            foreach (['revisions', 'autosaves'] as $method) {
                try {
                    $notes->{$method}(1)->list();
                    self::fail('WordPress exposed a disabled history route.');
                } catch (WordPressSdkException $error) {
                    self::assertSame('wordpresssdk.route.unavailable', $error->errorCode());
                }
            }
        } finally {
            $inactive = $site->request('POST', self::PLUGIN, body: ['status' => 'inactive']);
            self::assertIsArray($inactive->data);
            self::assertSame('inactive', $inactive->data['status'] ?? null);
        }
    }
}
