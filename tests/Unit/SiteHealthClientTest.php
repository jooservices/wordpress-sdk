<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\SiteHealthDiagnostic;
use JOOservices\WordPressSdk\Dto\SiteHealthDirectorySizes;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class SiteHealthClientTest extends TestCase
{
    public function testAllSevenOperationsReturnTypedAndCompleteResults(): void
    {
        $sizes = self::sizes();
        $diagnostic = self::diagnostic();
        $http = new QueueClient([
            new Response(200, [], self::json($sizes)),
            ...array_fill(0, 6, new Response(200, [], self::json($diagnostic))),
        ]);
        $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->siteHealth();

        $directory = $client->directorySizes();
        self::assertInstanceOf(SiteHealthDirectorySizes::class, $directory);
        self::assertSame($sizes, $directory->data);
        self::assertSame(100, $directory->raw);
        self::assertSame($sizes['total_size'], $directory->components['total_size']);

        $routes = [
            'authorization-header' => $client->authorizationHeader(),
            'background-updates' => $client->backgroundUpdates(),
            'dotorg-communication' => $client->dotOrgCommunication(),
            'https-status' => $client->httpsStatus(),
            'loopback-requests' => $client->loopbackRequests(),
            'page-cache' => $client->pageCache(),
        ];
        foreach ($routes as $route => $record) {
            self::assertInstanceOf(SiteHealthDiagnostic::class, $record);
            self::assertSame($diagnostic, $record->data);
            self::assertSame('recommended', $record->status);
            self::assertSame('Authorization header', $record->label);
            self::assertSame('authorization_header', $record->test);
            self::assertSame('<p>Details</p>', $record->description);
            self::assertSame('', $record->actions);
            self::assertSame($diagnostic['badge'], $record->badge);
        }
        self::assertCount(7, $http->requests);
        foreach (
            ['directory-sizes', ...array_map(
                static fn(string $name): string => 'tests/' . $name,
                array_keys($routes),
            )] as $index => $route
        ) {
            self::assertSame('GET', $http->requests[$index]->getMethod());
            self::assertSame('/wp-json/wp-site-health/v1/' . $route, $http->requests[$index]->getUri()->getPath());
        }
    }

    public function testInvalidTopLevelAndDiagnosticShapesAreRejected(): void
    {
        foreach (['[]', '{}', '[1]', '{"0":"bad","test":"x"}'] as $body) {
            $http = new QueueClient([new Response(200, [], $body)]);
            $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->siteHealth();
            $this->assertSdkError(static fn() => $client->authorizationHeader());
        }
        foreach (
            [
            ['label' => 1],
            ['badge' => 'bad'],
            ['badge' => ['bad']],
            ['badge' => [1 => 'bad', 'label' => 'okay']],
            ] as $mutation
        ) {
            $this->assertSdkError(
                static fn() => SiteHealthDiagnostic::fromWordPress([...self::diagnostic(), ...$mutation]),
            );
        }
    }

    public function testInvalidDirectoryShapesAreRejected(): void
    {
        foreach (
            [
            ['raw' => -1],
            ['total_size' => 'bad'],
            ['total_size' => []],
            ['uploads_size' => ['bad']],
            ['uploads_size' => [1 => 'bad', 'size' => '100 B']],
            ] as $mutation
        ) {
            $this->assertSdkError(
                static fn() => SiteHealthDirectorySizes::fromWordPress([...self::sizes(), ...$mutation]),
            );
        }
    }

    public function testWordPressPermissionErrorsArePreserved(): void
    {
        foreach (
            [
            [401, 'wordpresssdk.auth.unauthorized'],
            [403, 'wordpresssdk.auth.forbidden'],
            ] as [$status, $code]
        ) {
            $http = new QueueClient([new Response($status, [], self::json(['code' => 'rest_forbidden']))]);
            $client = (new SiteClient(new SiteConfig('https://example.test'), $http))->siteHealth();
            try {
                $client->directorySizes();
                self::fail('Site Health permission error was not raised.');
            } catch (WordPressSdkException $error) {
                self::assertSame($code, $error->errorCode());
            }
        }
    }

    private function assertSdkError(\Closure $action): void
    {
        try {
            $action();
            self::fail('Malformed Site Health data was accepted.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
        }
    }

    /** @return array<string, mixed> */
    private static function diagnostic(): array
    {
        return [
            'test' => 'authorization_header',
            'label' => 'Authorization header',
            'status' => 'recommended',
            'description' => '<p>Details</p>',
            'actions' => '',
            'badge' => ['label' => 'Performance', 'color' => 'blue'],
            'registered' => 'preserved',
        ];
    }

    /** @return array<string, mixed> */
    private static function sizes(): array
    {
        return [
            'raw' => 100,
            'total_size' => ['size' => '100 B', 'debug' => '100 bytes', 'raw' => 100],
            'uploads_size' => ['size' => '10 B', 'debug' => '10 bytes', 'raw' => 10],
        ];
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR);
    }
}
