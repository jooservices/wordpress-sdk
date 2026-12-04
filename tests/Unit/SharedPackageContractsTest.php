<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\Client\Client\ClientBuilder;
use JOOservices\Exceptions\Base\AbstractContextAwareException;
use JOOservices\Exceptions\Support\DefaultContextRedactor;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\Tests\Fixtures\ContractFixtureDto;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class SharedPackageContractsTest extends TestCase
{
    public function testReleasedClientAcceptsPsr18TransportWithoutAWordPressRuntime(): void
    {
        $fake = new class implements ClientInterface {
            public ?RequestInterface $received = null;

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->received = $request;

                return new Response(200, [], '{}');
            }
        };

        $client = (new ClientBuilder())->withPsr18($fake)->build();
        $response = $client->sendRequest(new Request('GET', 'https://example.test/wp-json/'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('https://example.test/wp-json/', (string) $fake->received?->getUri());
    }

    public function testReleasedDtoSupportsHydrationAndImmutableCopy(): void
    {
        $original = ContractFixtureDto::fromArray(['id' => 7, 'title' => 'First']);
        $changed = $original->with(title: 'Second');

        self::assertSame(['id' => 7, 'title' => 'First'], $original->toArray());
        self::assertSame(['id' => 7, 'title' => 'Second'], $changed->toArray());
        self::assertNotSame($original, $changed);
    }

    public function testSdkExceptionPreservesStructuredCodeAndRedactsSecrets(): void
    {
        $original = new WordPressSdkException('Request failed.', sdkCode: 'wordpresssdk.transport.failed');
        $error = $original->withContext([
            'route' => 'wp/v2/posts',
            'password' => 'sdk-canary-secret',
            'nested' => ['authorization' => 'sdk-canary-secret'],
        ]);

        self::assertInstanceOf(AbstractContextAwareException::class, $error);
        self::assertSame('wordpresssdk.transport.failed', $error->errorCode());
        self::assertSame([], $original->getContext());
        self::assertSame('wp/v2/posts', $error->getContext()['route']);
        self::assertSame(DefaultContextRedactor::REDACTED_VALUE, $error->getContext()['password']);
        $context = $error->getContext();
        self::assertIsArray($context['nested']);
        self::assertSame(DefaultContextRedactor::REDACTED_VALUE, $context['nested']['authorization']);
        $logPayload = json_encode($error->toLogArray(), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('sdk-canary-secret', $logPayload);
    }
}
