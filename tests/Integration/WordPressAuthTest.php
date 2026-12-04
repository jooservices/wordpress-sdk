<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Security\ApplicationPassword;
use JOOservices\WordPressSdk\SiteClient;
use PHPUnit\Framework\TestCase;

final class WordPressAuthTest extends TestCase
{
    public function testWordPressRolesAndFormattedPostRoundTrip(): void
    {
        $url = getenv('JOOWP_TEST_AUTH_URL');
        $credentialsPath = getenv('JOOWP_TEST_AUTH_CREDENTIALS_FILE');
        if (! is_string($url) || $url === '' || ! is_string($credentialsPath) || $credentialsPath === '') {
            self::markTestSkipped('Disposable WordPress auth fixture is not configured.');
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            self::fail('WordPress auth integration must use loopback.');
        }
        $json = file_get_contents($credentialsPath);
        self::assertIsString($json);
        /** @var array{admin: array{username: string, password: string}, subscriber: array{username: string, password: string}} $users */
        $users = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $config = new SiteConfig($url, allowHttp: true);
        $admin = new SiteClient($config, credentials: new ApplicationPassword(
            $users['admin']['username'],
            $users['admin']['password'],
        ));
        $subscriber = new SiteClient($config, credentials: new ApplicationPassword(
            $users['subscriber']['username'],
            $users['subscriber']['password'],
        ));
        $content = '<!-- wp:paragraph --><p>JOOWP-10 Tiếng Việt <strong>bold</strong></p><!-- /wp:paragraph -->';
        $postId = null;
        try {
            $created = $admin->request('POST', 'wp/v2/posts', [], [
                'status' => 'draft',
                'title' => 'JOOWP-10 temporary auth test',
                'content' => $content,
            ]);
            self::assertSame(201, $created->status);
            $createdData = json_decode($created->body, true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($createdData);
            $postId = $createdData['id'] ?? null;
            self::assertIsInt($postId);
            $read = $admin->request('GET', 'wp/v2/posts/' . $postId, ['context' => 'edit']);
            $post = json_decode($read->body, true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($post);
            $postContent = $post['content'] ?? null;
            self::assertIsArray($postContent);
            self::assertSame($content, $postContent['raw'] ?? null);
            $this->assertAuthError($subscriber, 403, 'wordpresssdk.auth.forbidden');
            $invalid = new SiteClient($config, credentials: new ApplicationPassword(
                $users['admin']['username'],
                'sdk-canary-invalid-password',
            ));
            $this->assertAuthError($invalid, 401, 'wordpresssdk.auth.unauthorized');
            $this->assertAuthError(new SiteClient($config), 401, 'wordpresssdk.auth.unauthorized');
        } finally {
            if (is_int($postId)) {
                $admin->request('DELETE', 'wp/v2/posts/' . $postId, ['force' => true]);
            }
        }
    }

    private function assertAuthError(SiteClient $client, int $status, string $code): void
    {
        try {
            $client->request('POST', 'wp/v2/posts', [], [
                'status' => 'draft', 'title' => 'Must not be created',
            ]);
            self::fail('Expected WordPress authentication or capability failure.');
        } catch (WordPressSdkException $error) {
            self::assertSame($status, $error->getCode());
            self::assertSame($code, $error->errorCode());
            self::assertStringNotContainsString('sdk-canary-invalid-password', (string) $error);
        }
    }
}
