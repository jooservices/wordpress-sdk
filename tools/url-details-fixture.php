<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\UrlDetailsRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

function verifyUrlDetails(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $password,
): void {
    $remoteUrl = 'https://wordpress.org/joowp-sdk-url-details-192';
    $route = $siteUrl . '/wp-json/wp-block-editor/v1/url-details';
    $raw = static function (string $method, string $url) use ($password): array {
        $handle = curl_init($url);
        requireConsumer($handle !== false, 'independent URL details HTTP client missing');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => 'joowp13_admin:' . $password,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($body), 'independent URL details HTTP failed');
        return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
    };

    [$status, $options] = $raw('OPTIONS', $route);
    requireConsumer($status === 200 && is_array($options), 'URL details OPTIONS failed');
    requireConsumer(($options['endpoints'][0]['methods'] ?? null) === ['GET'], 'URL details GET missing');
    requireConsumer(array_keys($options['endpoints'][0]['args'] ?? []) === ['url'], 'URL details argument drift');
    requireConsumer(($options['endpoints'][0]['args']['url']['required'] ?? null) === true, 'URL details URL not required');

    $record = $admin->urlDetails()->get($remoteUrl);
    [$status, $direct] = $raw('GET', $route . '?url=' . rawurlencode($remoteUrl));
    requireConsumer($status === 200 && is_array($direct), 'URL details independent GET failed');
    requireConsumer($record instanceof UrlDetailsRecord && $record->data === $direct, 'URL details response changed');
    requireConsumer($record->title === 'JOO & WP', 'URL details title decoding changed');
    requireConsumer($record->description === 'Mô tả & tiếp', 'URL details description decoding changed');
    requireConsumer($record->icon === 'https://wordpress.org/joowp-icon.ico', 'URL details icon changed');
    requireConsumer($record->image === 'https://wordpress.org/joowp-image.png', 'URL details image changed');

    foreach ([$subscriber, $anonymous] as $client) {
        try {
            $client->urlDetails()->get($remoteUrl);
            throw new RuntimeException('consumer: lower-role URL details read succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer(
                in_array($error->errorCode(), ['wordpresssdk.auth.forbidden', 'wordpresssdk.auth.unauthorized'], true),
                'URL details permission category mismatch',
            );
        }
    }
}
