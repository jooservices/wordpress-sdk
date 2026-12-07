<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\TemplateWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

function verifyTemplateWrites(SiteClient $admin, SiteClient $subscriber, string $siteUrl, string $password): void
{
    $raw = static function (string $method, string $route) use ($siteUrl, $password): array {
        $handle = curl_init($siteUrl . '/wp-json/wp/v2/templates' . $route);
        requireConsumer($handle !== false, 'independent template write client missing');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => 'joowp13_admin:' . $password,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($body), 'independent template write HTTP failed');
        return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
    };

    [$status, $collectionOptions] = $raw('OPTIONS', '');
    requireConsumer($status === 200 && is_array($collectionOptions), 'template write collection OPTIONS failed');
    $methods = array_merge(...array_map(static fn(array $entry): array => $entry['methods'] ?? [], $collectionOptions['endpoints'] ?? []));
    requireConsumer(in_array('POST', $methods, true), 'template create method missing');
    $slug = 'joowp-190-' . bin2hex(random_bytes(4));
    $id = null;
    try {
        $content = '<!-- wp:paragraph --><p>First <strong>Văn bản</strong></p><!-- /wp:paragraph -->';
        $created = $admin->templateWrites()->create(new TemplateWrite(
            content: $content, title: 'SDK template', slug: $slug,
            theme: 'twentytwentyfive', status: 'publish', type: 'wp_template',
        ));
        $id = $created->id;
        requireConsumer($id === 'twentytwentyfive//' . $slug && $created->type === 'wp_template', 'template create identity changed');
        [$status, $direct] = $raw('GET', '/' . $id . '?context=edit');
        requireConsumer($status === 200 && is_array($direct) && ($direct['id'] ?? null) === $id, 'template create independent read changed identity');
        requireConsumer($created->content?->raw === $content, 'template create response lost serialized markup');
        requireConsumer(($direct['content']['raw'] ?? null) === $content, 'template create lost serialized markup');

        [$status, $itemOptions] = $raw('OPTIONS', '/' . $id);
        requireConsumer($status === 200 && is_array($itemOptions), 'template item OPTIONS failed');
        $methods = array_merge(...array_map(static fn(array $entry): array => $entry['methods'] ?? [], $itemOptions['endpoints'] ?? []));
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            requireConsumer(in_array($method, $methods, true), 'template write item method missing: ' . $method);
        }

        foreach (['update' => 'POST', 'replace' => 'PUT', 'patch' => 'PATCH'] as $operation => $method) {
            $value = '<!-- wp:paragraph --><p>' . $method . ' <strong>Văn bản</strong></p><!-- /wp:paragraph -->';
            $updated = $admin->templateWrites()->$operation($id, new TemplateWrite(content: $value));
            [$status, $direct] = $raw('GET', '/' . $id . '?context=edit');
            requireConsumer($status === 200 && is_array($direct), 'template update independent read failed');
            requireConsumer($updated->id === $id && ($direct['id'] ?? null) === $id, 'template update response differs from REST identity');
            requireConsumer($updated->content?->raw === $value, 'template update response lost serialized markup');
            requireConsumer(($direct['content']['raw'] ?? null) === $value, 'template ' . $method . ' lost serialized markup');
        }

        try {
            $subscriber->templateWrites()->patch($id, new TemplateWrite(title: 'Forbidden'));
            throw new RuntimeException('consumer: subscriber template write succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer(in_array($error->errorCode(), ['wordpresssdk.auth.forbidden', 'wordpresssdk.auth.unauthorized'], true), 'template write permission category mismatch');
        }
        try {
            $admin->templateWrites()->update('twentytwentyfive//joowp-missing', new TemplateWrite(title: 'Missing'));
            throw new RuntimeException('consumer: missing template update succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'template missing category mismatch');
        }

        $deleted = $admin->templateWrites()->delete($id);
        requireConsumer($deleted->record->id === $id, 'template deletion previous state missing');
        [$status] = $raw('GET', '/' . $id);
        requireConsumer($status === 404, 'deleted template still exists');
        $id = null;
    } finally {
        if ($id !== null) {
            $admin->templateWrites()->delete($id);
        }
    }
}
