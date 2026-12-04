<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use InvalidArgumentException;
use JOOservices\WordPressSdk\Configuration\SiteConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SiteConfigTest extends TestCase
{
    public function testSubdirectorySiteKeepsItsRestRoot(): void
    {
        self::assertSame(
            'https://example.test/blog/wp-json/',
            (new SiteConfig('https://example.test/blog/'))->restRoot,
        );
    }

    public function testPlainHttpRequiresExplicitTestOptIn(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SiteConfig('http://localhost:8080');
    }

    public function testExplicitHttpIsAcceptedForDisposableSite(): void
    {
        self::assertSame('http://localhost:8080/wp-json/', (new SiteConfig('http://localhost:8080', true))->restRoot);
    }

    public function testHttpOptInCannotSendCredentialsToRemoteHost(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SiteConfig('http://example.test', allowHttp: true);
    }

    public function testCredentialsInSiteUrlAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SiteConfig('https://user:password@example.test');
    }

    public function testInvalidSiteUrlIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SiteConfig('/relative');
    }

    public function testDiscoveredPlainPermalinkRootIsAcceptedOnSameOrigin(): void
    {
        $config = new SiteConfig('https://example.test/blog');
        $discovered = $config->withDiscoveredRestRoot('https://example.test/blog/?rest_route=/');

        self::assertSame('https://example.test/blog/?rest_route=/', $discovered->restRoot);
        self::assertSame('https://example.test/blog/wp-json/', $config->restRoot);
    }

    public function testPathStyleRestRootWithoutTrailingSlashIsNormalized(): void
    {
        $config = (new SiteConfig('https://example.test'))
            ->withDiscoveredRestRoot('https://example.test/wp-json');

        self::assertSame('https://example.test/wp-json/', $config->restRoot);
    }

    public function testCrossOriginRestRootIsRejectedBeforeCredentialsAreUsed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new SiteConfig('https://example.test'))->withDiscoveredRestRoot('https://other.test/wp-json/');
    }

    public function testExplicitDefaultPortMatchesImplicitOriginPort(): void
    {
        self::assertSame(
            'https://example.test/wp-json/',
            (new SiteConfig('https://example.test:443'))
                ->withDiscoveredRestRoot('https://example.test/wp-json/')->restRoot,
        );
        self::assertSame(
            'http://localhost/wp-json/',
            (new SiteConfig('http://localhost:80', true))
                ->withDiscoveredRestRoot('http://localhost/wp-json/')->restRoot,
        );
    }

    public function testDifferentNonDefaultOriginPortIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new SiteConfig('https://example.test:8443'))->withDiscoveredRestRoot('https://example.test/wp-json/');
    }

    public function testNetworkSettingsRemainImmutableAcrossDiscovery(): void
    {
        $config = new SiteConfig(
            'https://example.test/blog',
            timeoutSeconds: 4.0,
            connectTimeout: 2.0,
            retryAttempts: 3,
        );
        $discovered = $config->withDiscoveredRestRoot('https://example.test/blog/?rest_route=/');

        self::assertSame(4.0, $discovered->timeoutSeconds);
        self::assertSame(2.0, $discovered->connectTimeout);
        self::assertSame(3, $discovered->retryAttempts);
        self::assertSame('https://example.test/blog/wp-json/', $config->restRoot);
    }

    public function testOriginCheckDistinguishesSchemeHostAndPort(): void
    {
        $config = new SiteConfig('https://example.test:8443/blog');

        self::assertTrue($config->isSameOrigin('https://example.test:8443/wp-json/'));
        self::assertFalse($config->isSameOrigin('https://other.test:8443/wp-json/'));
        self::assertFalse($config->isSameOrigin('https://example.test/wp-json/'));
    }

    /** @return iterable<string, array{float, float, int}> */
    public static function invalidNetworkSettings(): iterable
    {
        yield 'zero timeout' => [0.0, 10.0, 1];
        yield 'infinite timeout' => [INF, 10.0, 1];
        yield 'negative connect timeout' => [30.0, -1.0, 1];
        yield 'zero retry attempts' => [30.0, 10.0, 0];
    }

    #[DataProvider('invalidNetworkSettings')]
    public function testInvalidNetworkSettingsAreRejected(float $timeout, float $connectTimeout, int $attempts): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SiteConfig(
            'https://example.test',
            timeoutSeconds: $timeout,
            connectTimeout: $connectTimeout,
            retryAttempts: $attempts,
        );
    }
}
