<?php

declare(strict_types=1);

use JOOservices\WordPressSdk\Dto\ThemeStyleRecord;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

function verifyThemeStyles(
    SiteClient $admin,
    SiteClient $subscriber,
    SiteClient $anonymous,
    string $siteUrl,
    string $password,
): void {
    $raw = static function (string $method, string $path) use ($siteUrl, $password): array {
        $handle = curl_init($siteUrl . '/wp-json/wp/v2/' . $path);
        requireConsumer($handle !== false, 'independent theme style client missing');
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => 'joowp13_admin:' . $password,
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        requireConsumer(is_string($body), 'independent theme style request failed');
        return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
    };

    $active = $admin->themes()->list(['status' => ['active']]);
    requireConsumer(count($active) === 1 && $active[0]->isBlockTheme === true, 'active block theme missing');
    $stylesheet = $active[0]->stylesheet;
    foreach ([
        'global-styles/themes/' . rawurlencode($stylesheet),
        'global-styles/themes/' . rawurlencode($stylesheet) . '/variations',
    ] as $route) {
        [$status, $options] = $raw('OPTIONS', $route);
        requireConsumer($status === 200 && is_array($options), 'theme global styles OPTIONS failed');
        requireConsumer(($options['endpoints'][0]['methods'] ?? null) === ['GET'], 'theme global styles method drift');
        requireConsumer(array_keys($options['endpoints'][0]['args'] ?? []) === ['stylesheet'], 'theme global styles args drift');
    }

    $theme = $admin->themeStyles()->get($stylesheet);
    [$status, $rawTheme] = $raw('GET', 'global-styles/themes/' . rawurlencode($stylesheet));
    requireConsumer($status === 200 && is_array($rawTheme) && $theme instanceof ThemeStyleRecord, 'theme global styles read failed');
    requireConsumer($theme->data === $rawTheme && $theme->settings === $rawTheme['settings'] && $theme->styles === $rawTheme['styles'], 'theme style data changed');
    $variations = $admin->themeStyles()->variations($stylesheet);
    [$status, $rawVariations] = $raw('GET', 'global-styles/themes/' . rawurlencode($stylesheet) . '/variations');
    requireConsumer($status === 200 && is_array($rawVariations) && array_is_list($rawVariations), 'theme variations read failed');
    requireConsumer(count($variations) === count($rawVariations) && $variations !== [], 'theme variations count mismatch');
    foreach ($variations as $index => $variation) {
        requireConsumer($variation instanceof ThemeStyleRecord && $variation->data === $rawVariations[$index], 'theme variation changed');
        requireConsumer($variation->title === $rawVariations[$index]['title'] && $variation->version === $rawVariations[$index]['version'], 'theme variation fields changed');
    }
    $projected = $admin->themeStyles()->get($stylesheet, ['_fields' => 'settings,styles']);
    requireConsumer($projected->settings === $theme->settings && $projected->styles === $theme->styles, 'theme style projection changed');

    foreach ([$subscriber, $anonymous] as $client) {
        foreach ([
            static fn() => $client->themeStyles()->get($stylesheet),
            static fn() => $client->themeStyles()->variations($stylesheet),
        ] as $action) {
            try {
                $action();
                throw new RuntimeException('consumer: lower-role theme style read succeeded');
            } catch (WordPressSdkException $error) {
                requireConsumer(in_array($error->errorCode(), ['wordpresssdk.auth.forbidden', 'wordpresssdk.auth.unauthorized'], true), 'theme style permission category mismatch');
            }
        }
    }
    foreach ([
        static fn() => $admin->themeStyles()->get('joowp-missing'),
        static fn() => $admin->themeStyles()->variations('joowp-missing'),
    ] as $action) {
        try {
            $action();
            throw new RuntimeException('consumer: missing theme style read succeeded');
        } catch (WordPressSdkException $error) {
            requireConsumer($error->errorCode() === 'wordpresssdk.resource.missing', 'missing theme style category mismatch');
        }
    }
}
