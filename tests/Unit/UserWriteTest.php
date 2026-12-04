<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\UserDeletion;
use JOOservices\WordPressSdk\Dto\UserWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use PHPUnit\Framework\TestCase;

final class UserWriteTest extends TestCase
{
    public function testAllCoreWriteFieldsAndExtensionAreMapped(): void
    {
        $passwordCanary = bin2hex(random_bytes(16));
        $write = new UserWrite(
            username: 'writer',
            email: 'writer@example.test',
            password: $passwordCanary,
            name: 'Writer',
            firstName: 'First',
            lastName: 'Last',
            url: 'https://writer.test',
            description: 'Bio',
            locale: 'en_US',
            nickname: 'Nick',
            slug: 'writer',
            roles: ['author'],
            meta: ['note' => 'value'],
            additional: ['registered_field' => 'extension'],
        );
        self::assertSame([
            'username' => 'writer', 'email' => 'writer@example.test', 'password' => $passwordCanary,
            'name' => 'Writer', 'first_name' => 'First', 'last_name' => 'Last',
            'url' => 'https://writer.test', 'description' => 'Bio', 'locale' => 'en_US',
            'nickname' => 'Nick', 'slug' => 'writer', 'roles' => ['author'],
            'meta' => ['note' => 'value'], 'registered_field' => 'extension',
        ], $write->toBody());
        self::assertStringNotContainsString($passwordCanary, var_export($write->__debugInfo(), true));
        try {
            serialize($write);
            self::fail('Expected serialization to fail.');
        } catch (WordPressSdkException $error) {
            self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
            self::assertStringNotContainsString($passwordCanary, $error->getMessage());
        }
        self::assertSame([], (new UserWrite())->toBody());
    }

    public function testReservedAdditionalFieldsCannotOverrideCoreOrPassword(): void
    {
        $passwordCanary = bin2hex(random_bytes(16));
        foreach (['password', 'email', 'id'] as $field) {
            try {
                (new UserWrite(additional: [$field => $passwordCanary]))->toBody();
                self::fail('Expected reserved field rejection.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.request.invalid', $error->errorCode());
                self::assertStringNotContainsString($passwordCanary, $error->getMessage());
            }
        }
    }

    public function testDeletionRequiresPermanentWrapperWithTypedPreviousUser(): void
    {
        self::assertSame(9, UserDeletion::fromWordPress(['deleted' => true, 'previous' => ['id' => 9]])->record->id);
        foreach (
            [[], ['deleted' => false, 'previous' => ['id' => 9]],
            ['deleted' => true, 'previous' => 'bad'], ['deleted' => true, 'previous' => []]] as $data
        ) {
            try {
                UserDeletion::fromWordPress($data);
                self::fail('Expected invalid deletion.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
            }
        }
    }
}
