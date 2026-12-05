<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\SiteSettings;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class SettingsClientTest extends TestCase
{
    public function testGetTypesAllTwentyStockFieldsAndPreservesExtensions(): void
    {
        $data = [
            'title' => 'Site', 'description' => 'Tagline', 'url' => 'https://example.test',
            'email' => 'admin@example.test', 'timezone' => 'UTC', 'date_format' => 'Y-m-d',
            'time_format' => 'H:i', 'start_of_week' => 1, 'language' => 'en_US',
            'use_smilies' => true, 'default_category' => 3, 'default_post_format' => 'standard',
            'posts_per_page' => 10, 'show_on_front' => 'posts', 'page_on_front' => 0,
            'page_for_posts' => 0, 'default_ping_status' => 'open',
            'default_comment_status' => 'closed', 'site_logo' => 0, 'site_icon' => 0,
            'plugin_setting' => ['enabled' => true],
        ];
        $http = new QueueClient([new Response(200, [], json_encode($data, JSON_THROW_ON_ERROR))]);
        $record = (new SiteClient(new SiteConfig('https://example.test'), $http))->settings()->get();
        self::assertInstanceOf(SiteSettings::class, $record);
        self::assertSame('Site', $record->title);
        self::assertSame('Tagline', $record->description);
        self::assertSame('https://example.test', $record->url);
        self::assertSame('admin@example.test', $record->email);
        self::assertSame('UTC', $record->timezone);
        self::assertSame('Y-m-d', $record->dateFormat);
        self::assertSame('H:i', $record->timeFormat);
        self::assertSame(1, $record->startOfWeek);
        self::assertSame('en_US', $record->language);
        self::assertTrue($record->useSmilies);
        self::assertSame(3, $record->defaultCategory);
        self::assertSame('standard', $record->defaultPostFormat);
        self::assertSame(10, $record->postsPerPage);
        self::assertSame('posts', $record->showOnFront);
        self::assertSame(0, $record->pageOnFront);
        self::assertSame(0, $record->pageForPosts);
        self::assertSame('open', $record->defaultPingStatus);
        self::assertSame('closed', $record->defaultCommentStatus);
        self::assertSame(0, $record->siteLogo);
        self::assertSame(0, $record->siteIcon);
        self::assertSame(['enabled' => true], $record->additional['plugin_setting']);
        self::assertSame('GET', $http->requests[0]->getMethod());
        self::assertSame('/wp-json/wp/v2/settings', $http->requests[0]->getUri()->getPath());
        self::assertSame('', $http->requests[0]->getUri()->getQuery());
    }

    public function testAbsentFieldsAreNullAndInvalidFieldTypesAreRejected(): void
    {
        $sparse = SiteSettings::fromWordPress(['title' => 'Sparse']);
        self::assertNull($sparse->url);
        self::assertNull($sparse->postsPerPage);
        self::assertNull($sparse->useSmilies);
        self::assertSame([], $sparse->additional);
        $nulls = SiteSettings::fromWordPress(['title' => null, 'site_logo' => null, 'use_smilies' => null]);
        self::assertNull($nulls->title);
        self::assertNull($nulls->siteLogo);
        self::assertNull($nulls->useSmilies);
        foreach (
            [
            ['title' => false],
            ['posts_per_page' => '10'],
            ['use_smilies' => 1],
            ] as $bad
        ) {
            $this->assertError(static fn() => SiteSettings::fromWordPress($bad), 'wordpresssdk.response.invalid');
        }
    }

    public function testInvalidResponseAndPermissionFailuresDoNotExposeBody(): void
    {
        foreach (['null', '[]', '{}', '[{"title":"bad"}]'] as $body) {
            $http = new RecordingClient(new Response(200, [], $body));
            $this->assertError(
                static fn() => (new SiteClient(new SiteConfig('https://example.test'), $http))->settings()->get(),
                'wordpresssdk.response.invalid',
            );
        }
        foreach ([401 => 'wordpresssdk.auth.unauthorized', 403 => 'wordpresssdk.auth.forbidden'] as $status => $code) {
            $http = new RecordingClient(new Response(
                $status,
                [],
                '{"code":"rest_forbidden","message":"private-canary"}',
            ));
            try {
                (new SiteClient(new SiteConfig('https://example.test'), $http))->settings()->get();
                self::fail('Expected permission failure.');
            } catch (WordPressSdkException $error) {
                self::assertSame($code, $error->errorCode());
                self::assertStringNotContainsString('private-canary', $error->getMessage());
            }
        }
    }

    /** @param callable(): mixed $action */
    private function assertError(callable $action, string $code): void
    {
        try {
            $action();
            self::fail('Expected SDK error.');
        } catch (WordPressSdkException $error) {
            self::assertSame($code, $error->errorCode());
        }
    }
}
