<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\UserRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use PHPUnit\Framework\TestCase;

final class UserRecordTest extends TestCase
{
    public function testAllCoreFieldsAndRegisteredExtensionAreRepresented(): void
    {
        $user = UserRecord::fromWordPress([
            'id' => 5,
            'name' => 'Writer',
            'slug' => 'writer',
            'link' => 'https://example.test/author/writer',
            'description' => 'Biography',
            'url' => 'https://writer.test',
            'email' => 'writer@example.test',
            'username' => 'writer',
            'first_name' => 'First',
            'last_name' => 'Last',
            'nickname' => 'Nick',
            'locale' => 'en_US',
            'registered_date' => '2026-12-05T00:00:00',
            'roles' => ['author'],
            'avatar_urls' => ['24' => 'https://example.test/avatar'],
            'capabilities' => ['edit_posts' => true],
            'extra_capabilities' => ['author' => true],
            'meta' => ['plugin_note' => 'shown'],
            'registered_field' => ['value' => 1],
        ]);

        self::assertSame(5, $user->id);
        self::assertSame('Writer', $user->name);
        self::assertSame('writer', $user->slug);
        self::assertSame('https://example.test/author/writer', $user->link);
        self::assertSame('Biography', $user->description);
        self::assertSame('https://writer.test', $user->url);
        self::assertSame('writer@example.test', $user->email);
        self::assertSame('writer', $user->username);
        self::assertSame('First', $user->firstName);
        self::assertSame('Last', $user->lastName);
        self::assertSame('Nick', $user->nickname);
        self::assertSame('en_US', $user->locale);
        self::assertSame('2026-12-05T00:00:00', $user->registeredDate);
        self::assertSame(['author'], $user->roles);
        self::assertSame(['24' => 'https://example.test/avatar'], $user->avatarUrls);
        self::assertSame(['edit_posts' => true], $user->capabilities);
        self::assertSame(['author' => true], $user->extraCapabilities);
        self::assertSame(['plugin_note' => 'shown'], $user->meta);
        self::assertSame(['registered_field' => ['value' => 1]], $user->additional);
    }

    public function testSparseProjectionLeavesOmittedFieldsNull(): void
    {
        $user = UserRecord::fromWordPress(['id' => 7]);
        self::assertSame(7, $user->id);
        self::assertNull($user->name);
        self::assertNull($user->email);
        self::assertNull($user->roles);
        self::assertNull($user->meta);
        self::assertSame([], $user->additional);
    }

    public function testMalformedFieldsAndUnexpectedSecretsFailWithoutEchoingValues(): void
    {
        $cases = [
            [], ['id' => '7'], ['id' => 0], ['id' => 7, 'name' => false],
            ['id' => 7, 'roles' => 'author'], ['id' => 7, 'roles' => ['author' => true]],
            ['id' => 7, 'roles' => [false]], ['id' => 7, 'avatar_urls' => 'bad'],
            ['id' => 7, 'capabilities' => ['bad']],
            ['id' => 7, 'password' => 'secret-canary'],
            ['id' => 7, 'user_pass' => 'secret-canary'],
            ['id' => 7, 'application_password' => 'secret-canary'],
            ['id' => 7, 'application_passwords' => 'secret-canary'],
        ];
        foreach ($cases as $data) {
            try {
                UserRecord::fromWordPress($data);
                self::fail('Expected invalid user response.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
                self::assertStringNotContainsString('secret-canary', $error->getMessage());
            }
        }
    }
}
