<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Tests\Unit;

use JOOservices\WordPressSdk\Configuration\SiteConfig;
use JOOservices\WordPressSdk\Dto\SettingsWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;
use JOOservices\WordPressSdk\Tests\Fixtures\QueueClient;
use JOOservices\WordPressSdk\Tests\Fixtures\RecordingClient;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class SettingsWriteTest extends TestCase
{
    public function testAllCoreFieldsAndExtensionFieldsSerializeWithoutLosingFalseZeroOrNull(): void
    {
        $write = new SettingsWrite(
            title: 'Site',
            description: 'Tagline',
            url: 'https://example.test',
            email: 'admin@example.test',
            timezone: 'UTC',
            dateFormat: 'Y-m-d',
            timeFormat: 'H:i',
            startOfWeek: 0,
            language: 'en_US',
            useSmilies: false,
            defaultCategory: 1,
            defaultPostFormat: 'standard',
            postsPerPage: 10,
            showOnFront: 'posts',
            pageOnFront: 0,
            pageForPosts: 0,
            defaultPingStatus: 'open',
            defaultCommentStatus: 'closed',
            siteLogo: 0,
            siteIcon: 0,
            additional: ['fixture_extension' => 'new', 'custom_nullable' => null],
        );
        self::assertSame([
            'title' => 'Site', 'description' => 'Tagline', 'url' => 'https://example.test',
            'email' => 'admin@example.test', 'timezone' => 'UTC', 'date_format' => 'Y-m-d',
            'time_format' => 'H:i', 'start_of_week' => 0, 'language' => 'en_US',
            'use_smilies' => false, 'default_category' => 1, 'default_post_format' => 'standard',
            'posts_per_page' => 10, 'show_on_front' => 'posts', 'page_on_front' => 0,
            'page_for_posts' => 0, 'default_ping_status' => 'open',
            'default_comment_status' => 'closed', 'site_logo' => 0, 'site_icon' => 0,
            'fixture_extension' => 'new', 'custom_nullable' => null,
        ], $write->toBody());
    }

    public function testThreeAliasesUseDistinctMethodsAndReturnTypedSettings(): void
    {
        $http = new QueueClient([
            new Response(200, [], '{"title":"POST"}'),
            new Response(200, [], '{"title":"PUT"}'),
            new Response(200, [], '{"title":"PATCH"}'),
        ]);
        $settings = (new SiteClient(new SiteConfig('https://example.test'), $http))->settings();
        self::assertSame('POST', $settings->update(new SettingsWrite(title: 'POST'))->title);
        self::assertSame('PUT', $settings->replace(new SettingsWrite(title: 'PUT'))->title);
        self::assertSame('PATCH', $settings->patch(new SettingsWrite(title: 'PATCH'))->title);
        self::assertSame(['POST', 'PUT', 'PATCH'], array_map(
            static fn($request): string => $request->getMethod(),
            $http->requests,
        ));
        self::assertSame(['/wp-json/wp/v2/settings', '/wp-json/wp/v2/settings', '/wp-json/wp/v2/settings'], array_map(
            static fn($request): string => $request->getUri()->getPath(),
            $http->requests,
        ));
    }

    public function testInvalidOrDuplicateFieldsFailBeforeHttpAndExplicitCoreNullIsAllowed(): void
    {
        $http = new RecordingClient(new Response(200, [], '{"title":"Site"}'));
        $settings = (new SiteClient(new SiteConfig('https://example.test'), $http))->settings();
        foreach (
            [
            new SettingsWrite(),
            new SettingsWrite(title: 'Site', additional: ['title' => 'Other']),
            new SettingsWrite(additional: ['title' => 'Wrong type escape']),
            new SettingsWrite(additional: ['' => 'bad']),
            new SettingsWrite(additional: [0 => 'bad']),
            ] as $write
        ) {
            $this->assertError(static fn() => $settings->update($write), 'wordpresssdk.request.invalid');
        }
        self::assertNull($http->request);
        self::assertSame(['title' => null], (new SettingsWrite(additional: ['title' => null]))->toBody());
    }

    public function testWordPressValidationAndPermissionsUseSharedErrors(): void
    {
        foreach (
            [
            [400, 'wordpresssdk.validation.failed'],
            [401, 'wordpresssdk.auth.unauthorized'],
            [403, 'wordpresssdk.auth.forbidden'],
            [500, 'wordpresssdk.server.failed'],
            ] as [$status, $code]
        ) {
            $http = new RecordingClient(new Response(
                $status,
                [],
                '{"code":"rest_invalid_param","message":"private-canary"}',
            ));
            $settings = (new SiteClient(new SiteConfig('https://example.test'), $http))->settings();
            try {
                $settings->patch(new SettingsWrite(postsPerPage: -1));
                self::fail('Expected WordPress error.');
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
