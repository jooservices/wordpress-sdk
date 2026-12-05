<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\PluginStatusWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Verify all three plugin status aliases and restore the fixture plugin state. */
function verifyPluginStatus(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $adminPassword,
): void {
    $pluginId = 'sdk-custom-post-type/sdk-custom-post-type';
    $options = json_decode(
        $admin->request('OPTIONS', 'wp/v2/plugins/' . $pluginId)->body,
        true,
        512,
        JSON_THROW_ON_ERROR,
    );
    $aliases = [];
    foreach ($options['endpoints'] ?? [] as $endpoint) {
        if (! is_array($endpoint)) {
            continue;
        }
        $methods = $endpoint['methods'] ?? [];
        if (in_array('POST', $methods, true)) {
            $args = array_keys($endpoint['args'] ?? []);
            sort($args);
            requireConsumer($args === ['context', 'plugin', 'status'], 'plugin status argument contract drift');
            $aliases = array_values(array_intersect(['POST', 'PUT', 'PATCH'], $methods));
        }
    }
    requireConsumer($aliases === ['POST', 'PUT', 'PATCH'], 'plugin status aliases drift');

    $original = $admin->plugins()->get($pluginId)->status;
    requireConsumer(in_array($original, ['active', 'inactive'], true), 'fixture plugin status missing');
    try {
        foreach (
            [
                ['update', 'active'],
                ['replace', 'inactive'],
                ['patch', 'active'],
            ] as [$method, $expected]
        ) {
            $record = $admin->plugins()->{$method}($pluginId, new PluginStatusWrite($expected), 'edit');
            requireConsumer($record->plugin === $pluginId && $record->status === $expected, 'plugin alias status mismatch');
            $raw = independentPluginRead($siteUrl, $adminPassword, '/' . $pluginId, ['context' => 'edit']);
            requireConsumer(($raw['plugin'] ?? null) === $pluginId && ($raw['status'] ?? null) === $expected, 'plugin independent status mismatch');
        }

        foreach ([[$subscriber, 'wordpresssdk.auth.forbidden'], [$anonymous, 'wordpresssdk.auth.unauthorized']] as [$client, $code]) {
            foreach (['update', 'replace', 'patch'] as $method) {
                try {
                    $client->plugins()->{$method}($pluginId, new PluginStatusWrite('inactive'));
                    throw new RuntimeException('consumer: lower-role plugin status write succeeded');
                } catch (WordPressSdkException $error) {
                    requireConsumer($error->errorCode() === $code, 'plugin status permission mismatch');
                }
            }
        }
        try {
            new PluginStatusWrite('invalid');
            throw new RuntimeException('consumer: invalid plugin status accepted');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.request.invalid', 'invalid plugin status category');
        }
        try {
            $admin->plugins()->update('joowp-missing', new PluginStatusWrite('active'));
            throw new RuntimeException('consumer: missing plugin status update succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'missing plugin status category');
        }
    } finally {
        $admin->plugins()->patch($pluginId, new PluginStatusWrite($original));
        $raw = independentPluginRead($siteUrl, $adminPassword, '/' . $pluginId);
        requireConsumer(($raw['status'] ?? null) === $original, 'fixture plugin original status was not restored');
    }
}
