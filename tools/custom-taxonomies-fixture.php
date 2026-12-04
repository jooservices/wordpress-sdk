<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\TermWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Installed-package consumer flow for live-discovered plugin taxonomy routes. */
function verifyCustomTaxonomyTerms(
    SiteClient $admin,
    SiteClient $subscriber,
    string $siteUrl,
    string $adminPassword,
): void {
    $suffix = bin2hex(random_bytes(4));
    $genres = $admin->taxonomy('sdk_genre');
    $labels = $admin->taxonomy('sdk_label');
    requireConsumer($genres->route === 'sdk/v1/genres' && $genres->hierarchical,
        'custom hierarchical taxonomy route mismatch');
    requireConsumer($labels->route === 'sdk/v1/labels' && ! $labels->hierarchical,
        'custom nonhierarchical taxonomy route mismatch');
    $ids = ['genres' => [], 'labels' => []];
    $verificationFailure = null;
    try {
        $parent = $genres->create(new TermWrite(name: 'JOOWP-121 genre parent ' . $suffix));
        $ids['genres'][] = $parent->id;
        $child = $genres->create(new TermWrite(
            name: 'JOOWP-121 genre child ' . $suffix,
            description: 'A <strong>formatted</strong> description',
            parent: $parent->id,
        ));
        $ids['genres'][] = $child->id;
        requireConsumer($parent->taxonomy === 'sdk_genre' && $child->parent === $parent->id,
            'custom hierarchy response mismatch');
        $rawChild = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword,
            'sdk/v1/genres', $child->id, ['context' => 'edit']);
        requireConsumer(($rawChild['parent'] ?? null) === $parent->id
            && ($rawChild['description'] ?? null) === 'A <strong>formatted</strong> description',
            'independent custom hierarchy read mismatch');
        $found = $genres->list(['search' => $suffix]);
        requireConsumer(count($found->items) >= 2, 'custom taxonomy search failed');
        $page = $genres->page(['search' => $suffix, 'per_page' => 1], 1);
        requireConsumer(count($page->items) === 1, 'custom taxonomy paging failed');
        requireConsumer($genres->get($child->id, 'edit')->id === $child->id, 'custom taxonomy item GET failed');
        $updated = $genres->update($child->id, new TermWrite(description: 'Updated <em>description</em>'));
        requireConsumer($updated->id === $child->id, 'custom taxonomy update failed');
        $rawUpdated = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword,
            'sdk/v1/genres', $child->id, ['context' => 'edit']);
        requireConsumer(($rawUpdated['description'] ?? null) === 'Updated <em>description</em>',
            'independent custom taxonomy update mismatch');
        $label = $labels->create(new TermWrite(name: 'JOOWP-121 label ' . $suffix));
        $ids['labels'][] = $label->id;
        requireConsumer($label->taxonomy === 'sdk_label', 'custom label taxonomy mismatch');
        $rawLabel = independentContentRead($siteUrl, 'joowp13_admin', $adminPassword,
            'sdk/v1/labels', $label->id, ['context' => 'edit']);
        requireConsumer(($rawLabel['id'] ?? null) === $label->id, 'independent custom label missing');
        $contract = json_decode((string) file_get_contents(
            __DIR__ . '/../resources/wordpress/dynamic-taxonomies.json',
        ), true, 512, JSON_THROW_ON_ERROR);
        requireConsumer(is_array($contract) && ($contract['surface'] ?? null) === 'plugin-owned REST'
            && is_array($contract['taxonomies'] ?? null), 'dynamic taxonomy contract malformed');
        foreach ($contract['taxonomies'] as $taxon) {
            requireConsumer(is_array($taxon) && is_string($taxon['slug'] ?? null), 'dynamic taxonomy entry malformed');
            $discovered = $admin->discovery()->taxonomy($taxon['slug']);
            requireConsumer($discovered->namespace === ($taxon['namespace'] ?? null)
                && $discovered->base === ($taxon['base'] ?? null)
                && $discovered->hierarchical === ($taxon['hierarchical'] ?? null),
                'dynamic taxonomy route contract mismatch');
            $itemId = $taxon['slug'] === 'sdk_genre' ? $child->id : $label->id;
            foreach (['collection_methods' => $discovered->route,
                'item_methods' => $discovered->route . '/' . $itemId] as $field => $route) {
                $actual = $admin->discovery()->options($route)->methods;
                $expected = $taxon[$field] ?? null;
                requireConsumer(is_array($expected), 'dynamic taxonomy methods missing');
                sort($actual);
                sort($expected);
                requireConsumer($actual === $expected, 'dynamic taxonomy OPTIONS methods drift');
            }
        }
        try {
            $labels->create(new TermWrite(name: 'Invalid child', parent: $parent->id));
            throw new RuntimeException('consumer: nonhierarchical taxonomy accepted parent');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.request.invalid', 'nonhierarchical parent error');
        }
        try {
            $subscriber->taxonomy('sdk_genre')->create(new TermWrite(name: 'Forbidden'));
            throw new RuntimeException('consumer: subscriber created custom term');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.auth.forbidden', 'custom taxonomy permission error');
        }
        try {
            $admin->taxonomy('sdk_hidden');
            throw new RuntimeException('consumer: hidden taxonomy REST route became available');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.auth.forbidden', 'hidden taxonomy error');
        }
        try {
            $genres->get(999999999);
            throw new RuntimeException('consumer: missing custom term was returned');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'missing custom term error');
        }
        requireConsumer($genres->delete($child->id)->record->id === $child->id,
            'custom child delete failed');
        $ids['genres'] = array_values(array_diff($ids['genres'], [$child->id]));
        independentContentRead($siteUrl, 'joowp13_admin', $adminPassword,
            'sdk/v1/genres', $child->id, expectedStatus: 404);
    } catch (Throwable $error) {
        $verificationFailure = $error;
        throw $error;
    } finally {
        $cleanupFailures = 0;
        foreach (array_reverse($ids['labels']) as $id) {
            try {
                $labels->delete($id);
            } catch (Throwable) {
                ++$cleanupFailures;
            }
        }
        foreach (array_reverse($ids['genres']) as $id) {
            try {
                $genres->delete($id);
            } catch (Throwable) {
                ++$cleanupFailures;
            }
        }
        if ($cleanupFailures > 0) {
            fwrite(STDERR, 'consumer: custom taxonomy cleanup failed for ' . $cleanupFailures . " term(s)\n");
            if ($verificationFailure === null) {
                throw new RuntimeException('consumer: custom taxonomy cleanup failed');
            }
        }
    }
}
