<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Http\RequestExecutor;
use JOOservices\WordPressSdk\Security\ApplicationPassword;
use JOOservices\WordPressSdk\Security\CredentialProvider;
use JOOservices\WordPressSdk\SiteClient;
use InvalidArgumentException;
use LogicException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RequestExecutorAuthTest extends TestCase
{
    public function testAuthenticatedRequestSendsHeaderWithoutExposingItInResult(): void
    {
        $http = new RecordingClient(new Response(200, [], '{"id":1}'));
        $site = new SiteClient('https://example.test', $http, new ApplicationPassword('editor', 'sdk-canary-secret'));
        $result = $site->request('GET', 'wp/v2/users/me');
        self::assertSame(
            'Basic ' . base64_encode('editor:sdk-canary-secret'),
            $http->request?->getHeaderLine('Authorization'),
        );
        self::assertStringNotContainsString('sdk-canary-secret', (string) json_encode($result));
    }

    /** @return iterable<string, array{int, string}> */
    public static function authFailures(): iterable
    {
        yield 'missing or invalid credentials' => [401, 'wordpresssdk.auth.unauthorized'];
        yield 'insufficient capability' => [403, 'wordpresssdk.auth.forbidden'];
    }

    #[DataProvider('authFailures')]
    public function testAuthFailuresHaveDistinctSafeCodes(int $status, string $expectedCode): void
    {
        $http = new RecordingClient(new Response($status, [], 'sdk-canary-secret'));
        try {
            (new SiteClient('https://example.test', $http, new ApplicationPassword('editor', 'sdk-canary-secret')))
                ->request('GET', 'wp/v2/users/me');
            self::fail('Expected authentication failure.');
        } catch (WordPressSdkException $error) {
            self::assertSame($expectedCode, $error->errorCode());
            self::assertSame($status, $error->getCode());
            self::assertStringNotContainsString('sdk-canary-secret', (string) $error);
            self::assertStringNotContainsString('sdk-canary-secret', (string) json_encode($error->getContext()));
        }
    }

    public function testAuthenticatedSiteRejectsInjectedClientThatMayFollowRedirects(): void
    {
        $unsafe = new class implements ClientInterface {
            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                throw new LogicException('The unsafe transport must not be called.');
            }
        };
        $this->expectException(InvalidArgumentException::class);
        new SiteClient('https://example.test', $unsafe, new ApplicationPassword('editor', 'sdk-canary-secret'));
    }

    public function testMalformedProviderValueIsRejectedWithoutLeakingIt(): void
    {
        $provider = new class implements CredentialProvider {
            public function authorizationHeader(): string
            {
                return "sdk-canary-secret\r\nUnsafe: value";
            }
        };
        try {
            $executor = new RequestExecutor(
                new SiteConfig('https://example.test'),
                new RecordingClient(new Response()),
                credentials: $provider,
            );
            $executor->request('GET', 'wp/v2/users/me');
            self::fail('Expected invalid authorization value.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.auth.invalid', $error->errorCode());
            self::assertStringNotContainsString('sdk-canary-secret', (string) $error);
        }
    }
}
