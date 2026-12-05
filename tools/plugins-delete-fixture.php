<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\PluginDeletion;
use JOOservices\WordPressSdk\Dto\PluginStatusWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Delete only the plugin just installed by this disposable consumer. */
function verifyPluginDelete(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $adminPassword,
    string $pluginId,
): void {
    $options = json_decode($admin->request('OPTIONS', 'wp/v2/plugins/' . $pluginId)->body, true, 512, JSON_THROW_ON_ERROR);
    $deleteArgs = null;
    foreach ($options['endpoints'] ?? [] as $endpoint) {
        if (is_array($endpoint) && in_array('DELETE', $endpoint['methods'] ?? [], true)) {
            $deleteArgs = array_keys($endpoint['args'] ?? []);
            break;
        }
    }
    requireConsumer(is_array($deleteArgs), 'plugin DELETE not advertised');
    sort($deleteArgs);
    requireConsumer($deleteArgs === ['context', 'plugin'], 'plugin DELETE arguments drift');

    $preexisting = [];
    foreach ($admin->plugins()->list() as $plugin) {
        if ($plugin->plugin !== $pluginId) {
            $preexisting[$plugin->plugin] = [$plugin->status, $plugin->version];
        }
    }
    requireConsumer($preexisting !== [], 'preexisting plugin safety baseline missing');
    foreach ([[$subscriber, 'wordpresssdk.auth.forbidden'], [$anonymous, 'wordpresssdk.auth.unauthorized']] as [$client, $code]) {
        try {
            $client->plugins()->delete($pluginId);
            throw new RuntimeException('consumer: lower-role plugin delete succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === $code, 'plugin DELETE permission category mismatch');
        }
    }
    try {
        $admin->plugins()->delete($pluginId);
        throw new RuntimeException('consumer: active plugin was deleted');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.validation.failed', 'active plugin DELETE category mismatch');
    }
    requireConsumer($admin->plugins()->get($pluginId)->status === 'active', 'active plugin changed after denied DELETE');

    $inactive = $admin->plugins()->update($pluginId, new PluginStatusWrite('inactive'));
    requireConsumer($inactive->status === 'inactive', 'fixture plugin did not deactivate');
    $deleted = $admin->plugins()->delete($pluginId, 'edit');
    requireConsumer($deleted instanceof PluginDeletion && $deleted->deleted, 'typed plugin deletion missing');
    requireConsumer($deleted->previous->plugin === $pluginId, 'deleted plugin identity mismatch');
    requireConsumer($deleted->previous->status === 'inactive', 'deleted plugin previous state mismatch');
    try {
        $admin->plugins()->get($pluginId);
        throw new RuntimeException('consumer: deleted plugin remains readable through SDK');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'deleted plugin SDK read category mismatch');
    }
    $handle = curl_init($siteUrl . '/wp-json/wp/v2/plugins/' . $pluginId);
    requireConsumer($handle !== false, 'independent plugin DELETE readback client missing');
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_USERPWD => 'joowp13_admin:' . $adminPassword,
        CURLOPT_TIMEOUT => 10,
    ]);
    requireConsumer(is_string(curl_exec($handle)), 'independent plugin DELETE readback failed');
    requireConsumer(curl_getinfo($handle, CURLINFO_RESPONSE_CODE) === 404, 'independent REST still finds deleted plugin');
    foreach ($preexisting as $key => [$status, $version]) {
        $current = $admin->plugins()->get($key);
        requireConsumer($current->status === $status && $current->version === $version, 'preexisting plugin changed');
    }
}
