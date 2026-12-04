<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\Dto\Core\Dto;
use JOOservices\Exceptions\Base\AbstractContextAwareException;
use JOOservices\Exceptions\Support\DefaultContextRedactor;
use JOOservices\WordPressSdk\Dto\RestResponse;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use PHPUnit\Framework\TestCase;

final class SharedPackageContractsTest extends TestCase
{
    public function testResponseAndExceptionConformToSharedPackageContracts(): void
    {
        $response = new RestResponse(200, ['id' => 7], ['X-WP-Total' => ['1']]);
        self::assertInstanceOf(Dto::class, $response);
        self::assertSame(1, $response->total());

        $error = (new WordPressSdkException(
            'WordPress request failed.',
            sdkCode: 'wordpresssdk.transport.failed',
        ))->withContext(['route' => 'wp/v2/posts', 'password' => 'sdk-canary-secret']);
        self::assertInstanceOf(AbstractContextAwareException::class, $error);
        self::assertSame('wordpresssdk.transport.failed', $error->errorCode());
        self::assertSame(DefaultContextRedactor::REDACTED_VALUE, $error->getContext()['password']);
        self::assertSame('wp/v2/posts', $error->getContext()['route']);
        self::assertStringNotContainsString(
            'sdk-canary-secret',
            json_encode($error->toLogArray(), JSON_THROW_ON_ERROR),
        );
    }
}
