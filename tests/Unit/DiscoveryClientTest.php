<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Discovery\AccessStatus;
use JOOservices\WordPressSdk\Discovery\IndexDocument;
use JOOservices\WordPressSdk\Discovery\RouteIndex;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\DiscoverySequenceClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class DiscoveryClientTest extends TestCase
{
    public function testSiteAndNamespaceDocumentsPreserveCompleteMetadata(): void
    {
        $root = [
            'name' => 'JOOservices', 'description' => 'A site', 'url' => 'https://example.test',
            'home' => 'https://example.test/', 'namespaces' => ['wp/v2'],
            'routes' => ['/wp/v2/posts' => ['namespace' => 'wp/v2', 'methods' => ['GET', 'POST'],
                'endpoints' => [['methods' => ['GET'], 'args' => ['context' => ['default' => 'view']]]]]],
            'site_icon' => 42,
        ];
        $namespace = [
            'namespace' => 'wp/v2',
            'routes' => ['/wp/v2/posts' => ['namespace' => 'wp/v2', 'methods' => ['GET', 'POST'],
                'endpoints' => [['methods' => ['GET'], 'args' => ['context' => ['default' => 'view']]]]]],
            '_links' => ['up' => [['href' => 'https://example.test/wp-json/']]],
        ];
        $http = new DiscoverySequenceClient(
            new Response(200, [], json_encode($root, JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode($namespace, JSON_THROW_ON_ERROR)),
        );
        $discovery = (new SiteClient('https://example.test', $http))->discovery();
        $site = $discovery->siteIndex();
        self::assertInstanceOf(IndexDocument::class, $site);
        self::assertNull($site->namespace);
        self::assertSame('JOOservices', $site->name);
        self::assertSame('A site', $site->description);
        self::assertSame('https://example.test', $site->url);
        self::assertSame('https://example.test/', $site->home);
        self::assertSame($root, $site->data);
        self::assertTrue($site->routes->hasNamespace('wp/v2'));
        self::assertSame(['GET', 'POST'], $site->routes->advertisedMethods('wp/v2/posts'));
        $section = $discovery->namespaceIndex('wp/v2');
        self::assertSame('wp/v2', $section->namespace);
        self::assertSame($namespace, $section->data);
        self::assertSame(['GET', 'POST'], $section->routes->advertisedMethods('wp/v2/posts'));
        self::assertSame(
            'view',
            $section->data['routes']['/wp/v2/posts']['endpoints'][0]['args']['context']['default'],
        );
        self::assertSame('/wp-json/', $http->requests[0]->getUri()->getPath());
        self::assertSame('/wp-json/wp/v2', $http->requests[1]->getUri()->getPath());
    }

    public function testIndexDocumentsRejectInvalidInputAndMetadata(): void
    {
        $http = new DiscoverySequenceClient(new Response(200, [], '{}'));
        $discovery = (new SiteClient('https://example.test', $http))->discovery();
        foreach (['', '../wp/v2', 'wp/v2/other', 'WP/v2', '/wp/v2'] as $namespace) {
            try {
                $discovery->namespaceIndex($namespace);
                self::fail('Expected invalid namespace.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
            }
        }
        self::assertCount(0, $http->requests);
        foreach (['{"namespace":"other/v1","routes":{}}', '{"namespace":"wp/v2","routes":[]}'] as $body) {
            $client = (new SiteClient('https://example.test', new DiscoverySequenceClient(
                new Response(200, [], $body),
            )))->discovery();
            try {
                $client->namespaceIndex('wp/v2');
                self::fail('Expected invalid namespace document.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.discovery.invalid', $error->errorCode());
            }
        }
        foreach (
            ['{"namespaces":[],"routes":{},"name":false}',
                '{"namespaces":[],"routes":{},"description":false}',
                '{"namespaces":[],"routes":{},"url":false}',
                '{"namespaces":[],"routes":{},"home":false}'] as $body
        ) {
            $client = (new SiteClient('https://example.test', new DiscoverySequenceClient(
                new Response(200, [], $body),
            )))->discovery();
            try {
                $client->siteIndex();
                self::fail('Expected invalid site metadata.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.discovery.invalid', $error->errorCode());
            }
        }
        foreach ([[0 => 'bad'], ['namespace' => 'wrong']] as $data) {
            try {
                IndexDocument::fromWordPress($data, new RouteIndex([], []), null);
                self::fail('Expected invalid index metadata.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.discovery.invalid', $error->errorCode());
            }
        }
    }

    public function testIndexAndOptionsParseAdvertisedMethodsAndSchema(): void
    {
        $http = new DiscoverySequenceClient(
            new Response(200, [], json_encode([
                'namespaces' => ['wp/v2', 'wp/v2'],
                'routes' => [
                    '/wp/v2/posts' => ['methods' => ['GET', 'POST', 'GET']],
                    '/other/v1/items' => ['methods' => ['GET', 'PURGE', 'X_CUSTOM', 'X_CUSTOM']],
                ],
            ], JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode([
                'methods' => ['GET', 'POST', 'X_CUSTOM'],
                'schema' => ['title' => 'post', 'properties' => ['content' => [
                    'type' => 'string', 'enum' => ['plain', 'html'],
                ], '123' => ['type' => 'integer']]],
            ], JSON_THROW_ON_ERROR)),
        );
        $discovery = (new SiteClient('https://one.example.test', $http))->discovery();
        $index = $discovery->index();
        self::assertSame(['wp/v2'], $index->namespaces);
        self::assertTrue($index->hasNamespace('wp/v2'));
        self::assertTrue($index->hasRoute('wp/v2/posts'));
        self::assertFalse($index->hasRoute('missing/v1/items'));
        self::assertSame(['GET', 'POST'], $index->advertisedMethods('wp/v2/posts'));
        self::assertSame(['GET', 'PURGE', 'X_CUSTOM'], $index->advertisedMethods('other/v1/items'));
        $options = $discovery->options('wp/v2/posts');
        self::assertSame(['GET', 'POST', 'X_CUSTOM'], $options->methods);
        self::assertSame('post', $options->schema['title']);
        $properties = $options->schema['properties'] ?? null;
        self::assertIsArray($properties);
        self::assertSame(
            ['type' => 'string', 'enum' => ['plain', 'html']],
            $properties['content'],
        );
        self::assertSame(['type' => 'integer'], $properties[123]);
        self::assertSame('GET', $http->requests[0]->getMethod());
        self::assertSame('OPTIONS', $http->requests[1]->getMethod());
    }

    public function testDiscoveryIsPerClientAndMakesFreshRequestsWithoutCache(): void
    {
        $first = new DiscoverySequenceClient(
            new Response(200, [], '{"namespaces":["one/v1"],"routes":{"/one/v1/items":{"methods":["GET"]}}}'),
            new Response(200, [], '{"namespaces":["one/v2"],"routes":{"/one/v2/items":{"methods":["GET"]}}}'),
        );
        $second = new DiscoverySequenceClient(
            new Response(200, [], '{"namespaces":["two/v1"],"routes":{"/two/v1/items":{"methods":["POST"]}}}'),
        );
        $siteOne = new SiteClient('https://one.example.test', $first);
        $siteTwo = new SiteClient('https://two.example.test', $second);
        self::assertTrue($siteOne->discovery()->index()->hasRoute('one/v1/items'));
        self::assertTrue($siteTwo->discovery()->index()->hasRoute('two/v1/items'));
        self::assertTrue($siteOne->discovery()->index()->hasRoute('one/v2/items'));
        self::assertCount(2, $first->requests);
        self::assertCount(1, $second->requests);
    }

    public function testCapabilitySnapshotsRemainIdentityScoped(): void
    {
        $admin = new SiteClient('https://example.test', new DiscoverySequenceClient(
            new Response(200, [], '{"id":1,"capabilities":{"edit_posts":true,"publish_posts":true}}'),
        ));
        $subscriber = new SiteClient('https://example.test', new DiscoverySequenceClient(
            new Response(200, [], '{"id":2,"capabilities":{"read":true}}'),
        ));
        $adminCaps = $admin->discovery()->capabilities();
        $subscriberCaps = $subscriber->discovery()->capabilities();
        self::assertSame(1, $adminCaps->userId);
        self::assertTrue($adminCaps->allows('edit_posts'));
        self::assertSame(2, $subscriberCaps->userId);
        self::assertFalse($subscriberCaps->allows('edit_posts'));
        self::assertTrue($subscriberCaps->allows('read'));
    }

    public function testMissingAndForbiddenIdentityReturnExplicitUnknownOrDenied(): void
    {
        $anonymous = new SiteClient('https://example.test', new DiscoverySequenceClient(new Response(401)));
        $blocked = new SiteClient('https://example.test', new DiscoverySequenceClient(new Response(403)));
        self::assertFalse($anonymous->discovery()->capabilities()->allows('edit_posts'));
        self::assertNull($blocked->discovery()->capabilities()->allows('edit_posts'));
    }

    public function testReadProbeClassifiesOnlyObservedGetOutcome(): void
    {
        foreach (
            [
            [200, AccessStatus::Allowed],
            [302, AccessStatus::Unknown],
            [401, AccessStatus::Denied],
            [403, AccessStatus::Denied],
            [404, AccessStatus::NotFound],
            ] as [$status, $expected]
        ) {
            $http = new DiscoverySequenceClient(new Response($status));
            self::assertSame($expected, (new SiteClient('https://example.test', $http))
                ->discovery()->probeRead('wp/v2/users/me'));
            self::assertSame('GET', $http->requests[0]->getMethod());
        }
    }

    public function testInvalidIndexOptionsAndCapabilityShapesAreRejected(): void
    {
        $cases = [
            ['index', '{"namespaces":[],"routes":{"bad":{"methods":["GET"]}}}'],
            ['index', '{"namespaces":[],"routes":{"/bad":{"methods":["GE T"]}}}'],
            ['index', '[]'],
            ['options', '{"methods":["GET"],"schema":[]}'],
            ['options', 'invalid-json'],
            ['options', 'true'],
            ['capabilities', '{"id":"bad","capabilities":{}}'],
            ['capabilities', '{"id":1,"capabilities":{"edit_posts":"yes"}}'],
        ];
        foreach ($cases as [$method, $body]) {
            $discovery = (new SiteClient('https://example.test', new DiscoverySequenceClient(
                new Response(200, [], $body),
            )))->discovery();
            try {
                if ($method === 'index') {
                    $discovery->index();
                } elseif ($method === 'options') {
                    $discovery->options('wp/v2/posts');
                } else {
                    $discovery->capabilities();
                }
                self::fail('Expected invalid WordPress discovery data.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.discovery.invalid', $error->errorCode());
            }
        }
    }

    public function testWordPressEmptyOptionsForAbsentRouteMeansNoMethods(): void
    {
        $discovery = (new SiteClient('https://example.test', new DiscoverySequenceClient(
            new Response(200, [], '[]'),
        )))->discovery();
        $options = $discovery->options('wp/v2/missing');
        self::assertSame([], $options->methods);
        self::assertSame([], $options->schema);
    }

    public function testAbsentAndForbiddenOptionsRemainExplicitHttpFailures(): void
    {
        foreach ([404 => 'wordpresssdk.route.unavailable', 403 => 'wordpresssdk.auth.forbidden'] as $status => $code) {
            $discovery = (new SiteClient('https://example.test', new DiscoverySequenceClient(
                new Response($status, [], $status === 404 ? '{"code":"rest_no_route"}' : '{}'),
            )))->discovery();
            try {
                $discovery->options('wp/v2/missing');
                self::fail('Expected unavailable OPTIONS endpoint.');
            } catch (WordPressSdkException $error) {
                self::assertSame($status, $error->getCode());
                self::assertSame($code, $error->errorCode());
            }
        }
    }

    public function testCapabilityTransportOrServerFailuresArePropagated(): void
    {
        $discovery = (new SiteClient('https://example.test', new DiscoverySequenceClient(
            new Response(500, [], '{}'),
        )))->discovery();
        try {
            $discovery->capabilities();
            self::fail('Expected server failure.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.server.failed', $error->errorCode());
            self::assertSame(500, $error->getCode());
        }
    }

    public function testOptionsWithoutSchemaReturnsEmptySchema(): void
    {
        $options = (new SiteClient('https://example.test', new DiscoverySequenceClient(
            new Response(200, [], '{"methods":["GET"]}'),
        )))->discovery()->options('wp/v2/posts');
        self::assertSame([], $options->schema);
    }

    public function testMalformedDiscoveryResponsesFailWithSafeCode(): void
    {
        foreach (
            [
            '{"namespaces":[],"routes":{"/bad":{"methods":"GET"}}}',
            '{"namespaces":[1],"routes":{}}',
            '{"namespaces":[],"routes":[]}',
            'not-json sdk-canary-secret',
            ] as $body
        ) {
            try {
                (new SiteClient('https://example.test', new DiscoverySequenceClient(new Response(200, [], $body))))
                    ->discovery()->index();
                self::fail('Expected invalid discovery document.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.discovery.invalid', $error->errorCode());
                self::assertStringNotContainsString('sdk-canary-secret', (string) $error);
            }
        }
    }
}
