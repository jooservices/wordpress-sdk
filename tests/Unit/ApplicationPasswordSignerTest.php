<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use InvalidArgumentException;
use JOOservices\WordPressSdk\Auth\ApplicationPasswordSigner;
use JOOservices\WordPressSdk\Auth\CredentialProvider;
use JOOservices\WordPressSdk\Auth\StaticApplicationPassword;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use Nyholm\Psr7\Request;
use PHPUnit\Framework\TestCase;

final class ApplicationPasswordSignerTest extends TestCase
{
    public function testCallerProviderIsReadForEachRequest(): void
    {
        $provider = new class implements CredentialProvider {
            public string $password = 'first-canary';

            public function credentials(): array
            {
                return ['username' => 'developer', 'password' => $this->password];
            }
        };
        $signer = new ApplicationPasswordSigner(new SiteConfig('https://example.test'), $provider);
        $request = new Request('GET', 'https://example.test/wp-json/wp/v2/users/me');

        self::assertSame(
            'Basic ' . base64_encode('developer:first-canary'),
            $signer->sign($request)->getHeaderLine('Authorization'),
        );
        $provider->password = 'rotated-canary';
        self::assertSame(
            'Basic ' . base64_encode('developer:rotated-canary'),
            $signer->sign($request)->getHeaderLine('Authorization'),
        );
        self::assertFalse($request->hasHeader('Authorization'));
    }

    public function testStaticCredentialsAreAbsentFromJsonAndErrorText(): void
    {
        $provider = new StaticApplicationPassword('developer', 'sdk-secret-canary');
        self::assertSame('{}', json_encode($provider, JSON_THROW_ON_ERROR));

        try {
            new StaticApplicationPassword('developer:invalid', 'sdk-secret-canary');
            self::fail('Expected invalid Basic authentication username.');
        } catch (InvalidArgumentException $error) {
            self::assertStringNotContainsString('sdk-secret-canary', (string) $error);
        }
    }

    public function testProviderCannotReturnEmptyCredentials(): void
    {
        $provider = new class implements CredentialProvider {
            public function credentials(): array
            {
                return ['username' => '', 'password' => 'sdk-secret-canary'];
            }
        };
        $this->expectException(InvalidArgumentException::class);
        (new ApplicationPasswordSigner(new SiteConfig('https://example.test'), $provider))
            ->sign(new Request('GET', 'https://example.test/wp-json/'));
    }

    public function testSignerRejectsDifferentOriginBeforeRequestingCredentials(): void
    {
        $provider = new class implements CredentialProvider {
            public int $calls = 0;

            public function credentials(): array
            {
                $this->calls++;

                return ['username' => 'developer', 'password' => 'sdk-secret-canary'];
            }
        };
        $signer = new ApplicationPasswordSigner(new SiteConfig('https://example.test'), $provider);
        try {
            $signer->sign(new Request('GET', 'https://other.test/wp-json/'));
            self::fail('Expected cross-origin authentication to fail.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.auth.origin', $error->errorCode());
            self::assertSame(0, $provider->calls);
        }
    }

    public function testProviderExceptionCannotLeakSecret(): void
    {
        $provider = new class implements CredentialProvider {
            public function credentials(): array
            {
                throw new InvalidArgumentException('sdk-secret-canary');
            }
        };
        $signer = new ApplicationPasswordSigner(new SiteConfig('https://example.test'), $provider);
        try {
            $signer->sign(new Request('GET', 'https://example.test/wp-json/'));
            self::fail('Expected credential provider failure.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.auth.providerfailed', $error->errorCode());
            self::assertNull($error->getPrevious());
            self::assertStringNotContainsString('sdk-secret-canary', (string) $error);
            self::assertStringNotContainsString(
                'sdk-secret-canary',
                json_encode($error->toLogArray(), JSON_THROW_ON_ERROR),
            );
        }
    }
}
