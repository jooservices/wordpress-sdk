<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\FontFaceWrite;
use JOOservices\WordPressSdk\Dto\FontFamilyWrite;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

function verifyFontFaces(SiteClient $admin, SiteClient $subscriber, SiteClient $anonymous, string $siteUrl, string $password): void
{
    $family = $admin->fontFamilies()->create(new FontFamilyWrite([
        'name' => 'JOO Font Faces',
        'slug' => 'joo-faces-' . bin2hex(random_bytes(4)),
        'fontFamily' => 'JOO Font Faces',
    ]));
    $faces = $admin->fontFaces($family->id);
    $created = [];
    $raw = static function (string $path, string $method = 'GET') use ($siteUrl, $password): array {
        $handle = curl_init($siteUrl . '/wp-json/wp/v2/font-families' . $path);
        requireConsumer($handle !== false, 'independent font-face HTTP client missing');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => 'joowp13_admin:' . $password,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($body), 'independent font-face HTTP call failed');
        return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
    };
    try {
        $route = '/' . $family->id . '/font-faces';
        foreach ([
            [$route, ['GET', 'POST']],
            [$route . '/1', ['GET', 'DELETE']],
        ] as [$path, $methods]) {
            [$status, $options] = $raw($path, 'OPTIONS');
            requireConsumer($status === 200 && is_array($options), 'font-face OPTIONS failed');
            $actualMethods = $options['methods'] ?? [];
            sort($actualMethods);
            sort($methods);
            requireConsumer($actualMethods === $methods, 'font-face OPTIONS methods drifted');
            $properties = array_keys($options['schema']['properties'] ?? []);
            sort($properties);
            requireConsumer(
                $properties === ['font_face_settings', 'id', 'parent', 'theme_json_version'],
                'font-face OPTIONS schema drifted',
            );
            if (in_array('POST', $methods, true)) {
                $endpoints = $options['endpoints'] ?? [];
                $write = array_values(array_filter(
                    $endpoints,
                    static fn(array $endpoint): bool => in_array('POST', $endpoint['methods'] ?? [], true),
                ));
                requireConsumer(count($write) === 1, 'font-face POST endpoint missing');
                $settings = $write[0]['args']['font_face_settings'] ?? null;
                requireConsumer(
                    is_array($settings) && ($settings['type'] ?? null) === 'string'
                    && ($settings['required'] ?? null) === true,
                    'font-face settings argument drifted',
                );
            }
        }
        $urlFace = $faces->create(new FontFaceWrite([
            'fontFamily' => 'JOO Font Faces',
            'fontStyle' => 'normal',
            'fontWeight' => '400',
            'src' => 'https://example.com/joo-font.woff2',
        ]));
        $created[] = $urlFace->id;
        requireConsumer($urlFace->parent === $family->id, 'font-face URL create parent mismatch');
        [$status, $independent] = $raw($route . '/' . $urlFace->id . '?context=edit');
        requireConsumer($status === 200 && $independent === $urlFace->data, 'font-face URL create/readback mismatch');

        $font = file_get_contents(__DIR__ . '/../tests/Fixtures/fonts/NotoMono-Regular.ttf');
        requireConsumer(is_string($font) && $font !== '', 'font-face test font missing');
        $uploaded = $faces->uploadBytes($font, 'NotoMono-Regular.ttf', 'font/ttf', FontFaceWrite::forUpload([
            'fontFamily' => 'JOO Font Faces',
            'fontStyle' => 'normal',
            'fontWeight' => '500',
        ]));
        $created[] = $uploaded->id;
        requireConsumer($uploaded->parent === $family->id, 'font-face file create parent mismatch');
        [$status, $independent] = $raw($route . '/' . $uploaded->id . '?context=edit');
        requireConsumer($status === 200 && $independent === $uploaded->data, 'font-face uploaded file readback mismatch');
        $source = $independent['font_face_settings']['src'] ?? null;
        requireConsumer(is_string($source) && str_starts_with($source, $siteUrl . '/wp-content/uploads/'), 'font-face upload did not persist a media URL');
        $download = curl_init($source);
        requireConsumer($download !== false, 'uploaded font HTTP client missing');
        curl_setopt_array($download, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        $downloaded = curl_exec($download);
        requireConsumer(
            is_string($downloaded) && curl_getinfo($download, CURLINFO_RESPONSE_CODE) === 200
            && hash('sha256', $downloaded) === hash('sha256', $font),
            'uploaded font bytes differ from the source file',
        );

        $listed = $faces->list(['context' => 'edit']);
        [$status, $independent] = $raw($route . '?context=edit');
        requireConsumer($status === 200 && count($listed->items) === count($independent), 'font-face list count mismatch');
        $ids = array_map(static fn($face): int => $face->id, $listed->items);
        requireConsumer(in_array($urlFace->id, $ids, true) && in_array($uploaded->id, $ids, true), 'font-face list omitted created items');
        requireConsumer($faces->get($urlFace->id, 'edit', ['font_face_settings'])->id === $urlFace->id, 'font-face projection lost ID');

        foreach ([
            [static fn() => $anonymous->fontFaces($family->id)->list(), 'wordpresssdk.auth.unauthorized'],
            [static fn() => $subscriber->fontFaces($family->id)->get($urlFace->id), 'wordpresssdk.auth.forbidden'],
            [static fn() => $faces->get(999999999), 'wordpresssdk.resource.missing'],
        ] as [$action, $code]) {
            try {
                $action();
                throw new RuntimeException('consumer: font-face permission or missing check succeeded');
            } catch (WordPressSdkException $error) {
                requireConsumer($error->errorCode() === $code, 'font-face error category mismatch');
            }
        }
        foreach ($created as $key => $id) {
            requireConsumer($faces->delete($id)->deleted, 'font-face delete failed');
            [$status] = $raw($route . '/' . $id);
            requireConsumer($status === 404, 'font-face remains after delete');
            unset($created[$key]);
        }
    } finally {
        foreach ($created as $id) {
            $faces->delete($id);
        }
        $admin->fontFamilies()->delete($family->id);
    }
}
