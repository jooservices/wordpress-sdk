<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\MediaWrite;
use JOOservices\WordPressSdk\SiteClient;

/**
 * Exercise every advertised media item write argument through each HTTP verb.
 * @param list<int> $mediaIds
 */
function verifyMediaUpdateArguments(
    SiteClient $admin,
    string $siteUrl,
    string $password,
    string $image,
    int $parentId,
    array &$mediaIds,
): void {
    $options = json_decode($admin->request('OPTIONS', 'wp/v2/media/1')->body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($options) && is_array($options['endpoints'] ?? null), 'media item OPTIONS missing');
    $me = $admin->read('wp/v2/users/me')->data;
    requireConsumer(is_array($me) && is_int($me['id'] ?? null), 'media author ID missing');
    $authorId = $me['id'];
    $fields = [
        'alt_text', 'author', 'caption', 'comment_status', 'date', 'date_gmt',
        'description', 'featured_media', 'id', 'meta', 'ping_status', 'post',
        'slug', 'status', 'template', 'title',
    ];
    foreach (['POST', 'PUT', 'PATCH'] as $verb) {
        $advertised = null;
        foreach ($options['endpoints'] as $endpoint) {
            if (is_array($endpoint) && in_array($verb, $endpoint['methods'] ?? [], true)) {
                $advertised = $endpoint['args'] ?? null;
                break;
            }
        }
        requireConsumer(is_array($advertised), 'media ' . $verb . ' OPTIONS arguments missing');
        $expected = array_keys($advertised);
        sort($expected);
        $covered = $fields;
        sort($covered);
        requireConsumer($covered === $expected, 'media ' . $verb . ' argument coverage mismatch');
    }
    $media = $admin->media();
    foreach (['update' => 'POST', 'replace' => 'PUT', 'patch' => 'PATCH'] as $method => $verb) {
        foreach ($fields as $field) {
            $created = $media->uploads()->uploadBytes(
                $image,
                'sdk-media-' . $method . '-' . $field . '-' . bin2hex(random_bytes(3)) . '.png',
                'image/png',
            );
            $mediaIds[] = $created->id;
            $value = match ($field) {
                'alt_text' => 'SDK updated alternative text',
                'author' => $authorId,
                'caption' => 'SDK updated caption',
                'comment_status', 'ping_status' => 'closed',
                'date', 'date_gmt' => '2020-01-02T03:04:05',
                'description' => 'SDK updated description',
                'featured_media' => 0,
                'id' => $created->id,
                'meta' => [],
                'post' => $parentId,
                'slug' => 'sdk-media-updated-' . bin2hex(random_bytes(4)),
                'status' => 'private',
                'template' => '',
                'title' => 'SDK updated title',
            };
            $updated = $media->{$method}($created->id, new MediaWrite(additional: [$field => $value]));
            requireConsumer($updated->id === $created->id, 'media ' . $verb . ' ' . $field . ' returned wrong ID');
            $raw = independentContentRead(
                $siteUrl, 'joowp13_admin', $password, 'media', $created->id, ['context' => 'edit'],
            );
            $actual = $raw[$field] ?? null;
            if (in_array($field, ['title', 'caption', 'description'], true)) {
                requireConsumer(is_array($actual), 'media ' . $verb . ' ' . $field . ' text object missing');
                $actual = $actual['raw'] ?? null;
            }
            requireConsumer($actual === $value, 'media ' . $verb . ' ' . $field . ' persistence mismatch');
            $media->delete($created->id);
            $mediaIds = array_values(array_diff($mediaIds, [$created->id]));
        }
    }
}
