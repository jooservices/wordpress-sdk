<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Discovery\SiteDiscovery;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Http\RequestExecutor;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class SiteDiscoveryTest extends TestCase
{
    public function testDiscoveryReadsFreshRoutesAndPermissionsWithoutCrossSiteReuse(): void
    {
        $firstHttp = new QueueClient([
            new Response(200, [], '{"namespaces":["one/v1"],"routes":{"/one/v1/items":{"methods":["GET"]}}}'),
            new Response(200, [], '{"namespaces":["one/v1"],"routes":{"/one/v1/items":{"methods":["GET","POST"]}}}'),
            new Response(200, ['Allow' => 'GET'], '{"endpoints":[{"methods":["GET","POST"]}]}'),
            new Response(200, ['Allow' => 'GET, POST'], '{"endpoints":[{"methods":["GET","POST"]}]}'),
        ]);
        $secondHttp = new QueueClient([
            new Response(200, [], '{"namespaces":["two/v1"],"routes":{"/two/v1/items":{"methods":["GET"]}}}'),
        ]);
        $first = (new SiteClient(new SiteConfig('https://first.test'), $firstHttp))->discovery();
        $second = (new SiteClient(new SiteConfig('https://second.test'), $secondHttp))->discovery();

        self::assertFalse($first->index()->hasRoute('two/v1/items'));
        self::assertSame(['GET', 'POST'], $first->index()->methods('one/v1/items'));
        self::assertTrue($second->index()->hasRoute('two/v1/items'));
        self::assertFalse($first->inspect('one/v1/items')->allows('POST'));
        self::assertTrue($first->inspect('one/v1/items')->allows('POST'));
        self::assertCount(4, $firstHttp->requests);
        self::assertCount(1, $secondHttp->requests);
        self::assertSame('first.test', $firstHttp->requests[0]->getUri()->getHost());
        self::assertSame('second.test', $secondHttp->requests[0]->getUri()->getHost());
    }

    public function testIndexListsNamespacesRoutesAndMethods(): void
    {
        $http = new RecordingClient(new Response(200, [], json_encode([
            'namespaces' => ['wp/v2', 'wp-abilities/v1'],
            'routes' => [
                '/wp/v2/posts' => ['methods' => ['GET', 'POST']],
                '/wp-abilities/v1/abilities' => ['methods' => ['GET']],
            ],
        ], JSON_THROW_ON_ERROR)));
        $client = new SiteClient(new SiteConfig('https://example.test'), $http);
        $index = $client->discovery()->index();

        self::assertTrue($index->hasNamespace('wp-abilities/v1'));
        self::assertFalse($index->hasNamespace('missing/v1'));
        self::assertTrue($index->hasRoute('wp/v2/posts'));
        self::assertFalse($index->hasRoute('wp/v2/pages'));
        self::assertSame(['GET', 'POST'], $index->methods('wp/v2/posts'));
        self::assertSame([], $index->methods('wp/v2/pages'));
        self::assertSame('https://example.test/wp-json/', (string) $http->request?->getUri());
    }

    public function testIndexRejectsMalformedFields(): void
    {
        foreach (
            [
                true,
                [],
                ['namespaces' => 'wp/v2', 'routes' => []],
                ['namespaces' => [7], 'routes' => []],
                ['namespaces' => [], 'routes' => ['/bad' => 'wrong']],
                ['namespaces' => [], 'routes' => ['/bad' => ['methods' => 'GET']]],
                ['namespaces' => [], 'routes' => ['/bad' => ['methods' => [5]]]],
            ] as $payload
        ) {
            $discovery = $this->withResponse(new Response(200, [], json_encode($payload, JSON_THROW_ON_ERROR)));
            try {
                $discovery->index();
                self::fail('Expected malformed REST index.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.discovery.invalid', $error->errorCode());
            }
        }
    }

    public function testOptionsSeparatesRegisteredFromAllowedMethods(): void
    {
        $body = json_encode([
            'endpoints' => [
                ['methods' => ['GET']],
                ['methods' => ['POST']],
            ],
            'schema' => ['type' => 'object'],
        ], JSON_THROW_ON_ERROR);
        $discovery = $this->withResponse(new Response(200, ['Allow' => 'GET'], $body));
        $capability = $discovery->inspect('wp/v2/posts');

        self::assertSame('available', $capability->status);
        self::assertSame(['GET', 'POST'], $capability->registeredMethods);
        self::assertSame(['GET'], $capability->allowedMethods);
        self::assertSame(['POST'], $capability->deniedMethods());
        self::assertTrue($capability->allows('get'));
        self::assertFalse($capability->allows('post'));
        self::assertSame(['type' => 'object'], $capability->schema);
    }

    public function testInspectAcceptsConcreteRouteKeyFromIndex(): void
    {
        $discovery = $this->withResponse(new Response(200, ['Allow' => 'GET'], '{"endpoints":[{"methods":["GET"]}]}'));
        $capability = $discovery->inspect('/wp/v2/posts');

        self::assertSame('/wp/v2/posts', $capability->route);
        self::assertTrue($capability->allows('GET'));
    }

    public function testAbsentAndForbiddenRoutesHaveDistinctStatuses(): void
    {
        $emptyOptions = $this->withResponse(new Response(200, [], '[]'));
        self::assertSame('unavailable', $emptyOptions->inspect('wp/v2/missing')->status);

        foreach ([404 => 'unavailable', 403 => 'forbidden', 401 => 'unauthorized'] as $code => $status) {
            $wpCode = $code === 404 ? 'rest_no_route' : 'rest_error';
            $discovery = $this->withResponse(new Response($code, [], '{"code":"' . $wpCode . '"}'));
            $capability = $discovery->inspect('wp/v2/private');
            self::assertSame($status, $capability->status);
            self::assertSame([], $capability->allowedMethods);
            self::assertNull($capability->schema);
        }
    }

    public function testUnexpectedServerErrorIsNotSilentlyClassifiedAsAbsence(): void
    {
        $discovery = $this->withResponse(new Response(500, [], '{"code":"server_error"}'));
        $this->expectException(WordPressSdkException::class);
        $discovery->inspect('wp/v2/posts');
    }

    public function testOptionsRejectsMalformedEndpointOrSchema(): void
    {
        foreach (
            [
                true,
                ['unexpected' => true],
                ['endpoints' => 'wrong'],
                ['endpoints' => ['wrong']],
                ['endpoints' => [['methods' => ['GET', '']]]],
                ['endpoints' => [['methods' => ['GET']]], 'schema' => 'wrong'],
            ] as $payload
        ) {
            $discovery = $this->withResponse(new Response(200, [], json_encode($payload, JSON_THROW_ON_ERROR)));
            try {
                $discovery->inspect('wp/v2/posts');
                self::fail('Expected malformed REST OPTIONS response.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.discovery.invalid', $error->errorCode());
            }
        }
    }

    private function withResponse(Response $response): SiteDiscovery
    {
        return new SiteDiscovery(new RequestExecutor(
            'https://example.test/wp-json/',
            new RecordingClient($response),
        ));
    }
}
