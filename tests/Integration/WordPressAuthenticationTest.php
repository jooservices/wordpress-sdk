<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Integration;

use JOOservices\Client\Client\ClientBuilder;
use JOOservices\WordPressSdk\Auth\CredentialProvider;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\TestWordPress;
use PHPUnit\Framework\TestCase;

final class WordPressAuthenticationTest extends TestCase
{
    public function testCallerSuppliedProviderAuthenticatesAgainstWordPress(): void
    {
        $site = TestWordPress::load();
        $provider = new class ($site) implements CredentialProvider {
            public function __construct(private readonly TestWordPress $site)
            {
            }

            public function credentials(): array
            {
                return ['username' => $this->site->user, 'password' => $this->site->password];
            }
        };
        $client = SiteClient::withCredentialProvider(new SiteConfig($site->url, allowHttp: true), $provider);
        $profile = $client->request('GET', 'wp/v2/users/me');

        self::assertSame(200, $profile->status);
        self::assertIsArray($profile->data);
        self::assertSame($site->user, $profile->data['slug']);
    }

    public function testMissingAndInvalidCredentialsAreUnauthorized(): void
    {
        $site = TestWordPress::load();
        $config = new SiteConfig($site->url, allowHttp: true);
        $anonymous = SiteClient::withDiscovery($config, ClientBuilder::create()->withRedirects(false)->build());
        $invalid = SiteClient::withApplicationPassword($config, $site->user, 'sdk-invalid-password-canary');

        foreach ([$anonymous, $invalid] as $client) {
            try {
                $client->request('GET', 'wp/v2/users/me');
                self::fail('Expected WordPress authentication failure.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.auth.unauthorized', $error->errorCode());
                self::assertSame(401, $error->getCode());
                self::assertStringNotContainsString('sdk-invalid-password-canary', (string) $error);
                self::assertStringNotContainsString(
                    'sdk-invalid-password-canary',
                    json_encode($error->toLogArray(), JSON_THROW_ON_ERROR),
                );
            }
        }
    }

    public function testSubscriberCanReadOwnProfileButCannotCreatePost(): void
    {
        $site = TestWordPress::load();
        $admin = $site->client();
        $marker = bin2hex(random_bytes(6));
        $userId = null;
        try {
            $created = $admin->request('POST', 'wp/v2/users', body: [
                'username' => 'sdk_auth_' . $marker,
                'email' => 'sdk-auth-' . $marker . '@example.invalid',
                'password' => bin2hex(random_bytes(20)),
                'roles' => ['subscriber'],
            ]);
            self::assertIsArray($created->data);
            self::assertIsInt($created->data['id'] ?? null);
            $userId = $created->data['id'];

            $password = $admin->request('POST', 'wp/v2/users/' . $userId . '/application-passwords', body: [
                'name' => 'SDK auth test',
            ]);
            self::assertIsArray($password->data);
            self::assertIsString($password->data['password'] ?? null);
            $subscriber = SiteClient::withApplicationPassword(
                new SiteConfig($site->url, allowHttp: true),
                'sdk_auth_' . $marker,
                $password->data['password'],
            );

            $profile = $subscriber->request('GET', 'wp/v2/users/me');
            self::assertIsArray($profile->data);
            self::assertSame($userId, $profile->data['id']);

            $adminPosts = $admin->discovery()->inspect('wp/v2/posts');
            $subscriberPosts = $subscriber->discovery()->inspect('wp/v2/posts');
            self::assertTrue($adminPosts->allows('POST'));
            self::assertFalse($subscriberPosts->allows('POST'));
            self::assertContains('POST', $subscriberPosts->registeredMethods);

            try {
                $subscriber->request('POST', 'wp/v2/posts', body: ['title' => 'Must be forbidden']);
                self::fail('Expected a capability failure.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.auth.forbidden', $error->errorCode());
                self::assertSame(403, $error->getCode());
                self::assertStringNotContainsString($password->data['password'], (string) $error);
            }
        } finally {
            if ($userId !== null) {
                $admin->request('DELETE', 'wp/v2/users/' . $userId, ['force' => true, 'reassign' => 1]);
            }
        }
    }
}
