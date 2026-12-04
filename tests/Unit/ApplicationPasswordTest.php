<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use InvalidArgumentException;
use JOOservices\WordPressSdk\Security\ApplicationPassword;
use LogicException;
use PHPUnit\Framework\TestCase;

final class ApplicationPasswordTest extends TestCase
{
    public function testHeaderIsBasicAndSecretIsNotExposedBySerializationOrDebugging(): void
    {
        $credentials = new ApplicationPassword('editor', 'sdk-canary-secret');
        self::assertSame('Basic ' . base64_encode('editor:sdk-canary-secret'), $credentials->authorizationHeader());
        self::assertSame('{}', json_encode($credentials));
        ob_start();
        var_dump($credentials);
        $debug = (string) ob_get_clean();
        self::assertStringNotContainsString('sdk-canary-secret', $debug);
        $this->expectException(LogicException::class);
        serialize($credentials);
    }

    public function testInvalidCredentialsAreRejectedWithoutEchoingThem(): void
    {
        $invalid = [
            ['', 'sdk-canary-secret'],
            ['user', ''],
            ['user:name', 'sdk-canary-secret'],
            ['user', "sdk-canary-secret\r\nheader"],
        ];
        foreach ($invalid as [$user, $password]) {
            try {
                new ApplicationPassword($user, $password);
                self::fail('Expected invalid credentials.');
            } catch (InvalidArgumentException $error) {
                self::assertStringNotContainsString('sdk-canary-secret', $error->getMessage());
            }
        }
    }
}
