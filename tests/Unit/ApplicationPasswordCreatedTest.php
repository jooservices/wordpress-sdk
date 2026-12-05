<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\ApplicationPasswordCreated;
use JOOservices\WordPressSdk\Dto\HttpResult;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use PHPUnit\Framework\TestCase;

final class ApplicationPasswordCreatedTest extends TestCase
{
    private const UUID = '00000000-0000-4000-8000-000000000001';

    public function testOneTimeSecretIsExplicitAndExcludedFromNormalSerialization(): void
    {
        $secret = bin2hex(random_bytes(24));
        $created = ApplicationPasswordCreated::fromWordPress([
            'uuid' => self::UUID,
            'name' => 'Consumer',
            'app_id' => '00000000-0000-4000-8000-000000000002',
            'password' => $secret,
        ]);
        self::assertSame($secret, $created->revealPassword());
        self::assertSame(self::UUID, $created->metadata->uuid);
        self::assertSame('Consumer', $created->metadata->name);
        self::assertArrayNotHasKey('password', $created->metadata->additional);
        self::assertStringNotContainsString($secret, json_encode($created, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString($secret, $created->toJson());
        self::assertStringNotContainsString($secret, var_export($created, true));
        $other = ApplicationPasswordCreated::fromWordPress([
            'uuid' => self::UUID,
            'name' => 'Consumer',
            'password' => bin2hex(random_bytes(24)),
        ]);
        self::assertStringNotContainsString($secret, var_export($created->diff($other), true));
        ob_start();
        var_dump($created);
        $dump = (string) ob_get_clean();
        self::assertStringContainsString('[REDACTED]', $dump);
        self::assertStringNotContainsString($secret, $dump);

        try {
            serialize($created);
            self::fail('One-time result was serialized.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
            self::assertStringNotContainsString($secret, $error->getMessage());
        }
        try {
            $created->with();
            self::fail('One-time result was copied.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
        }
    }

    public function testNativeCloneIsRejected(): void
    {
        $created = ApplicationPasswordCreated::fromWordPress([
            'uuid' => self::UUID,
            'name' => 'Consumer',
            'password' => bin2hex(random_bytes(24)),
        ]);
        $this->expectException(WordPressSdkException::class);
        $copy = clone $created;
        self::assertNotSame($created, $copy);
    }

    public function testMissingPasswordIsRepresentedExplicitly(): void
    {
        $created = ApplicationPasswordCreated::fromWordPress(['uuid' => self::UUID, 'name' => 'Consumer']);
        self::assertNull($created->revealPassword());
        self::assertSame(self::UUID, $created->metadata->uuid);
    }

    public function testMalformedResponseNeverExposesCanaryInException(): void
    {
        $secret = bin2hex(random_bytes(24));
        foreach (
            [
                new HttpResult(201, '{"uuid":"' . self::UUID . '","name":"Consumer","password":""}', [], ''),
                new HttpResult(201, '{"uuid":"' . self::UUID . '","name":"Consumer","password":5}', [], ''),
                new HttpResult(
                    201,
                    '{"uuid":"' . self::UUID . '","name":"Consumer","password":"' . $secret . '"',
                    [],
                    ''
                ),
                new HttpResult(201, 'true', [], ''),
            ] as $response
        ) {
            try {
                ApplicationPasswordCreated::fromHttpResult($response);
                self::fail('Malformed creation response accepted.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
                self::assertStringNotContainsString($secret, $error->getMessage());
                self::assertStringNotContainsString($secret, var_export($error->getTrace(), true));
            }
        }
        try {
            ApplicationPasswordCreated::fromWordPress([
                'uuid' => self::UUID,
                'name' => '',
                'password' => $secret,
            ]);
            self::fail('Malformed metadata accepted.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
            self::assertStringNotContainsString($secret, var_export($error->getTrace(), true));
        }
    }
}
