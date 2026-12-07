<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\TemplateWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

function verifyTemplateWrites(SiteClient $admin, SiteClient $subscriber, string $siteUrl, string $password): void
{
    verifyTemplateWriteResource($admin, $subscriber, $siteUrl, $password, 'templates', 'templateWrites', 'wp_template', 'joowp-190', null);
}

function verifyTemplatePartWrites(SiteClient $admin, SiteClient $subscriber, string $siteUrl, string $password): void
{
    verifyTemplateWriteResource(
        $admin,
        $subscriber,
        $siteUrl,
        $password,
        'template-parts',
        'templatePartWrites',
        'wp_template_part',
        'joowp-191',
        'header',
    );
}

function verifyTemplateWriteResource(
    SiteClient $admin,
    SiteClient $subscriber,
    string $siteUrl,
    string $password,
    string $route,
    string $accessor,
    string $type,
    string $slugPrefix,
    ?string $area,
): void {
    $raw = static function (string $method, string $item) use ($siteUrl, $password, $route): array {
        $handle = curl_init($siteUrl . '/wp-json/wp/v2/' . $route . $item);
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
    $slug = $slugPrefix . '-' . bin2hex(random_bytes(4));
    $id = null;
    try {
        $content = '<!-- wp:paragraph --><p>First <strong>Văn bản</strong></p><!-- /wp:paragraph -->';
        $created = $admin->$accessor()->create(new TemplateWrite(
            content: $content, title: 'SDK template', slug: $slug,
            theme: 'twentytwentyfive', status: 'publish', type: $type, area: $area,
        ));
        $id = $created->id;
        requireConsumer($id === 'twentytwentyfive//' . $slug && $created->type === $type, 'template create identity changed');
        [$status, $direct] = $raw('GET', '/' . $id . '?context=edit');
        requireConsumer($status === 200 && is_array($direct) && ($direct['id'] ?? null) === $id, 'template create independent read changed identity');
        requireConsumer($created->content?->raw === $content, 'template create response lost serialized markup');
        requireConsumer(($direct['content']['raw'] ?? null) === $content, 'template create lost serialized markup');
        if ($area !== null) {
            requireConsumer($created->area === $area && ($direct['area'] ?? null) === $area, 'template part area changed on create');
        }

        [$status, $itemOptions] = $raw('OPTIONS', '/' . $id);
        requireConsumer($status === 200 && is_array($itemOptions), 'template item OPTIONS failed');
        $methods = array_merge(...array_map(static fn(array $entry): array => $entry['methods'] ?? [], $itemOptions['endpoints'] ?? []));
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            requireConsumer(in_array($method, $methods, true), 'template write item method missing: ' . $method);
        }

        foreach (['update' => 'POST', 'replace' => 'PUT', 'patch' => 'PATCH'] as $operation => $method) {
            $value = '<!-- wp:paragraph --><p>' . $method . ' <strong>Văn bản</strong></p><!-- /wp:paragraph -->';
            $updated = $admin->$accessor()->$operation($id, new TemplateWrite(content: $value, area: $area));
            [$status, $direct] = $raw('GET', '/' . $id . '?context=edit');
            requireConsumer($status === 200 && is_array($direct), 'template update independent read failed');
            requireConsumer($updated->id === $id && ($direct['id'] ?? null) === $id, 'template update response differs from REST identity');
            requireConsumer($updated->content?->raw === $value, 'template update response lost serialized markup');
            requireConsumer(($direct['content']['raw'] ?? null) === $value, 'template ' . $method . ' lost serialized markup');
            if ($area !== null) {
                requireConsumer($updated->area === $area && ($direct['area'] ?? null) === $area, 'template part area changed on ' . $method);
            }
        }

        try {
            $subscriber->$accessor()->patch($id, new TemplateWrite(title: 'Forbidden'));
            throw new RuntimeException('consumer: subscriber template write succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer(in_array($error->errorCode(), ['wordpresssdk.auth.forbidden', 'wordpresssdk.auth.unauthorized'], true), 'template write permission category mismatch');
        }
        try {
            $admin->$accessor()->update('twentytwentyfive//joowp-missing', new TemplateWrite(title: 'Missing'));
            throw new RuntimeException('consumer: missing template update succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'template missing category mismatch');
        }

        $deleted = $admin->$accessor()->delete($id);
        requireConsumer($deleted->record->id === $id, 'template deletion previous state missing');
        requireConsumer($deleted->record->type === $type, 'template deletion type changed');
        [$status] = $raw('GET', '/' . $id);
        requireConsumer($status === 404, 'deleted template still exists');
        $id = null;
    } finally {
        if ($id !== null) {
            $admin->$accessor()->delete($id);
        }
    }
}
