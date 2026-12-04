<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\SiteClient;

/**
 * Verify all advertised media edit arguments and modifier variants on public files.
 * @param list<int> $mediaIds
 */
function verifyMediaEditArguments(
    SiteClient $admin,
    string $siteUrl,
    string $password,
    string $image,
    int $parentId,
    array &$mediaIds,
): void {
    $options = json_decode($admin->request('OPTIONS', 'wp/v2/media/1/edit')->body, true, 512, JSON_THROW_ON_ERROR);
    requireConsumer(is_array($options) && is_array($options['endpoints'] ?? null), 'media edit OPTIONS missing');
    $endpoint = $options['endpoints'][0] ?? null;
    requireConsumer(is_array($endpoint) && is_array($endpoint['args'] ?? null), 'media edit arguments missing');
    $advertised = array_keys($endpoint['args']);
    sort($advertised);
    $covered = [
        'alt_text', 'caption', 'description', 'height', 'modifiers', 'post',
        'rotation', 'src', 'title', 'width', 'x', 'y',
    ];
    sort($covered);
    requireConsumer($advertised === $covered, 'media edit argument coverage mismatch');
    $variants = $endpoint['args']['modifiers']['items']['oneOf'] ?? null;
    requireConsumer(is_array($variants), 'media edit modifier schema missing');
    $advertisedTypes = [];
    foreach ($variants as $variant) {
        $name = $variant['properties']['type']['enum'][0] ?? null;
        requireConsumer(is_string($name), 'media edit modifier type missing');
        $advertisedTypes[] = $name;
    }
    sort($advertisedTypes);
    requireConsumer($advertisedTypes === ['crop', 'flip', 'rotate'], 'media edit modifier coverage mismatch');
    $media = $admin->media();
    $cases = [
        'flip' => ['type' => 'flip', 'args' => ['flip' => ['horizontal' => true, 'vertical' => false]]],
        'rotate' => ['type' => 'rotate', 'args' => ['angle' => 90]],
        'crop' => ['type' => 'crop', 'args' => ['left' => 0, 'top' => 0, 'width' => 50, 'height' => 50]],
    ];
    foreach ($cases as $name => $modifier) {
        $original = $media->uploads()->uploadBytes(
            $image, 'sdk-edit-' . $name . '-' . bin2hex(random_bytes(4)) . '.png', 'image/png',
        );
        $mediaIds[] = $original->id;
        requireConsumer(is_string($original->sourceUrl), 'media edit source URL missing');
        $edited = $media->edit($original->id, [
            'src' => $original->sourceUrl,
            'modifiers' => [$modifier],
        ]);
        $mediaIds[] = $edited->id;
        requireConsumer($edited->id !== $original->id && is_string($edited->sourceUrl), 'media edit ' . $name . ' failed');
        $public = independentPublicHtml($siteUrl, $edited->sourceUrl);
        $size = getimagesizefromstring($public);
        requireConsumer(is_array($size) && ($size['mime'] ?? null) === 'image/png', 'media edit ' . $name . ' public image invalid');
        $raw = independentContentRead($siteUrl, 'joowp13_admin', $password, 'media', $edited->id);
        requireConsumer(($raw['source_url'] ?? null) === $edited->sourceUrl, 'media edit ' . $name . ' REST mismatch');
        $media->delete($edited->id);
        $media->delete($original->id);
        $mediaIds = array_values(array_diff($mediaIds, [$edited->id, $original->id]));
    }
    $original = $media->uploads()->uploadBytes(
        $image, 'sdk-edit-extra-' . bin2hex(random_bytes(4)) . '.png', 'image/png',
    );
    $mediaIds[] = $original->id;
    requireConsumer(is_string($original->sourceUrl), 'media edit extra source URL missing');
    $withMetadata = $media->edit($original->id, [
        'src' => $original->sourceUrl,
        'modifiers' => [['type' => 'rotate', 'args' => ['angle' => 90]]],
        'alt_text' => 'Edited image alt',
        'title' => ['raw' => 'Edited image title'],
        'caption' => ['raw' => 'Edited image caption'],
        'description' => ['raw' => 'Edited image description'],
        'post' => $parentId,
    ]);
    $mediaIds[] = $withMetadata->id;
    $raw = independentContentRead($siteUrl, 'joowp13_admin', $password, 'media', $withMetadata->id, ['context' => 'edit']);
    requireConsumer(($raw['alt_text'] ?? null) === 'Edited image alt' && ($raw['post'] ?? null) === $parentId, 'media edit metadata mismatch');
    foreach (['title', 'caption', 'description'] as $field) {
        requireConsumer(($raw[$field]['raw'] ?? null) === 'Edited image ' . $field, 'media edit ' . $field . ' mismatch');
    }
    $legacy = $media->edit($original->id, [
        'src' => $original->sourceUrl, 'x' => 0, 'y' => 0, 'width' => 50, 'height' => 50,
    ]);
    $mediaIds[] = $legacy->id;
    requireConsumer(is_string($legacy->sourceUrl), 'media legacy edit URL missing');
    $legacySize = getimagesizefromstring(independentPublicHtml($siteUrl, $legacy->sourceUrl));
    requireConsumer(is_array($legacySize) && ($legacySize['mime'] ?? null) === 'image/png', 'media legacy edit invalid');
    foreach ([$legacy->id, $withMetadata->id, $original->id] as $id) {
        $media->delete($id);
        $mediaIds = array_values(array_diff($mediaIds, [$id]));
    }
}
