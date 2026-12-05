<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\SettingsWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Exercise all settings write aliases as an installed Composer package consumer. */
function verifySettingsWrite(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $adminPassword,
): void {
    $options = json_decode($admin->request('OPTIONS', 'wp/v2/settings')->body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($options) && is_array($options['endpoints'] ?? null), 'settings write OPTIONS missing');
    $expected = array_keys(settingsCoreFields());
    $expected[] = 'joowp_sdk_fixture_setting';
    sort($expected);
    foreach (['POST', 'PUT', 'PATCH'] as $method) {
        $advertised = null;
        foreach ($options['endpoints'] as $endpoint) {
            if (is_array($endpoint) && in_array($method, $endpoint['methods'] ?? [], true)) {
                $advertised = array_keys($endpoint['args'] ?? []);
                break;
            }
        }
        requireConsumer(is_array($advertised), 'settings write method absent: ' . $method);
        sort($advertised);
        requireConsumer($advertised === $expected, 'settings write arguments drift: ' . $method);
    }

    $original = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'settings');
    $named = [];
    $nullFields = [];
    foreach (settingsCoreFields() as $rawName => $property) {
        requireConsumer(array_key_exists($rawName, $original), 'original setting missing: ' . $rawName);
        if ($original[$rawName] === null) {
            $nullFields[] = $rawName;
        } else {
            $named[$property] = $original[$rawName];
        }
    }
    $named['additional'] = ['joowp_sdk_fixture_setting' => $original['joowp_sdk_fixture_setting']];
    $restore = new SettingsWrite(...$named);

    try {
        $postNamed = $named;
        $postNamed['title'] = 'JOOWP-153 POST title';
        $postNamed['postsPerPage'] = $original['posts_per_page'] + 1;
        $posted = $admin->settings()->update(new SettingsWrite(...$postNamed));
        $afterPost = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'settings');
        requireConsumer(($afterPost['title'] ?? null) === 'JOOWP-153 POST title', 'settings POST title missing');
        requireConsumer(($afterPost['posts_per_page'] ?? null) === $postNamed['postsPerPage'], 'settings POST count missing');
        foreach (settingsCoreFields() as $rawName => $property) {
            requireConsumer($posted->{$property} === $afterPost[$rawName], 'settings POST field mismatch: ' . $rawName);
        }

        $replaced = $admin->settings()->replace(new SettingsWrite(
            title: 'JOOWP-153 PUT title',
            additional: ['joowp_sdk_fixture_setting' => 'put-value'],
        ));
        $afterPut = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'settings');
        requireConsumer(($afterPut['title'] ?? null) === 'JOOWP-153 PUT title', 'settings PUT title missing');
        requireConsumer(($afterPut['joowp_sdk_fixture_setting'] ?? null) === 'put-value', 'settings PUT extension missing');
        requireConsumer($replaced->title === $afterPut['title'], 'settings PUT DTO mismatch');
        requireConsumer($replaced->additional['joowp_sdk_fixture_setting'] === 'put-value', 'settings PUT DTO extension missing');
        requireConsumer($afterPut['posts_per_page'] === $postNamed['postsPerPage'], 'settings PUT erased unrelated field');

        $patched = $admin->settings()->patch(new SettingsWrite(
            description: 'JOOWP-153 PATCH description',
            useSmilies: ! $original['use_smilies'],
        ));
        $afterPatch = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'settings');
        requireConsumer(($afterPatch['description'] ?? null) === 'JOOWP-153 PATCH description', 'settings PATCH missing');
        $expectedSmilies = ! $original['use_smilies'];
        requireConsumer($patched->useSmilies === $expectedSmilies, 'settings PATCH response boolean missing');
        requireConsumer(
            $afterPatch['use_smilies'] === $expectedSmilies
            || ($expectedSmilies === false && $afterPatch['use_smilies'] === null),
            'settings PATCH independent boolean read mismatch',
        );
        requireConsumer($patched->description === $afterPatch['description'], 'settings PATCH DTO mismatch');

        try {
            $admin->settings()->update(new SettingsWrite(defaultCommentStatus: 'invalid'));
            throw new RuntimeException('consumer: invalid settings value succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.validation.failed', 'settings validation category');
        }
        if (in_array('site_logo', $nullFields, true)) {
            try {
                $admin->settings()->update(new SettingsWrite(additional: ['site_logo' => null]));
                throw new RuntimeException('consumer: invalid stored site_logo was cleared');
            } catch (WordPressSdkException $error) {
                requireConsumer($error->errorCode() === 'wordpresssdk.server.failed', 'settings stored-value category');
                $unchanged = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'settings');
                requireConsumer($unchanged['site_logo'] === null, 'invalid stored site_logo was changed');
            }
        }
        foreach ([$subscriber, $anonymous] as $client) {
            $expectedCode = $client === $subscriber ? 'wordpresssdk.auth.forbidden' : 'wordpresssdk.auth.unauthorized';
            foreach (['update', 'replace', 'patch'] as $alias) {
                try {
                    $client->settings()->{$alias}(new SettingsWrite(title: 'must not write'));
                    throw new RuntimeException('consumer: lower-role settings write succeeded');
                } catch (WordPressSdkException $error) {
                    requireConsumer($error->errorCode() === $expectedCode, 'settings write permission category');
                }
            }
        }
    } finally {
        $admin->settings()->update($restore);
        $afterRestore = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword, 'settings');
        requireConsumer($afterRestore === $original, 'settings original values were not restored');
    }
}
