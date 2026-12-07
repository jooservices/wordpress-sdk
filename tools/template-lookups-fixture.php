<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\TemplateRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

function verifyTemplateLookups(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $password,
): void {
    $raw = static function (string $method, string $route, array $query = []) use ($siteUrl, $password): array {
        $url = $siteUrl . '/wp-json/wp/v2/' . $route;
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        $handle = curl_init($url);
        requireConsumer($handle !== false, 'independent template lookup client missing');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => 'joowp13_admin:' . $password,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($body), 'independent template lookup HTTP failed');
        return [$status, $body, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
    };

    foreach ([['templates', 'templates'], ['templateParts', 'template-parts']] as [$method, $route]) {
        $path = $route . '/lookup';
        [$status, $_body, $options] = $raw('OPTIONS', $path);
        requireConsumer($status === 200 && is_array($options), 'template lookup OPTIONS failed');
        requireConsumer(($options['endpoints'][0]['methods'] ?? null) === ['GET'], 'template lookup GET missing');
        $args = array_keys($options['endpoints'][0]['args'] ?? []);
        sort($args);
        requireConsumer($args === ['is_custom', 'slug', 'template_prefix'], 'template lookup arguments drift');

        $query = ['is_custom' => false, 'template_prefix' => 'page', 'slug' => '404'];
        $record = $admin->$method()->lookup('404', ['is_custom' => false, 'template_prefix' => 'page']);
        [$status, $_body, $direct] = $raw('GET', $path, $query);
        requireConsumer($status === 200 && is_array($direct), 'template lookup fallback REST failed');
        requireConsumer($record instanceof TemplateRecord && $record->data === $direct, 'template lookup data changed');
        requireConsumer($record->type === $direct['type'] && $record->id === $direct['id'], 'template lookup type changed');
        requireConsumer($record->content?->raw === ($direct['content']['raw'] ?? null), 'template lookup markup changed');

        $none = $admin->$method()->lookup('', ['is_custom' => true]);
        [$status, $body, $direct] = $raw('GET', $path, ['is_custom' => true, 'slug' => '']);
        requireConsumer($status === 200 && $body === '{}' && $direct === [], 'template no-fallback contract changed');
        requireConsumer($none === null, 'template no-fallback did not become null');

        foreach ([$subscriber, $anonymous] as $client) {
            try {
                $client->$method()->lookup('404');
                throw new RuntimeException('consumer: lower-role template lookup succeeded');
            } catch (WordPressSdkException $error) {
                requireConsumer(in_array($error->errorCode(), ['wordpresssdk.auth.forbidden', 'wordpresssdk.auth.unauthorized'], true), 'template lookup permission category mismatch');
            }
        }
    }
}
