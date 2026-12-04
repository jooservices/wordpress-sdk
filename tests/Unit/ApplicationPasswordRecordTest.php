<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Dto\ApplicationPasswordCollection;
use JOOservices\WordPressSdk\Dto\ApplicationPasswordRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use PHPUnit\Framework\TestCase;

final class ApplicationPasswordRecordTest extends TestCase
{
    private const UUID = '00000000-0000-4000-8000-000000000001';

    public function testMetadataAndExtensionFieldsAreTypedWithoutSecret(): void
    {
        $record = ApplicationPasswordRecord::fromWordPress([
            'uuid' => self::UUID,
            'name' => 'Consumer',
            'app_id' => '',
            'created' => '2026-12-05T00:00:00',
            'last_used' => null,
            'last_ip' => '127.0.0.1',
            'registered_field' => 'value',
        ]);
        self::assertSame(self::UUID, $record->uuid);
        self::assertSame('Consumer', $record->name);
        self::assertSame('', $record->appId);
        self::assertSame('2026-12-05T00:00:00', $record->created);
        self::assertNull($record->lastUsed);
        self::assertSame('127.0.0.1', $record->lastIp);
        self::assertSame(['registered_field' => 'value'], $record->additional);
        self::assertStringNotContainsString('"password"', json_encode($record, JSON_THROW_ON_ERROR));
        $sparse = ApplicationPasswordRecord::fromWordPress(['uuid' => self::UUID, 'name' => 'Consumer']);
        self::assertNull($sparse->appId);
        self::assertNull($sparse->created);
        self::assertNull($sparse->lastUsed);
        self::assertNull($sparse->lastIp);
    }

    public function testMalformedMetadataAndUnexpectedSecretsAreRejected(): void
    {
        $canary = bin2hex(random_bytes(16));
        foreach (
            [
            [], ['uuid' => 'bad', 'name' => 'Consumer'],
            ['uuid' => self::UUID, 'name' => ''],
            ['uuid' => self::UUID, 'name' => false],
            [0 => 'invalid', 'uuid' => self::UUID, 'name' => 'Consumer'],
            ['uuid' => self::UUID, 'name' => 'Consumer', 'created' => false],
            ['uuid' => self::UUID, 'name' => 'Consumer', 'password' => $canary],
            ['uuid' => self::UUID, 'name' => 'Consumer', 'user_pass' => $canary],
            ['uuid' => self::UUID, 'name' => 'Consumer', 'application_password' => $canary],
            ] as $data
        ) {
            try {
                ApplicationPasswordRecord::fromWordPress($data);
                self::fail('Expected invalid Application Password metadata.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
                self::assertStringNotContainsString($canary, $error->getMessage());
            }
        }
    }

    public function testCollectionRequiresListOfMetadataRecords(): void
    {
        self::assertSame([], ApplicationPasswordCollection::fromWordPress([])->items);
        $items = ApplicationPasswordCollection::fromWordPress([
            ['uuid' => self::UUID, 'name' => 'One'],
        ])->items;
        self::assertCount(1, $items);
        self::assertSame(self::UUID, $items[0]->uuid);
        foreach ([['uuid' => self::UUID], ['bad'], [[]]] as $data) {
            try {
                ApplicationPasswordCollection::fromWordPress($data);
                self::fail('Expected invalid Application Password collection.');
            } catch (WordPressSdkException $error) {
                self::assertSame('wordpresssdk.response.invalid', $error->errorCode());
            }
        }
    }
}
