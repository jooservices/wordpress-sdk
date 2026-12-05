<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\PluginInstall;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Install a checksum-pinned WordPress.org plugin on a disposable site only. */
function verifyPluginInstall(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $adminPassword,
): void {
    $options = json_decode($admin->request('OPTIONS', 'wp/v2/plugins')->body, true, 512, JSON_THROW_ON_ERROR);
    $postArgs = null;
    foreach ($options['endpoints'] ?? [] as $endpoint) {
        if (is_array($endpoint) && in_array('POST', $endpoint['methods'] ?? [], true)) {
            $postArgs = array_keys($endpoint['args'] ?? []);
            break;
        }
    }
    requireConsumer(is_array($postArgs), 'plugin install POST not advertised');
    sort($postArgs);
    requireConsumer($postArgs === ['slug', 'status'], 'plugin install arguments drift');

    foreach ([[$subscriber, 'wordpresssdk.auth.forbidden'], [$anonymous, 'wordpresssdk.auth.unauthorized']] as [$client, $code]) {
        try {
            $client->plugins()->install(new PluginInstall('classic-editor', 'active'));
            throw new RuntimeException('consumer: lower-role plugin install succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === $code, 'plugin install permission mismatch');
        }
    }
    try {
        new PluginInstall('invalid/slug');
        throw new RuntimeException('consumer: invalid plugin slug accepted');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.request.invalid', 'invalid plugin slug category');
    }
    try {
        $admin->plugins()->install(new PluginInstall('joowp-sdk-missing-plugin'));
        throw new RuntimeException('consumer: missing plugin package installed');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'missing plugin package category');
    }

    $pluginId = 'classic-editor/classic-editor';
    try {
        $admin->plugins()->get($pluginId);
        throw new RuntimeException('consumer: pinned fixture plugin already installed');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'pre-install plugin state mismatch');
    }

    try {
        $installed = $admin->plugins()->install(new PluginInstall('classic-editor', 'active'));
        requireConsumer($installed->plugin === $pluginId, 'installed plugin identifier mismatch');
        requireConsumer($installed->version === '1.6.7', 'installed plugin version is not pinned');
        requireConsumer($installed->status === 'active', 'requested plugin activation did not persist');
        $raw = independentPluginRead($siteUrl, $adminPassword, '/' . $pluginId, ['context' => 'edit']);
        requireConsumer(($raw['plugin'] ?? null) === $installed->plugin, 'independent plugin install readback missing');
        requireConsumer(
            ($raw['version'] ?? null) === '1.6.7' && ($raw['status'] ?? null) === 'active',
            'independent plugin install state mismatch',
        );
        verifyPluginDelete($admin, $subscriber, $anonymous, $siteUrl, $adminPassword, $pluginId);
    } finally {
        try {
            $current = $admin->plugins()->get($pluginId);
        } catch (WordPressSdkException $error) {
            if ($error->errorCode() !== 'wordpresssdk.resource.missing') {
                throw $error;
            }
            $current = null;
        }
        if ($current !== null) {
            if ($current->status !== 'inactive') {
                $admin->request('POST', 'wp/v2/plugins/' . $pluginId, body: ['status' => 'inactive']);
            }
            $admin->request('DELETE', 'wp/v2/plugins/' . $pluginId);
        }
    }
}
