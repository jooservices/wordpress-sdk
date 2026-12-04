<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\MediaWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/**
 * Check every advertised media POST argument against a live WordPress site.
 * This runs from the independent Composer consumer after its installed SDK is loaded.
 * @param list<int> $mediaIds
 */
function verifyMediaCreateArguments(
    SiteClient $admin,
    string $siteUrl,
    string $password,
    string $image,
    int $parentId,
    bool $urlSideloadVerified,
    array &$mediaIds,
): void {
    $options = json_decode($admin->request('OPTIONS', 'wp/v2/media')->body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($options) && is_array($options['endpoints'] ?? null), 'media POST OPTIONS missing');
    $advertised = null;
    foreach ($options['endpoints'] as $endpoint) {
        if (is_array($endpoint) && in_array('POST', $endpoint['methods'] ?? [], true)) {
            $advertised = $endpoint['args'] ?? null;
            break;
        }
    }
    requireConsumer(is_array($advertised), 'media POST arguments missing');
    $me = $admin->read('wp/v2/users/me')->data;
    requireConsumer(is_array($me) && is_int($me['id'] ?? null), 'media author ID missing');
    $authorId = $me['id'];
    $cases = [
        'alt_text' => 'SDK media alternative text',
        'author' => $authorId,
        'caption' => 'SDK media caption',
        'comment_status' => 'closed',
        'date' => '2020-01-02T03:04:05',
        'date_gmt' => '2020-01-02T03:04:05',
        'description' => 'SDK media description',
        'meta' => [],
        'ping_status' => 'closed',
        'post' => $parentId,
        'slug' => 'sdk-media-arg-' . bin2hex(random_bytes(4)),
        'status' => 'draft',
        'template' => '',
        'title' => 'SDK media title',
    ];
    foreach (['convert_format', 'generate_sub_sizes'] as $flag) {
        if (array_key_exists($flag, $advertised)) {
            $cases[$flag] = false;
        }
    }
    $covered = array_keys($cases);
    $covered[] = 'featured_media';
    if ($urlSideloadVerified) {
        $covered[] = 'url';
    }
    $names = array_keys($advertised);
    sort($covered);
    sort($names);
    requireConsumer($covered === $names, 'media POST advertised argument coverage mismatch');
    $media = $admin->media();
    foreach ($cases as $argument => $value) {
        $created = $media->uploads()->uploadBytes(
            $image,
            'sdk-arg-' . $argument . '-' . bin2hex(random_bytes(4)) . '.png',
            'image/png',
            new MediaWrite(additional: [$argument => $value]),
        );
        $mediaIds[] = $created->id;
        $raw = independentContentRead(
            $siteUrl, 'joowp13_admin', $password, 'media', $created->id, ['context' => 'edit'],
        );
        requireConsumer(($raw['id'] ?? null) === $created->id, 'media POST ' . $argument . ' identity mismatch');
        if (in_array($argument, ['convert_format', 'generate_sub_sizes'], true)) {
            requireConsumer(($raw['mime_type'] ?? null) === 'image/png', 'media POST ' . $argument . ' MIME mismatch');
        } else {
            $actual = $raw[$argument] ?? null;
            if (in_array($argument, ['title', 'caption', 'description'], true)) {
                requireConsumer(is_array($actual), 'media POST ' . $argument . ' text object missing');
                $actual = $actual['raw'] ?? null;
            }
            $expected = $argument === 'status' ? 'inherit' : $value;
            requireConsumer($actual === $expected, 'media POST ' . $argument . ' persistence mismatch');
        }
        $media->delete($created->id);
        $mediaIds = array_values(array_diff($mediaIds, [$created->id]));
    }
    $marker = 'sdk-featured-error-' . bin2hex(random_bytes(5));
    $created = null;
    try {
        $created = $media->uploads()->uploadBytes(
            $image, $marker . '.png', 'image/png', new MediaWrite(additional: ['featured_media' => 0]),
        );
        throw new RuntimeException('consumer: media featured_media unexpectedly succeeded');
    } catch (WordPressSdkException $error) {
        requireConsumer($error->errorCode() === 'wordpresssdk.validation.failed', 'media featured_media error category');
    } finally {
        if ($created !== null) {
            $media->delete($created->id);
        }
        foreach ($media->list(['search' => $marker, 'per_page' => 100])->items as $orphan) {
            $media->delete($orphan->id);
        }
    }
    requireConsumer($media->list(['search' => $marker, 'per_page' => 100])->items === [], 'media featured_media orphan remained');
}
