<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** @return array<string, string> */
function settingsCoreFields(): array
{
    return [
        'title' => 'title', 'description' => 'description', 'url' => 'url', 'email' => 'email',
        'timezone' => 'timezone', 'date_format' => 'dateFormat', 'time_format' => 'timeFormat',
        'start_of_week' => 'startOfWeek', 'language' => 'language', 'use_smilies' => 'useSmilies',
        'default_category' => 'defaultCategory', 'default_post_format' => 'defaultPostFormat',
        'posts_per_page' => 'postsPerPage', 'show_on_front' => 'showOnFront',
        'page_on_front' => 'pageOnFront', 'page_for_posts' => 'pageForPosts',
        'default_ping_status' => 'defaultPingStatus', 'default_comment_status' => 'defaultCommentStatus',
        'site_logo' => 'siteLogo', 'site_icon' => 'siteIcon',
    ];
}

/** Compare installed-SDK settings with live OPTIONS and an independent REST read. */
function verifySettingsRead(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $adminPassword,
    bool $extensionActive = false,
): void {
    $options = json_decode($admin->request('OPTIONS', 'wp/v2/settings')->body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($options) && is_array($options['endpoints'] ?? null), 'settings OPTIONS missing');
    $getArgs = null;
    foreach ($options['endpoints'] as $endpoint) {
        if (is_array($endpoint) && in_array('GET', $endpoint['methods'] ?? [], true)) {
            $getArgs = array_keys($endpoint['args'] ?? []);
            break;
        }
    }
    requireConsumer($getArgs === [], 'settings GET arguments drift');

    $fields = settingsCoreFields();
    $schema = array_keys($options['schema']['properties'] ?? []);
    $expectedSchema = array_keys($fields);
    if ($extensionActive) {
        $expectedSchema[] = 'joowp_sdk_fixture_setting';
    }
    sort($schema);
    sort($expectedSchema);
    requireConsumer($schema === $expectedSchema, 'settings schema fields drift');

    $record = $admin->settings()->get();
    $raw = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'settings');
    foreach ($fields as $rawName => $property) {
        requireConsumer(array_key_exists($rawName, $raw), 'settings core field absent: ' . $rawName);
        requireConsumer($record->{$property} === $raw[$rawName], 'settings field mismatch: ' . $rawName);
    }
    if ($extensionActive) {
        requireConsumer(
            ($record->additional['joowp_sdk_fixture_setting'] ?? null) === 'fixture-value'
            && ($raw['joowp_sdk_fixture_setting'] ?? null) === 'fixture-value',
            'settings extension field missing',
        );
    } else {
        requireConsumer($record->additional === [], 'unexpected stock settings extension');
    }

    foreach ([[$subscriber, 'wordpresssdk.auth.forbidden'], [$anonymous, 'wordpresssdk.auth.unauthorized']] as [$client, $code]) {
        try {
            $client->settings()->get();
            throw new RuntimeException('consumer: lower-role settings read succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === $code, 'settings permission category mismatch');
        }
    }
}
